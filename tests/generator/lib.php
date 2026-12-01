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
 * Test data generator for local_attendancezoomimport.
 *
 * mod_attendance ships no session generator, so tests create sessions here.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_attendancezoomimport_generator extends component_generator_base {
    /**
     * Creates an Attendance session.
     *
     * @param array|stdClass $record attendanceid (or cmid), sessdate (timestamp) or date ("Y-m-d H:i" in the
     *        current user's timezone), optional duration, groupid
     * @return stdClass the session row
     */
    public function create_session($record): stdClass {
        global $DB;
        $record = (array)$record;
        if (empty($record['attendanceid']) && !empty($record['cmid'])) {
            $record['attendanceid'] = $DB->get_field('course_modules', 'instance', ['id' => $record['cmid']], MUST_EXIST);
        }
        if (empty($record['sessdate'])) {
            $date = $record['date'] ?? 'now';
            $record['sessdate'] = (new DateTimeImmutable($date, core_date::get_user_timezone_object()))->getTimestamp();
        }
        $session = (object)[
            'attendanceid' => (int)$record['attendanceid'],
            'groupid' => (int)($record['groupid'] ?? 0),
            'sessdate' => (int)$record['sessdate'],
            'duration' => (int)($record['duration'] ?? 2 * HOURSECS),
            'lasttaken' => 0,
            'lasttakenby' => 0,
            'timemodified' => time(),
            'description' => (string)($record['description'] ?? ''),
            'descriptionformat' => FORMAT_HTML,
            'statusset' => (int)($record['statusset'] ?? 0),
        ];
        $session->id = $DB->insert_record('attendance_sessions', $session);
        return $session;
    }

    /**
     * Remembers a Zoom name for a learner of a course.
     *
     * @param array|stdClass $record courseid, name, userid
     * @return int alias id
     */
    public function create_alias($record): int {
        $record = (array)$record;
        return \local_attendancezoomimport\local\alias_manager::remember(
            (int)$record['courseid'],
            (string)$record['name'],
            (int)$record['userid']
        );
    }

    /**
     * Adds a Zoom name or email (when it contains "@") to a course's ignore list.
     *
     * @param array|stdClass $record courseid, value
     * @return int ignore entry id
     */
    public function create_ignore($record): int {
        $record = (array)$record;
        $value = (string)$record['value'];
        $isemail = strpos($value, '@') !== false;
        return \local_attendancezoomimport\local\alias_manager::ignore(
            (int)$record['courseid'],
            $isemail ? '' : $value,
            $isemail ? $value : ''
        );
    }

    /**
     * Records an attendance status (test fixture only: written directly, as a teacher's earlier take would have).
     *
     * @param array|stdClass $record cmid or attendanceid, sessionid or date, userid, status (acronym) or statusid,
     *        optional remarks
     * @return stdClass the log row
     */
    public function create_record($record): stdClass {
        global $DB;
        $record = (array)$record;
        if (empty($record['attendanceid'])) {
            $record['attendanceid'] = $DB->get_field('course_modules', 'instance', ['id' => $record['cmid']], MUST_EXIST);
        }
        if (empty($record['sessionid'])) {
            $sessdate = (new DateTimeImmutable($record['date'], core_date::get_user_timezone_object()))->getTimestamp();
            $record['sessionid'] = $DB->get_field(
                'attendance_sessions',
                'id',
                ['attendanceid' => $record['attendanceid'], 'sessdate' => $sessdate],
                MUST_EXIST
            );
        }
        if (empty($record['statusid'])) {
            $record['statusid'] = $DB->get_field(
                'attendance_statuses',
                'id',
                ['attendanceid' => $record['attendanceid'], 'acronym' => $record['status'], 'deleted' => 0],
                MUST_EXIST
            );
        }
        $statusset = implode(',', array_keys($DB->get_records(
            'attendance_statuses',
            ['attendanceid' => $record['attendanceid'], 'setnumber' => 0, 'deleted' => 0, 'visible' => 1],
            'grade DESC',
            'id'
        )));
        $log = (object)[
            'sessionid' => (int)$record['sessionid'],
            'studentid' => (int)$record['userid'],
            'statusid' => (int)$record['statusid'],
            'statusset' => $statusset,
            'timetaken' => time(),
            'takenby' => 2,
            'remarks' => (string)($record['remarks'] ?? ''),
        ];
        $log->id = $DB->insert_record('attendance_log', $log);
        $DB->set_field('attendance_sessions', 'lasttaken', time(), ['id' => $log->sessionid]);
        return $log;
    }
}
