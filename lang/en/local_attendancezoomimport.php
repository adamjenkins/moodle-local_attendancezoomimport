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
 * English strings for local_attendancezoomimport.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['advancedoptions'] = 'Advanced options';
$string['aliasdeleted'] = 'The remembered Zoom name was removed.';
$string['aliasesintro'] = 'Zoom names confirmed with "Remember this match" during an import. A remembered name matches its learner automatically in later imports in this course, but only while that learner can be marked in the session and nothing in the report contradicts it.';
$string['aliassaved'] = 'The remembered Zoom name was updated.';
$string['alwaysignoreemail'] = 'Always ignore {$a} in this course';
$string['alwaysignorename'] = 'Always ignore the name "{$a}" in this course';
$string['backtosession'] = 'Back to the session';
$string['cancelimport'] = 'Cancel import';
$string['choicescleared'] = 'The recorded attendance of these learners changed while you were reviewing, so your choices for them were cleared: {$a}. Check them again before you update attendance.';
$string['chooselearner'] = 'Learner';
$string['confirmdeletealias'] = 'Forget that the Zoom name "{$a}" belongs to this learner?';
$string['confirmremoveignore'] = 'Stop ignoring "{$a}"? It will be matched against learners again in later imports.';
$string['count:already'] = 'Already recorded as {$a}';
$string['count:auto'] = 'Learners matched automatically';
$string['count:flagged'] = 'Matched but flagged (not selected)';
$string['count:ignored'] = 'Participants on the course\'s ignore list';
$string['count:notinreport'] = 'Eligible learners not found in the report';
$string['count:notlearners'] = 'Participants who are not eligible learners';
$string['count:preserved'] = 'Existing records that will be preserved';
$string['count:review'] = 'Participants requiring review';
$string['count:rows'] = 'Participant rows read';
$string['count:tomark'] = 'Learners that will be marked {$a}';
$string['count:unmarkable'] = 'Matched learners who cannot be marked in this session';
$string['count:unmatched'] = 'Unmatched Zoom participants';
$string['csvline'] = 'line {$a}';
$string['currently'] = 'currently {$a}';
$string['currentstatus'] = 'Current status';
$string['dateconfirm'] = 'I confirm this report belongs to this session.';
$string['datemismatch'] = 'The meeting started on {$a->meeting}, which is not the day of the selected session ({$a->session}).';
$string['dateunknown'] = 'The meeting date could not be read from the report, or could be read as two different days (day/month or month/day), so it cannot be checked against the session.';
$string['decision'] = 'Decision';
$string['decisionfor'] = 'Decision for {$a}';
$string['deletealiasfor'] = 'Remove "{$a}"';
$string['duration:below'] = 'Every Zoom record is shorter than {$a} minutes.';
$string['duration:combined'] = 'No single Zoom record reaches {$a} minutes; the records together do, but devices may overlap.';
$string['duration:unknown'] = 'No duration was recorded, so the {$a}-minute minimum cannot be checked.';
$string['durationminutes'] = 'Duration (minutes)';
$string['editalias'] = 'Edit remembered Zoom name';
$string['editaliasfor'] = 'Edit "{$a}"';
$string['error:badabsentstatus'] = 'Choose a status for the remaining learners that is different from the status being applied.';
$string['error:badstatus'] = 'Choose a status from this session\'s status set.';
$string['error:dateconfirm'] = 'The meeting date does not match the session. Tick the confirmation to import anyway.';
$string['error:emptyfile'] = 'The file is empty.';
$string['error:locked'] = 'Attendance for this session is being updated by someone or something else. Nothing was changed; try again in a moment.';
$string['error:malformed'] = 'The report is damaged near line {$a}: a quotation mark is not closed, so the rows after it cannot be read. Export the report from Zoom again. Nothing was changed.';
$string['error:minduration'] = 'Enter a number of minutes from 0 to 1440.';
$string['error:noparticipantheader'] = 'This does not look like a Zoom participant report: no row has both a "Name (original name)" and a "Total duration (minutes)" heading. Nothing was changed.';
$string['error:noparticipants'] = 'The report has no participant rows. Nothing was changed.';
$string['error:nosession'] = 'That session does not belong to this Attendance activity.';
$string['error:notalearner'] = 'Choose a learner of this Attendance activity.';
$string['error:notcsv'] = 'The file is not a text CSV file. Nothing was changed.';
$string['error:notyourrun'] = 'This import was started by another user.';
$string['error:runnotpreview'] = 'This import has already been applied, cancelled or expired.';
$string['error:toolarge'] = 'The file is larger than {$a}, the most this site accepts. Nothing was changed.';
$string['error:toomanyrows'] = 'The report has more than {$a} participant rows, the most this site accepts. Nothing was changed.';
$string['eventattendanceimported'] = 'Zoom attendance imported';
$string['filter'] = 'Show';
$string['filter:all'] = 'Everything';
$string['filtershown'] = '{$a} sections shown';
$string['flagged'] = 'Flagged:';
$string['historydays'] = 'Keep import history (days)';
$string['historydays_desc'] = 'Import records (who imported which report into which session, and each attendance record written, without participant names or emails) are deleted after this many days. 0 keeps them.';
$string['ignoredheading'] = 'Ignored Zoom names and emails';
$string['ignoredintro'] = 'Zoom participants who are never learners in this course, such as a kaiako listening in. They are listed separately in later imports and never matched to a learner.';
$string['ignoredkind'] = 'Ignored by';
$string['ignoredvalue'] = 'Zoom name or email';
$string['ignorekind:email'] = 'Email address';
$string['ignorekind:name'] = 'Name';
$string['ignoreremoved'] = 'The participant is no longer ignored.';
$string['ignorerow'] = 'Skip this participant';
$string['importanother'] = 'Import another report';
$string['importcancelled'] = 'The import was cancelled. No attendance was changed.';
$string['importdone'] = 'Attendance updated for {$a}.';
$string['importzoom'] = 'Import Zoom attendance';
$string['keep'] = 'Keep';
$string['learner'] = 'Learner';
$string['managealiases'] = 'Remembered Zoom names';
$string['mark'] = 'Mark';
$string['markremaining'] = 'Also mark the remaining learners';
$string['markuser'] = 'Mark {$a}';
$string['matchmethod'] = 'Match method';
$string['matchresult'] = 'Match result';
$string['maxfilesize'] = 'Largest report (KB)';
$string['maxfilesize_desc'] = 'Largest Zoom report that can be uploaded, in kilobytes. The site and course upload limits also apply.';
$string['maxrows'] = 'Most participant rows';
$string['maxrows_desc'] = 'Reports with more participant rows than this are refused.';
$string['meetingid'] = 'Zoom meeting ID';
$string['meetingstart'] = 'Meeting start';
$string['meetingtopic'] = 'Zoom meeting';
$string['method:alias'] = 'Remembered Zoom name';
$string['method:email'] = 'Email address';
$string['method:folded'] = 'Full name (ignoring macrons and accents)';
$string['method:manual'] = 'Chosen by you';
$string['method:name'] = 'Full name';
$string['minduration'] = 'Minimum minutes';
$string['minduration_help'] = 'Learners whose Zoom records are all shorter than this are flagged and not selected for marking. 0 turns the check off: appearing in the report is enough. Lateness and leaving early are never inferred from the total.';
$string['minutes'] = '{$a} min';
$string['multiplerecords'] = 'Several Zoom records: one attendance update.';
$string['needstatus'] = 'Two or more statuses of this session\'s set have the highest grade, so it is not clear which one means present. Choose the status to apply.';
$string['noaliases'] = 'No Zoom names have been remembered in this course yet.';
$string['nodurationrecorded'] = 'no duration';
$string['noignored'] = 'No Zoom participants are ignored in this course.';
$string['nosessions'] = 'This Attendance activity has no sessions you can take attendance for. Add the session first.';
$string['notavailable'] = 'Not available';
$string['notrecorded'] = 'Not recorded';
$string['overrideto'] = 'Change {$a->from} to {$a->to}';
$string['pluginname'] = 'Zoom attendance import';
$string['previewhours'] = 'Keep unfinished imports (hours)';
$string['previewhours_desc'] = 'An uploaded report that is neither applied nor cancelled is discarded after this many hours.';
$string['privacy:metadata:alias'] = 'Zoom display names confirmed to belong to a user in a course.';
$string['privacy:metadata:alias:alias'] = 'The Zoom display name.';
$string['privacy:metadata:alias:timecreated'] = 'When the name was remembered.';
$string['privacy:metadata:alias:usercreated'] = 'The user who confirmed the match.';
$string['privacy:metadata:alias:userid'] = 'The user the name belongs to.';
$string['privacy:metadata:change'] = 'Attendance records written by an import.';
$string['privacy:metadata:change:matchmethod'] = 'How the learner was matched to the report.';
$string['privacy:metadata:change:newstatusid'] = 'The status written.';
$string['privacy:metadata:change:oldstatusid'] = 'The status recorded before, if any.';
$string['privacy:metadata:change:override'] = 'Whether an existing status was replaced by explicit choice.';
$string['privacy:metadata:change:studentid'] = 'The learner whose attendance was written.';
$string['privacy:metadata:change:timecreated'] = 'When the record was written.';
$string['privacy:metadata:ignore'] = 'Zoom names or emails ignored in a course.';
$string['privacy:metadata:ignore:timecreated'] = 'When the entry was added.';
$string['privacy:metadata:ignore:usercreated'] = 'The user who added the entry.';
$string['privacy:metadata:ignore:value'] = 'The ignored Zoom name or email, as written in the report.';
$string['privacy:metadata:preference:minduration'] = 'The minimum minutes last used for an import.';
$string['privacy:metadata:run'] = 'Zoom report imports into Attendance sessions.';
$string['privacy:metadata:run:filename'] = 'The uploaded file name.';
$string['privacy:metadata:run:meetingtopic'] = 'The Zoom meeting name.';
$string['privacy:metadata:run:participants'] = 'The participant rows of the report (names, emails, durations), kept only until the import is applied or cancelled, or expires.';
$string['privacy:metadata:run:sessionid'] = 'The Attendance session.';
$string['privacy:metadata:run:timecreated'] = 'When the report was uploaded.';
$string['privacy:metadata:run:userid'] = 'The user who imported the report.';
$string['proposedaction'] = 'Proposed action';
$string['readreport'] = 'Read report';
$string['reason:ambiguous'] = 'Several learners fit equally';
$string['reason:conflict'] = 'Email and name point to different people';
$string['reason:suggested'] = 'Possible match only';
$string['reason:unmatched'] = 'No learner found';
$string['remainingheading'] = 'Learners not marked by this import';
$string['remaininghelp'] = 'Off unless you tick it, each time. When ticked, every eligible learner of this session who has no attendance recorded after this import\'s changes gets the status chosen here, including a matched learner you untick above. Recorded statuses are never changed. Learners you tick or choose above are marked as above instead.';
$string['remaininglist'] = 'Learners who would get this status ({$a})';
$string['remainingnone'] = 'Every eligible learner already has a status or is being marked by this import.';
$string['remainingnote:flagged'] = '(matched but flagged: not selected above)';
$string['remainingnote:possible'] = '(possible match in the report: "{$a}", not resolved)';
$string['remainingstatus'] = 'Status for the remaining learners';
$string['rememberedby'] = 'Remembered by';
$string['rememberthismatch'] = 'Remember this match';
$string['removeignore'] = 'Stop ignoring "{$a}"';
$string['result:aliases'] = 'Zoom names remembered';
$string['result:already'] = 'Records already marked';
$string['result:changed'] = 'Learners skipped: their record changed after the review screen was shown';
$string['result:ignoredadded'] = 'Zoom participants added to the ignore list';
$string['result:ignorerefused'] = 'Ignore requests refused: the participant matches someone in this course';
$string['result:marked'] = 'Learners marked';
$string['result:markedabsent'] = 'Remaining learners marked';
$string['result:noteligible'] = 'Choices ignored: not an eligible learner of this session';
$string['result:overridden'] = 'Existing statuses changed by explicit choice';
$string['result:overridedenied'] = 'Overrides refused: you cannot change recorded attendance';
$string['result:preserved'] = 'Existing records preserved';
$string['result:resolvedrows'] = 'Participants resolved by you';
$string['result:skippedrows'] = 'Participants skipped';
$string['result:unmarkable'] = 'Learners not marked: enrolment not active at the session time';
$string['reviewheading'] = 'Review the attendance changes';
$string['runclosed'] = 'This import is no longer open: it was applied, cancelled or expired. Upload the report again to start over.';
$string['searchlearner'] = 'Search learners';
$string['section:already'] = 'Already {$a}';
$string['section:exceptions'] = 'Needs review';
$string['section:exceptions_help'] = 'Tick the learner this participant is, choose someone else, or leave the row to skip it. Skipped rows do not stop the other changes.';
$string['section:ignored'] = 'Ignored participants';
$string['section:ignored_help'] = 'On this course\'s ignore list (managed on the Remembered Zoom names page). They are not matched or marked.';
$string['section:notinreport'] = 'Eligible learners not in the report';
$string['section:notinreport_help'] = 'Their attendance is left unchanged. Nobody is marked absent by an import.';
$string['section:notlearners'] = 'Not eligible learners';
$string['section:notlearners_help'] = 'Course participants who are not learners of this session, such as hosts and kaiako. They are not marked.';
$string['section:preserve'] = 'Existing records kept';
$string['section:preserve_help'] = 'These learners already have another status for this session. It is kept unless you choose to change it.';
$string['section:tomark'] = 'To be marked {$a}';
$string['section:unmarkable'] = 'Cannot be marked in this session';
$string['session'] = 'Session';
$string['session_help'] = 'The Attendance session the Zoom meeting belongs to. The meeting ID is not used to choose it, because recurring meetings reuse their ID; the meeting date is checked against the session date on the next screen.';
$string['someoneelse'] = 'Someone else';
$string['statustoapply'] = 'Status to apply';
$string['summary'] = 'Summary';
$string['taskcleanup'] = 'Clean up Zoom attendance imports';
$string['unknownstatus'] = 'Unknown status ({$a})';
$string['unknownuser'] = 'Unknown user';
$string['unmarkable:enrolmentended'] = 'enrolment ended before the session';
$string['unmarkable:enrolmentnotstarted'] = 'enrolment starts after the session';
$string['unmarkable:enrolmentsuspended'] = 'enrolment suspended';
$string['updateattendance'] = 'Update attendance';
$string['uploadintro'] = 'Upload the participant report exactly as Zoom exported it. Nothing changes until you review the result and press "Update attendance".';
$string['usestatus'] = 'Use this status';
$string['warning:alreadyimported'] = 'This same file was already imported into this session on {$a}. Importing it again changes nothing that is already recorded.';
$string['warning:baddurationrows'] = 'Some durations could not be read (report lines {$a}); those rows have no duration.';
$string['warning:countmismatch'] = 'The meeting summary says {$a->meta} participants, but the report has {$a->rows} participant rows. Learners missing from the rows are not marked absent.';
$string['warning:noemailcolumn'] = 'The report has no email column, so matching uses names only.';
$string['warning:nometa'] = 'The report has no meeting summary table, so the meeting date cannot be checked.';
$string['warning:nonamerows'] = '{$a} rows with neither a name nor an email were skipped.';
$string['warning:toolongrows'] = 'Some rows have a name or email that is too long and were skipped (report lines {$a}).';
$string['zoomfile'] = 'Zoom participant report (CSV)';
$string['zoomfile_help'] = 'The participant report downloaded from Zoom (Reports > Usage > Participants > Export), unchanged. The meeting summary and the participant table are both read; the participant table is found by its headings.';
$string['zoomname'] = 'Zoom name';
$string['zoomrecords'] = 'Zoom records';
