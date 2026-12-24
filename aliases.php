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
 * Remembered Zoom names of a course: list, reassign, remove.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_attendancezoomimport\form\alias_form;
use local_attendancezoomimport\local\alias_manager;
use local_attendancezoomimport\output\table_helper;

$id = required_param('id', PARAM_INT);
$edit = optional_param('edit', 0, PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$unignore = optional_param('unignore', 0, PARAM_INT);

$cm = get_coursemodule_from_id('attendance', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/attendance:takeattendances', $context);

$url = new moodle_url('/local/attendancezoomimport/aliases.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('managealiases', 'local_attendancezoomimport') . ' | ' .
    format_string($cm->name, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_secondary_active_tab('local_attendancezoomimport');

// Learners of this activity the user may take attendance for: in separate groups without
// moodle/site:accessallgroups, only the user's own groups (as mod/attendance/take.php).
$groupids = [0];
$restricted = groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $context);
if ($restricted) {
    $groupids = array_keys(groups_get_activity_allowed_groups($cm)) ?: [-1];
}
$learners = [];
foreach ($groupids as $groupid) {
    if ($groupid < 0) {
        continue;
    }
    foreach (get_enrolled_users($context, 'mod/attendance:canbelisted', $groupid, 'u.*', 'u.lastname, u.firstname') as $user) {
        // The autocomplete template prints option text unescaped.
        $learners[(int)$user->id] = s(fullname($user));
    }
}

if ($delete) {
    require_sesskey();
    alias_manager::get_manageable($delete, (int)$course->id, $restricted ? $learners : null);
    alias_manager::delete((int)$course->id, $delete);
    redirect($url, get_string('aliasdeleted', 'local_attendancezoomimport'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($unignore) {
    require_sesskey();
    alias_manager::unignore((int)$course->id, $unignore);
    redirect($url, get_string('ignoreremoved', 'local_attendancezoomimport'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($edit) {
    $alias = alias_manager::get_manageable($edit, (int)$course->id, $restricted ? $learners : null);
    if (!isset($learners[(int)$alias->userid])) {
        // Keep the current owner selectable even when no longer listed (temporary or unenrolled user).
        $owner = core_user::get_user((int)$alias->userid);
        if ($owner) {
            $learners[(int)$owner->id] = s(fullname($owner));
        }
    }
    $form = new alias_form(new moodle_url($url, ['edit' => $alias->id]), ['alias' => $alias->alias, 'learners' => $learners]);
    $form->set_data(['id' => $cm->id, 'edit' => $alias->id, 'userid' => $alias->userid]);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        alias_manager::remember((int)$course->id, $alias->alias, (int)$data->userid);
        redirect(
            $url,
            get_string('aliassaved', 'local_attendancezoomimport'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('editalias', 'local_attendancezoomimport'));
    $form->display();
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managealiases', 'local_attendancezoomimport'));
echo html_writer::tag('p', get_string('aliasesintro', 'local_attendancezoomimport'));

$userfields = \core_user\fields::for_name()->get_sql('u', false, 'u_', 'userid', false)->selects;
$creatorfields = \core_user\fields::for_name()->get_sql('c', false, 'c_', 'creatorid', false)->selects;
$records = $DB->get_records_sql("SELECT a.id, a.alias, a.timemodified, $userfields, $creatorfields
                                   FROM {" . alias_manager::TABLE . "} a
                                   JOIN {user} u ON u.id = a.userid
                              LEFT JOIN {user} c ON c.id = a.usercreated
                                  WHERE a.courseid = :courseid
                               ORDER BY a.alias", ['courseid' => $course->id]);
if ($restricted) {
    $records = array_filter($records, fn($r) => isset($learners[(int)$r->userid]));
}

if (!$records) {
    echo $OUTPUT->notification(get_string('noaliases', 'local_attendancezoomimport'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = table_helper::sortable_table('local_attendancezoomimport_aliases', 'a', $url, [
        'zoomname' => get_string('zoomname', 'local_attendancezoomimport'),
        'learner' => get_string('learner', 'local_attendancezoomimport'),
        'rememberedby' => get_string('rememberedby', 'local_attendancezoomimport'),
        'modified' => get_string('lastmodified'),
        'actions' => get_string('actions'),
    ], ['actions'], 'zoomname');
    $table->set_caption(get_string('managealiases', 'local_attendancezoomimport'), ['class' => 'visually-hidden']);
    $rows = [];
    foreach ($records as $record) {
        $user = user_picture::unalias($record, null, 'userid', 'u_');
        $creator = user_picture::unalias($record, null, 'creatorid', 'c_');
        $editlink = html_writer::link(
            new moodle_url($url, ['edit' => $record->id]),
            get_string('editaliasfor', 'local_attendancezoomimport', s($record->alias)),
            ['class' => 'btn btn-secondary btn-sm']
        );
        // The single_button template escapes its label.
        $button = new single_button(
            new moodle_url($url, ['delete' => $record->id, 'sesskey' => sesskey()]),
            get_string('deletealiasfor', 'local_attendancezoomimport', $record->alias),
            'post'
        );
        $button->add_confirm_action(get_string('confirmdeletealias', 'local_attendancezoomimport', s($record->alias)));
        $deletebutton = $OUTPUT->render($button);
        $rows[] = [
            'sort' => [
                'zoomname' => $record->alias,
                'learner' => $user->lastname . ' ' . $user->firstname,
                'rememberedby' => empty($record->creatorid) ? '' : $creator->lastname . ' ' . $creator->firstname,
                'modified' => (int)$record->timemodified,
            ],
            'cells' => [
                s($record->alias),
                s(fullname($user)),
                empty($record->creatorid) ? '' : s(fullname($creator)),
                userdate((int)$record->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                html_writer::div($editlink . ' ' . $deletebutton, 'd-flex flex-wrap gap-2'),
            ],
        ];
    }
    table_helper::output($table, $rows);
}

echo $OUTPUT->heading(get_string('ignoredheading', 'local_attendancezoomimport'), 3);
echo html_writer::tag('p', get_string('ignoredintro', 'local_attendancezoomimport'));
$ignored = $DB->get_records(alias_manager::IGNORE_TABLE, ['courseid' => $course->id], 'kind, value');
if (!$ignored) {
    echo $OUTPUT->notification(get_string('noignored', 'local_attendancezoomimport'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = table_helper::sortable_table('local_attendancezoomimport_ignored', 'i', $url, [
        'value' => get_string('ignoredvalue', 'local_attendancezoomimport'),
        'kind' => get_string('ignoredkind', 'local_attendancezoomimport'),
        'modified' => get_string('lastmodified'),
        'actions' => get_string('actions'),
    ], ['actions'], 'kind');
    $table->set_caption(get_string('ignoredheading', 'local_attendancezoomimport'), ['class' => 'visually-hidden']);
    $rows = [];
    foreach ($ignored as $record) {
        $value = alias_manager::display_value($record, $context);
        $kind = get_string('ignorekind:' . ($record->kind === 'email' ? 'email' : 'name'), 'local_attendancezoomimport');
        $button = new single_button(
            new moodle_url($url, ['unignore' => $record->id, 'sesskey' => sesskey()]),
            get_string('removeignore', 'local_attendancezoomimport', $value),
            'post'
        );
        $button->add_confirm_action(get_string('confirmremoveignore', 'local_attendancezoomimport', s($value)));
        $rows[] = [
            'sort' => ['value' => $value, 'kind' => $kind, 'modified' => (int)$record->timecreated],
            'cells' => [
                s($value),
                $kind,
                userdate((int)$record->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                $OUTPUT->render($button),
            ],
        ];
    }
    table_helper::output($table, $rows);
}

echo $OUTPUT->single_button(
    new moodle_url('/local/attendancezoomimport/index.php', ['id' => $cm->id]),
    get_string('importzoom', 'local_attendancezoomimport'),
    'get'
);
echo $OUTPUT->footer();
