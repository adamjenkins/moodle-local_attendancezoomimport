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

/**
 * Restore support for local_attendancezoomimport.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_attendancezoomimport\local\alias_manager;
use local_attendancezoomimport\local\normaliser;

/**
 * Restores a course's remembered Zoom names and its ignore list, only when users are restored.
 *
 * The backup file is untrusted input: rows are built from the known fields and the normalised values are worked out
 * again. An entry the course already has is kept as it is.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_attendancezoomimport_plugin extends restore_local_plugin {
    /**
     * Declare the paths handled at course level.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        if (!$this->get_setting_value('users')) {
            return [];
        }
        return [
            new restore_path_element($this->get_namefor('alias'), $this->get_pathfor('/attzoom_aliases/attzoom_alias')),
            new restore_path_element($this->get_namefor('ignore'), $this->get_pathfor('/attzoom_ignores/attzoom_ignore')),
        ];
    }

    /**
     * Restore one remembered name; without its learner it is left out.
     *
     * @param array|stdClass $data
     * @return void
     */
    public function process_local_attendancezoomimport_alias($data) {
        global $DB;
        $data = (object)$data;
        $userid = (int)$this->get_mappingid('user', (int)($data->userid ?? 0), 0);
        $alias = \core_text::substr(trim((string)($data->alias ?? '')), 0, 255);
        $key = ['courseid' => (int)$this->task->get_courseid(), 'aliasnorm' => normaliser::name($alias)];
        if (!$userid || $key['aliasnorm'] === '' || $DB->record_exists(alias_manager::TABLE, $key)) {
            return;
        }
        $DB->insert_record(alias_manager::TABLE, (object)($key + [
            'alias' => $alias,
            'userid' => $userid,
            'usercreated' => (int)$this->get_mappingid('user', (int)($data->usercreated ?? 0), 0),
            'timecreated' => (int)($data->timecreated ?? 0),
            'timemodified' => (int)($data->timemodified ?? 0),
        ]));
    }

    /**
     * Restore one entry of the ignore list.
     *
     * @param array|stdClass $data
     * @return void
     */
    public function process_local_attendancezoomimport_ignore($data) {
        global $DB;
        $data = (object)$data;
        $kind = ($data->kind ?? '') === 'email' ? 'email' : 'name';
        $value = \core_text::substr(trim((string)($data->value ?? '')), 0, 255);
        $key = [
            'courseid' => (int)$this->task->get_courseid(),
            'kind' => $kind,
            'valuenorm' => $kind === 'email' ? normaliser::email($value) : normaliser::name($value),
        ];
        if ($key['valuenorm'] === '' || $DB->record_exists(alias_manager::IGNORE_TABLE, $key)) {
            return;
        }
        $DB->insert_record(alias_manager::IGNORE_TABLE, (object)($key + [
            'value' => $value,
            'usercreated' => (int)$this->get_mappingid('user', (int)($data->usercreated ?? 0), 0),
            'timecreated' => (int)($data->timecreated ?? 0),
        ]));
    }
}
