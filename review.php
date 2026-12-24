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
 * Import Zoom attendance: review, apply or cancel a preview; shows the result once applied.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_attendancezoomimport\local\importer;
use local_attendancezoomimport\local\session_target;
use local_attendancezoomimport\output\review_page;

$runid = required_param('runid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$runrecord = $DB->get_record(importer::RUN, ['id' => $runid], '*', MUST_EXIST);
$cm = get_coursemodule_from_id('attendance', $runrecord->cmid, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/attendance:takeattendances', $context);
$run = importer::get_run($runid);

$url = new moodle_url('/local/attendancezoomimport/review.php', ['runid' => $run->id]);
$uploadurl = new moodle_url('/local/attendancezoomimport/index.php', ['id' => $cm->id, 'sessionid' => $run->sessionid]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('importzoom', 'local_attendancezoomimport') . ' | ' .
    format_string($cm->name, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_secondary_active_tab('local_attendancezoomimport');

$target = new session_target($cm, (int)$run->sessionid);
$target->require_access();

$error = null;
$decisions = null;
if ($action !== '' && $run->status === importer::STATUS_PREVIEW) {
    require_sesskey();
    if ($action === 'cancel') {
        importer::cancel($run);
        redirect(
            new moodle_url('/mod/attendance/manage.php', ['id' => $cm->id]),
            get_string('importcancelled', 'local_attendancezoomimport'),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    } else if ($action === 'setstatus') {
        $statusid = required_param('statusid', PARAM_INT);
        if (isset($target->statuses()[$statusid])) {
            $settings = importer::settings($run);
            $settings['statusid'] = $statusid;
            $DB->update_record(importer::RUN, (object)['id' => $run->id, 'settings' => json_encode($settings),
                'timemodified' => time()]);
        }
        redirect($url);
    } else if ($action === 'apply') {
        $resolve = [];
        foreach (optional_param_array('pick', [], PARAM_ALPHANUMEXT) as $pick) {
            if (preg_match('/^(\d+)_(\d+)$/', $pick, $m)) {
                $resolve[(int)$m[1]][] = (int)$m[2];
            }
        }
        foreach (optional_param_array('other', [], PARAM_INT) as $rowindex => $uid) {
            if ($uid > 0) {
                $resolve[(int)$rowindex][] = (int)$uid;
            }
        }
        $snapshot = [];
        // Only the digits of "userid_statusid" pairs are read from this field.
        if (preg_match_all('/(\d+)_(\d+)/', optional_param('snapshot', '', PARAM_RAW), $pairs, PREG_SET_ORDER)) {
            foreach ($pairs as $pair) {
                $snapshot[(int)$pair[1]] = (int)$pair[2];
            }
        }
        $decisions = [
            'statusid' => required_param('statusid', PARAM_INT),
            'approve' => optional_param_array('approve', [], PARAM_INT),
            'override' => optional_param_array('override', [], PARAM_INT),
            'resolve' => $resolve,
            'remember' => optional_param_array('remember', [], PARAM_INT),
            'snapshot' => $snapshot,
            'dateconfirmed' => optional_param('dateconfirmed', 0, PARAM_BOOL),
            'ignore' => optional_param_array('ignore', [], PARAM_INT),
            'markabsent' => optional_param('markabsent', 0, PARAM_BOOL),
            'absentstatusid' => optional_param('absentstatusid', 0, PARAM_INT),
        ];
        try {
            importer::apply($target, $run, $decisions);
            redirect($url);
        } catch (moodle_exception $e) {
            if ($e->module !== 'local_attendancezoomimport') {
                throw $e;
            }
            $error = $e->getMessage();
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importzoom', 'local_attendancezoomimport'));

if ($run->status === importer::STATUS_APPLIED) {
    $counts = json_decode((string)$run->counts, true) ?: [];
    $items = [];
    foreach (
        ['marked', 'markedabsent', 'overridden', 'already', 'preserved', 'changed', 'unmarkable', 'noteligible',
            'resolvedrows', 'skippedrows', 'aliases', 'ignoredadded', 'ignorerefused', 'overridedenied'] as $key
    ) {
        if (
            !isset($counts[$key]) || (!$counts[$key] && !in_array(
                $key,
                ['marked', 'already', 'preserved', 'skippedrows'],
                true
            ))
        ) {
            continue;
        }
        $items[] = ['label' => get_string('result:' . $key, 'local_attendancezoomimport'), 'value' => (int)$counts[$key]];
    }
    echo $OUTPUT->render_from_template('local_attendancezoomimport/result', [
        'sessionlabel' => $target->session_label(),
        'counts' => $items,
        'takeurl' => $target->take_url()->out(false),
        'uploadurl' => $uploadurl->out(false),
    ]);
} else if ($run->status !== importer::STATUS_PREVIEW) {
    echo $OUTPUT->notification(get_string('runclosed', 'local_attendancezoomimport'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->continue_button($uploadurl);
} else {
    if ($error !== null) {
        echo $OUTPUT->notification($error, \core\output\notification::NOTIFY_ERROR);
    }
    $statusid = importer::effective_status($target, $run);
    if ($decisions !== null && isset($target->statuses()[$decisions['statusid']])) {
        // The choices were made for this status.
        $statusid = $decisions['statusid'];
    }
    $page = new review_page($target, $run, $statusid, $decisions);
    echo $OUTPUT->render_from_template('local_attendancezoomimport/review', $page->export_for_template($OUTPUT));
}

echo $OUTPUT->footer();
