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

namespace local_attendancezoomimport;

use local_attendancezoomimport\local\alias_manager;
use local_attendancezoomimport\local\importer;

/**
 * Course-lifecycle observers: removes this plugin's rows when what they describe goes away.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Deletes import runs (with their change rows) matching a condition.
     *
     * @param string $select
     * @param array $params
     */
    public static function delete_runs(string $select, array $params): void {
        global $DB;
        $runids = $DB->get_fieldset_select(importer::RUN, 'id', $select, $params);
        foreach (array_chunk($runids, 500) as $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select(importer::CHANGE, "runid $insql", $inparams);
            $DB->delete_records_select(importer::RUN, "id $insql", $inparams);
        }
    }

    /**
     * Course deleted: everything of the course goes.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        self::delete_runs('courseid = ?', [$event->objectid]);
        $DB->delete_records(alias_manager::TABLE, ['courseid' => $event->objectid]);
        $DB->delete_records(alias_manager::IGNORE_TABLE, ['courseid' => $event->objectid]);
    }

    /**
     * Attendance activity deleted: its import history goes.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        if (($event->other['modulename'] ?? '') !== 'attendance') {
            return;
        }
        self::delete_runs('cmid = ?', [$event->objectid]);
    }

    /**
     * Course reset with "Delete all attendance data": the import history describes deleted records.
     * Aliases stay: they hold no attendance data and still need a current enrolment to be used.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset_ended(\core\event\course_reset_ended $event): void {
        $options = $event->other['reset_options'] ?? [];
        if (!empty($options['reset_attendance_log'])) {
            self::delete_runs('courseid = ?', [$event->courseid]);
        }
    }

    /**
     * User deleted: the aliases pointing at them go.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $DB->delete_records(alias_manager::TABLE, ['userid' => $event->objectid]);
    }
}
