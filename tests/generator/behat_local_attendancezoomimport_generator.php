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
 * Behat data generator for local_attendancezoomimport.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_attendancezoomimport_generator extends behat_generator_base {
    /**
     * Entities.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'attendance sessions' => [
                'singular' => 'attendance session',
                'datagenerator' => 'session',
                'required' => ['attendance', 'date'],
                'switchids' => ['attendance' => 'cmid', 'group' => 'groupid'],
            ],
            'remembered names' => [
                'singular' => 'remembered name',
                'datagenerator' => 'alias',
                'required' => ['course', 'name', 'user'],
                'switchids' => ['course' => 'courseid', 'user' => 'userid'],
            ],
            'ignored participants' => [
                'singular' => 'ignored participant',
                'datagenerator' => 'ignore',
                'required' => ['course', 'value'],
                'switchids' => ['course' => 'courseid'],
            ],
            'attendance records' => [
                'singular' => 'attendance record',
                'datagenerator' => 'record',
                'required' => ['attendance', 'date', 'user', 'status'],
                'switchids' => ['attendance' => 'cmid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Course module id of an Attendance activity by name.
     *
     * @param string $name
     * @return int
     */
    protected function get_attendance_id(string $name): int {
        global $DB;
        $attendance = $DB->get_record('attendance', ['name' => $name], 'id, course', MUST_EXIST);
        return (int)get_coursemodule_from_instance('attendance', $attendance->id, $attendance->course, false, MUST_EXIST)->id;
    }
}
