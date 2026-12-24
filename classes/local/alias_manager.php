<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_attendancezoomimport\local;

/**
 * Remembered Zoom-name aliases, scoped to one course (owner decision, 2026-12-01).
 *
 * An alias only ever points at a user id; the matcher still checks that user is an eligible,
 * markable learner of the session and that no other evidence contradicts it.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class alias_manager {
    /** @var string Table name. */
    const TABLE = 'local_attendancezoomimport_alias';
    /** @var string Ignore list table name. */
    const IGNORE_TABLE = 'local_attendancezoomimport_ignore';

    /**
     * Normalised alias => user id for a course.
     *
     * @param int $courseid
     * @return array<string, int>
     */
    public static function map(int $courseid): array {
        global $DB;
        $map = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $courseid], '', 'id, aliasnorm, userid') as $record) {
            $map[$record->aliasnorm] = (int)$record->userid;
        }
        return $map;
    }

    /**
     * Remembers (or re-points) an alias.
     *
     * @param int $courseid
     * @param string $alias the Zoom name as shown in the report
     * @param int $userid
     * @return int alias id
     */
    public static function remember(int $courseid, string $alias, int $userid): int {
        global $DB, $USER;
        $alias = \core_text::substr(trim($alias), 0, 255);
        $norm = normaliser::name($alias);
        if ($norm === '') {
            return 0;
        }
        $now = time();
        $existing = $DB->get_record(self::TABLE, ['courseid' => $courseid, 'aliasnorm' => $norm]);
        if ($existing) {
            $existing->userid = $userid;
            $existing->alias = $alias;
            $existing->timemodified = $now;
            $DB->update_record(self::TABLE, $existing);
            return (int)$existing->id;
        }
        return (int)$DB->insert_record(self::TABLE, (object)[
            'courseid' => $courseid,
            'aliasnorm' => $norm,
            'alias' => $alias,
            'userid' => $userid,
            'usercreated' => $USER->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * The course's ignore list, for the matcher.
     *
     * @param int $courseid
     * @return array{names: array<string, bool>, emails: array<string, bool>}
     */
    public static function ignore_map(int $courseid): array {
        global $DB;
        $map = ['names' => [], 'emails' => []];
        foreach ($DB->get_records(self::IGNORE_TABLE, ['courseid' => $courseid], '', 'id, kind, valuenorm') as $record) {
            $map[$record->kind === 'email' ? 'emails' : 'names'][$record->valuenorm] = true;
        }
        return $map;
    }

    /**
     * Adds a participant to the ignore list: by email when the report has one, else by name.
     *
     * @param int $courseid
     * @param string $name
     * @param string $email
     * @return int ignore entry id
     */
    public static function ignore(int $courseid, string $name, string $email): int {
        global $DB, $USER;
        $normemail = normaliser::email($email);
        if ($normemail !== '') {
            [$kind, $norm, $value] = ['email', $normemail, trim($email)];
        } else {
            [$kind, $norm, $value] = ['name', normaliser::name($name), trim($name)];
        }
        if ($norm === '') {
            return 0;
        }
        $existing = $DB->get_field(self::IGNORE_TABLE, 'id', ['courseid' => $courseid, 'kind' => $kind, 'valuenorm' => $norm]);
        if ($existing) {
            return (int)$existing;
        }
        return (int)$DB->insert_record(self::IGNORE_TABLE, (object)[
            'courseid' => $courseid,
            'kind' => $kind,
            'valuenorm' => \core_text::substr($norm, 0, 255),
            'value' => \core_text::substr($value, 0, 255),
            'usercreated' => $USER->id,
            'timecreated' => time(),
        ]);
    }

    /**
     * An ignore entry as the current user may see it: an email address is masked (only its first
     * letter and domain show) unless the site lets the user see learners' email addresses in this context.
     *
     * @param \stdClass $entry kind and value of an ignore list record
     * @param \context $context
     * @return string plain text
     */
    public static function display_value(\stdClass $entry, \context $context): string {
        $value = (string)$entry->value;
        // A Zoom name can itself be an email address.
        if ($entry->kind !== 'email' && normaliser::email($value) === '') {
            return $value;
        }
        if (in_array('email', \core_user\fields::get_identity_fields($context, false), true)) {
            return $value;
        }
        return \core_text::substr($value, 0, 1) . '***' . \core_text::substr($value, (int)\core_text::strrpos($value, '@'));
    }

    /**
     * Removes an ignore entry of a course.
     *
     * @param int $courseid
     * @param int $id
     */
    public static function unignore(int $courseid, int $id): void {
        global $DB;
        $DB->delete_records(self::IGNORE_TABLE, ['id' => $id, 'courseid' => $courseid]);
    }

    /**
     * Loads an alias of a course that points at one of the learners the current user may manage.
     *
     * @param int $aliasid
     * @param int $courseid
     * @param array|null $learners manageable learners by id, null when every alias of the course is manageable
     * @return \stdClass
     */
    public static function get_manageable(int $aliasid, int $courseid, ?array $learners): \stdClass {
        global $DB;
        $alias = $DB->get_record(self::TABLE, ['id' => $aliasid, 'courseid' => $courseid], '*', MUST_EXIST);
        if ($learners !== null && !isset($learners[(int)$alias->userid])) {
            throw new \moodle_exception('error:notalearner', 'local_attendancezoomimport');
        }
        return $alias;
    }

    /**
     * Deletes an alias of a course.
     *
     * @param int $courseid
     * @param int $aliasid
     */
    public static function delete(int $courseid, int $aliasid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $aliasid, 'courseid' => $courseid]);
    }
}
