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
 * Import Zoom attendance: upload step. Reads the report into a preview; changes no attendance.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_attendancezoomimport\form\upload_form;
use local_attendancezoomimport\local\importer;
use local_attendancezoomimport\local\session_target;

$id = required_param('id', PARAM_INT);
$sessionid = optional_param('sessionid', 0, PARAM_INT);

$cm = get_coursemodule_from_id('attendance', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/attendance:takeattendances', $context);

$url = new moodle_url('/local/attendancezoomimport/index.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('importzoom', 'local_attendancezoomimport') . ' | ' .
    format_string($cm->name, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_secondary_active_tab('local_attendancezoomimport');

// Sessions of this activity the user may take attendance for, most recent first.
$canallgroups = has_capability('moodle/site:accessallgroups', $context);
$allowedgroups = groups_get_activity_allowed_groups($cm);
$sessions = [];
$default = 0;
$now = time();
$records = $DB->get_records(
    'attendance_sessions',
    ['attendanceid' => $cm->instance],
    'sessdate DESC',
    'id, sessdate, duration, groupid, description'
);
foreach ($records as $record) {
    if (!empty($record->groupid) && !$canallgroups && !array_key_exists((int)$record->groupid, $allowedgroups)) {
        continue;
    }
    $label = userdate($record->sessdate, get_string('strftimedatetime', 'langconfig'));
    if (!empty($record->groupid)) {
        $label .= ' - ' . format_string(groups_get_group_name((int)$record->groupid), true, ['context' => $context]);
    } else {
        $label .= ' - ' . get_string('commonsession', 'attendance');
    }
    $sessions[(int)$record->id] = $label;
    // Default: the most recent session that has started (the weekly class just held).
    if (!$default && $record->sessdate <= $now) {
        $default = (int)$record->id;
    }
}
if ($sessionid && isset($sessions[$sessionid])) {
    $default = $sessionid;
} else if (!$default && $sessions) {
    $default = array_key_last($sessions);
}

$maxkb = max(1, (int)(get_config('local_attendancezoomimport', 'maxfilesize') ?: 2048));
$maxbytes = min($maxkb * 1024, get_max_upload_file_size($CFG->maxbytes, $course->maxbytes));
$form = new upload_form($url, ['sessions' => $sessions, 'maxbytes' => $maxbytes]);
$form->set_data([
    'id' => $cm->id,
    'sessionid' => $default,
    'minduration' => (int)get_user_preferences('local_attendancezoomimport_minduration', 0),
]);

$attendanceurl = new moodle_url('/mod/attendance/manage.php', ['id' => $cm->id]);
if ($form->is_cancelled()) {
    redirect($attendanceurl);
}

$error = null;
if ($data = $form->get_data()) {
    try {
        $target = new session_target($cm, (int)$data->sessionid);
        $target->require_access();
        $content = $form->get_file_content('zoomfile');
        $filename = $form->get_new_filename('zoomfile');
        // Keep the raw upload no longer than needed (brief §7): the parsed rows are stored, not the file.
        get_file_storage()->delete_area_files(context_user::instance($USER->id)->id, 'user', 'draft', (int)$data->zoomfile);
        if ($content === false || $content === '') {
            throw new moodle_exception('error:emptyfile', 'local_attendancezoomimport');
        }
        // The file picker's limit is client-supplied (repository_ajax.php reads maxbytes from the request).
        if (strlen($content) > $maxbytes) {
            throw new moodle_exception('error:toolarge', 'local_attendancezoomimport', '', display_size($maxbytes));
        }
        set_user_preference('local_attendancezoomimport_minduration', (int)$data->minduration);
        $runid = importer::create_run($target, (string)$filename, $content, 0, (int)$data->minduration);
        redirect(new moodle_url('/local/attendancezoomimport/review.php', ['runid' => $runid]));
    } catch (moodle_exception $e) {
        if ($e->module !== 'local_attendancezoomimport') {
            throw $e;
        }
        // A file we cannot use: explain, change nothing.
        $error = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importzoom', 'local_attendancezoomimport'));
if ($error !== null) {
    echo $OUTPUT->notification($error, \core\output\notification::NOTIFY_ERROR);
}
if (!$sessions) {
    echo $OUTPUT->notification(get_string('nosessions', 'local_attendancezoomimport'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->continue_button($attendanceurl);
} else {
    echo html_writer::tag('p', get_string('uploadintro', 'local_attendancezoomimport'));
    $form->display();
}
// Remembered names and the ignore list are managed even when the activity has no session yet.
echo html_writer::tag('p', html_writer::link(
    new moodle_url('/local/attendancezoomimport/aliases.php', ['id' => $cm->id]),
    get_string('managealiases', 'local_attendancezoomimport')
));
echo $OUTPUT->footer();
