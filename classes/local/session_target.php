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

use context_module;
use moodle_exception;
use stdClass;

/**
 * One Attendance session as seen through mod_attendance's own API: who may be marked, with which
 * statuses, and what is recorded now.
 *
 * Every read goes through mod_attendance_structure (classes/structure.php in mod_attendance), so the
 * eligible list is exactly the one the Take attendance page shows.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_target {
    /** @var stdClass course module */
    public stdClass $cm;
    /** @var stdClass course */
    public stdClass $course;
    /** @var context_module */
    public context_module $context;
    /** @var \mod_attendance_structure */
    public \mod_attendance_structure $att;
    /** @var stdClass attendance_sessions row */
    public stdClass $session;

    /** @var array<int, stdClass>|null eligible learners (markable or not) by id */
    protected ?array $learners = null;

    /**
     * Loads a session after checking it belongs to the activity.
     *
     * @param stdClass $cm Attendance course module
     * @param int $sessionid
     */
    public function __construct(stdClass $cm, int $sessionid) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/attendance/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');

        if ($cm->modname !== 'attendance') {
            throw new moodle_exception('invalidcoursemodule');
        }
        $this->cm = $cm;
        $this->course = get_course($cm->course);
        $this->context = context_module::instance($cm->id);
        $attrecord = $DB->get_record('attendance', ['id' => $cm->instance], '*', MUST_EXIST);
        $session = $DB->get_record('attendance_sessions', ['id' => $sessionid, 'attendanceid' => $attrecord->id]);
        if (!$session) {
            throw new moodle_exception('error:nosession', 'local_attendancezoomimport');
        }

        $pageparams = new \mod_attendance_take_page_params();
        $pageparams->sessionid = (int)$session->id;
        $pageparams->grouptype = (int)$session->groupid;
        $pageparams->group = 0;
        $pageparams->sort = ATT_SORT_DEFAULT;
        $pageparams->page = 0;
        $pageparams->perpage = 0;
        $this->att = new \mod_attendance_structure($attrecord, $cm, $this->course, $this->context, $pageparams);
        $this->session = $this->att->get_session_info((int)$session->id);
    }

    /**
     * Throws unless the current user may import into this session (mirrors mod/attendance/take.php).
     */
    public function require_access(): void {
        require_capability('mod/attendance:takeattendances', $this->context);
        if (!$this->can_access_group()) {
            throw new moodle_exception(
                'cannottakeforgroup',
                'attendance',
                '',
                groups_get_group_name((int)$this->session->groupid)
            );
        }
    }

    /**
     * Whether the current user may take attendance for this session's group.
     *
     * @return bool
     */
    public function can_access_group(): bool {
        if (empty($this->session->groupid) || has_capability('moodle/site:accessallgroups', $this->context)) {
            return true;
        }
        $allowed = groups_get_activity_allowed_groups($this->cm);
        return array_key_exists((int)$this->session->groupid, $allowed);
    }

    /**
     * Whether the current user may change a status that is already recorded.
     *
     * @return bool
     */
    public function can_override(): bool {
        return has_capability('mod/attendance:changeattendances', $this->context);
    }

    /**
     * The group ids whose learners are eligible: the session's group, or for a common session in
     * separate-groups mode without access to all groups, the user's allowed groups.
     *
     * @return int[] empty array means everyone
     */
    protected function group_scope(): array {
        if (!empty($this->session->groupid)) {
            return [(int)$this->session->groupid];
        }
        if ($this->att->get_group_mode() == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $this->context)) {
            $allowed = array_keys(groups_get_activity_allowed_groups($this->cm));
            return $allowed ?: [-1];
        }
        return [];
    }

    /**
     * Eligible learners, keyed by user id, each with "markable" and, when not, "unmarkablereason".
     *
     * @return array<int, stdClass>
     */
    public function learners(): array {
        if ($this->learners !== null) {
            return $this->learners;
        }
        $scope = $this->group_scope();
        $users = [];
        if (!$scope) {
            $users = $this->att->get_users(0, 0);
        } else {
            foreach ($scope as $groupid) {
                if ($groupid > 0) {
                    $users += $this->att->get_users($groupid, 0);
                }
            }
        }
        $start = (int)$this->session->sessdate;
        $end = $start + (int)$this->session->duration;
        foreach ($users as $user) {
            $user->markable = true;
            $user->unmarkablereason = null;
            if (($user->type ?? 'standard') === 'standard') {
                if (!empty($user->enrolmentend) && $user->enrolmentend < $start) {
                    $user->markable = false;
                    $user->unmarkablereason = 'enrolmentended';
                } else if (empty($user->enrolmentend) && (int)($user->enrolmentstatus ?? 0) === ENROL_USER_SUSPENDED) {
                    $user->markable = false;
                    $user->unmarkablereason = 'enrolmentsuspended';
                } else if (!empty($user->enrolmentstart) && $user->enrolmentstart > $end) {
                    $user->markable = false;
                    $user->unmarkablereason = 'enrolmentnotstarted';
                }
            }
        }
        $this->learners = $users;
        return $users;
    }

    /**
     * Course participants who are not eligible learners, for recognising hosts and staff.
     *
     * @return array<int, stdClass> id, firstname, lastname, email, alternatename
     */
    public function others(): array {
        $fields = 'u.id, u.firstname, u.lastname, u.email, u.alternatename';
        $all = get_enrolled_users(\context_course::instance($this->course->id), '', 0, $fields);
        return array_diff_key($all, $this->learners());
    }

    /**
     * Statuses of the session's set (visible, not deleted), highest grade first.
     *
     * @return array<int, stdClass>
     */
    public function statuses(): array {
        return $this->att->get_statuses();
    }

    /**
     * The status this import applies by default: the single highest-graded status of the set.
     *
     * @return int|null null when two or more statuses share the top grade (the user must choose)
     */
    public function default_status(): ?int {
        $statuses = array_values($this->statuses());
        if (!$statuses) {
            return null;
        }
        usort($statuses, fn($a, $b) => (float)$b->grade <=> (float)$a->grade);
        if (count($statuses) > 1 && (float)$statuses[0]->grade === (float)$statuses[1]->grade) {
            return null;
        }
        return (int)$statuses[0]->id;
    }

    /**
     * The default status for "also mark the remaining learners" (owner decision 2026-12-01): the one status of the
     * set flagged "Automatically set when not marked" (attendance_statuses.setunmarked); else the single
     * lowest-graded status; else none (the user must choose).
     *
     * @return int|null
     */
    public function default_absent_status(): ?int {
        $statuses = array_values($this->statuses());
        $unmarked = array_values(array_filter($statuses, fn($s) => !empty($s->setunmarked)));
        if (count($unmarked) === 1) {
            return (int)$unmarked[0]->id;
        }
        if (count($statuses) < 2) {
            return null;
        }
        usort($statuses, fn($a, $b) => (float)$a->grade <=> (float)$b->grade);
        if ((float)$statuses[0]->grade === (float)$statuses[1]->grade) {
            return null;
        }
        return (int)$statuses[0]->id;
    }

    /**
     * The value mod_attendance stores in attendance_log.statusset (see take_from_form_data()).
     *
     * @return string
     */
    public function statusset_value(): string {
        return implode(',', array_keys($this->statuses()));
    }

    /**
     * The current log for this session, keyed by user id (studentid, statusid, remarks, id, statusset).
     *
     * @return array<int, stdClass>
     */
    public function current_log(): array {
        return $this->att->get_session_log((int)$this->session->id);
    }

    /**
     * Status label "Description (AC)" for any status id of this activity.
     *
     * @param int $statusid
     * @return string
     */
    public function status_label(int $statusid): string {
        static $cache = [];
        $key = $this->att->id . ':' . $statusid;
        if (!array_key_exists($key, $cache)) {
            $all = $this->att->get_statuses(false, true);
            $status = $all[$statusid] ?? null;
            if (!$status) {
                global $DB;
                $status = $DB->get_record('attendance_statuses', ['id' => $statusid, 'attendanceid' => $this->att->id]);
            }
            // Mustache escapes these labels, so format without escaping (no "&amp;amp;").
            $options = ['context' => $this->context, 'escape' => false];
            $cache[$key] = $status ? format_string($status->description, true, $options) . ' (' .
                format_string($status->acronym, true, $options) . ')' :
                get_string('unknownstatus', 'local_attendancezoomimport', $statusid);
        }
        return $cache[$key];
    }

    /**
     * URL of Attendance's own Take attendance page for this session.
     *
     * @return \moodle_url
     */
    public function take_url(): \moodle_url {
        return new \moodle_url('/mod/attendance/take.php', ['id' => $this->cm->id, 'sessionid' => $this->session->id,
            'grouptype' => $this->session->groupid]);
    }

    /**
     * Human label for the session: date, time and group.
     *
     * @return string
     */
    public function session_label(): string {
        $label = userdate($this->session->sessdate, get_string('strftimedatetime', 'langconfig'));
        if (!empty($this->session->groupid)) {
            $label .= ' (' . format_string(
                groups_get_group_name((int)$this->session->groupid),
                true,
                ['context' => $this->context, 'escape' => false]
            ) . ')';
        }
        return $label;
    }
}
