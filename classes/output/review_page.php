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

namespace local_attendancezoomimport\output;

use local_attendancezoomimport\local\importer;
use local_attendancezoomimport\local\matcher;
use local_attendancezoomimport\local\proposal;
use local_attendancezoomimport\local\session_target;
use renderer_base;
use stdClass;

/**
 * The review screen (brief §3b): context, summary, exceptions first, then one row per learner.
 *
 * Every value from the CSV reaches the template as a plain string and is escaped by Mustache.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_page implements \renderable, \templatable {
    /** @var session_target */
    protected session_target $target;
    /** @var stdClass */
    protected stdClass $run;
    /** @var proposal|null null when the status to apply must be chosen first */
    protected ?proposal $proposal;
    /** @var int|null */
    protected ?int $statusid;

    /**
     * Constructor.
     *
     * @param session_target $target
     * @param stdClass $run
     * @param int|null $statusid status to apply, null when ambiguous
     */
    public function __construct(session_target $target, stdClass $run, ?int $statusid) {
        $this->target = $target;
        $this->run = $run;
        $this->statusid = $statusid;
        $this->proposal = $statusid ? importer::proposal($target, $run, $statusid) : null;
    }

    /**
     * Template data.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $target = $this->target;
        $run = $this->run;
        $settings = importer::settings($run);
        $context = $target->context;
        $learners = $target->learners();
        $showemail = in_array('email', \core_user\fields::get_identity_fields($context, true), true);
        $statuslabel = $this->statusid ? $target->status_label($this->statusid) : '';

        $data = [
            'runid' => (int)$run->id,
            'sesskey' => sesskey(),
            'actionurl' => (new \moodle_url('/local/attendancezoomimport/review.php'))->out(false),
            'coursename' => format_string($target->course->fullname, true, ['context' => \context_course::instance(
                $target->course->id
            ), 'escape' => false]),
            'activityname' => format_string($target->cm->name, true, ['context' => $context, 'escape' => false]),
            'sessionlabel' => $target->session_label(),
            'groupname' => empty($target->session->groupid) ? get_string('commonsession', 'attendance') :
                format_string(groups_get_group_name((int)$target->session->groupid), true, ['context' => $context,
                    'escape' => false]),
            'meetingtopic' => (string)$run->meetingtopic,
            'meetingid' => (string)$run->meetingid,
            'meetingstart' => $run->meetingstart ? userdate(
                (int)$run->meetingstart,
                get_string('strftimedatetime', 'langconfig')
            ) : $settings['metastart'],
            'filename' => (string)$run->filename,
            'statuslabel' => $statuslabel,
            'statusid' => (int)$this->statusid,
            'statuses' => [],
            'warnings' => [],
            'datecheck' => importer::date_check($target, $run),
            'canoverride' => $target->can_override(),
            'minduration' => (int)$settings['minduration'],
        ];
        $data['dateconfirmneeded'] = $data['datecheck'] !== 'match';
        $data['datemessage'] = $data['datecheck'] === 'unknown' ? get_string('dateunknown', 'local_attendancezoomimport') :
            get_string('datemismatch', 'local_attendancezoomimport', (object)['meeting' => $data['meetingstart'],
                'session' => $data['sessionlabel']]);

        foreach ($target->statuses() as $status) {
            $data['statuses'][] = ['id' => (int)$status->id, 'label' => $target->status_label((int)$status->id),
                'selected' => (int)$status->id === (int)$this->statusid];
        }

        foreach ($settings['warnings'] as [$key, $a]) {
            $data['warnings'][] = ['text' => get_string($key, 'local_attendancezoomimport', is_array($a) ? (object)$a : $a)];
        }
        if ($previous = importer::previous_import($run)) {
            $data['warnings'][] = ['text' => get_string(
                'warning:alreadyimported',
                'local_attendancezoomimport',
                userdate((int)$previous->timemodified, get_string('strftimedatetime', 'langconfig'))
            )];
        }

        if (!$this->proposal) {
            $data['needstatus'] = true;
            return $data;
        }
        $proposal = $this->proposal;

        $name = function (int $uid) use ($learners): string {
            return isset($learners[$uid]) ? fullname($learners[$uid]) : get_string('unknownuser', 'local_attendancezoomimport');
        };
        $email = function (int $uid) use ($learners, $showemail): string {
            return $showemail && isset($learners[$uid]) ? (string)($learners[$uid]->email ?? '') : '';
        };
        $rowdata = function (int $index) use ($proposal): array {
            $row = $proposal->rows[$index];
            return [
                'index' => $index,
                'line' => (int)$row['line'],
                'zoomname' => (string)$row['name'],
                'zoomemail' => (string)$row['email'],
                'hasemail' => $row['email'] !== '',
                'duration' => $row['duration'] === null ? '' : format_float((float)$row['duration'], -1),
                'hasduration' => $row['duration'] !== null,
            ];
        };

        // Markable learners for the "someone else" choice, by name.
        $choices = [];
        foreach ($learners as $uid => $learner) {
            if (!empty($learner->markable)) {
                $label = fullname($learner);
                if ($email((int)$uid) !== '') {
                    $label .= ' (' . $email((int)$uid) . ')';
                }
                $choices[] = ['id' => (int)$uid, 'label' => $label];
            }
        }
        \core_collator::asort_array_of_arrays_by_key($choices, 'label');
        $choices = array_values($choices);

        // Exceptions first.
        $data['exceptions'] = [];
        foreach ($proposal->exceptions as $index) {
            $match = $proposal->rows[$index]['match'];
            $item = $rowdata($index);
            $item['reason'] = get_string('reason:' . ($match['reason'] ?? 'unmatched'), 'local_attendancezoomimport');
            $item['unmatched'] = $match['status'] === matcher::UNMATCHED;
            $item['candidates'] = [];
            foreach ($match['candidates'] as $uid) {
                if (!isset($learners[$uid])) {
                    continue;
                }
                $current = $proposal->snapshot[$uid] ?? 0;
                $item['candidates'][] = [
                    'index' => $index,
                    'userid' => (int)$uid,
                    'name' => $name((int)$uid),
                    'email' => $email((int)$uid),
                    'current' => $current ? $target->status_label($current) : '',
                    'markable' => !empty($learners[$uid]->markable),
                    'unmarkablereason' => !empty($learners[$uid]->unmarkablereason) ? get_string('unmarkable:' .
                        $learners[$uid]->unmarkablereason, 'local_attendancezoomimport') : '',
                ];
            }
            $item['hascandidates'] = !empty($item['candidates']);
            $item['choices'] = $choices;
            $data['exceptions'][] = $item;
        }
        $data['hasexceptions'] = !empty($data['exceptions']);

        // One row per matched learner, grouped by proposed action.
        $groups = [proposal::ACTION_MARK => [], proposal::ACTION_PRESERVE => [], proposal::ACTION_ALREADY => [],
            proposal::ACTION_UNMARKABLE => []];
        $sorted = $proposal->learners;
        uksort($sorted, fn($a, $b) => strcoll($name((int)$a), $name((int)$b)));
        foreach ($sorted as $uid => $entry) {
            $item = [
                'userid' => (int)$uid,
                'name' => $name((int)$uid),
                'email' => $email((int)$uid),
                'method' => get_string('method:' . $entry['method'], 'local_attendancezoomimport'),
                'current' => $entry['current'] ? $target->status_label((int)$entry['current']) :
                    get_string('notrecorded', 'local_attendancezoomimport'),
                'selected' => $entry['selected'],
                'rows' => array_map($rowdata, $entry['rows']),
                'multiplerows' => count($entry['rows']) > 1,
                'durationflag' => $entry['duration'] ? get_string(
                    'duration:' . $entry['duration'],
                    'local_attendancezoomimport',
                    $data['minduration']
                ) : '',
                'unmarkablereason' => !empty($learners[$uid]->unmarkablereason) ?
                    get_string('unmarkable:' . $learners[$uid]->unmarkablereason, 'local_attendancezoomimport') : '',
            ];
            $groups[$entry['action']][] = $item;
        }
        $data['tomark'] = $groups[proposal::ACTION_MARK];
        $data['preserve'] = $groups[proposal::ACTION_PRESERVE];
        $data['already'] = $groups[proposal::ACTION_ALREADY];
        $data['unmarkable'] = $groups[proposal::ACTION_UNMARKABLE];
        foreach (['tomark', 'preserve', 'already', 'unmarkable'] as $key) {
            $data['has' . $key] = !empty($data[$key]);
        }

        $data['notlearners'] = array_map($rowdata, $proposal->notlearners);
        $data['hasnotlearners'] = !empty($data['notlearners']);
        $data['ignored'] = array_map($rowdata, $proposal->ignored);
        $data['hasignored'] = !empty($data['ignored']);

        // The "Also mark the remaining learners" option: who it would mark if nothing above is changed.
        $absentid = $target->default_absent_status();
        $data['absentstatuses'] = [];
        foreach ($target->statuses() as $status) {
            if ((int)$status->id === (int)$this->statusid) {
                continue;
            }
            $data['absentstatuses'][] = ['id' => (int)$status->id, 'label' => $target->status_label((int)$status->id),
                'selected' => (int)$status->id === (int)$absentid];
        }
        $data['hasabsentdefault'] = $absentid !== null && (int)$absentid !== (int)$this->statusid;
        $data['hasabsentstatuses'] = !empty($data['absentstatuses']);
        $remaining = [];
        foreach ($proposal->remaining($learners, $proposal->default_marking()) as $uid) {
            $notes = [];
            if (isset($proposal->learners[$uid]) && $proposal->learners[$uid]['duration']) {
                $notes[] = get_string('remainingnote:flagged', 'local_attendancezoomimport');
            }
            foreach ($proposal->candidaterows[$uid] ?? [] as $index) {
                $notes[] = get_string(
                    'remainingnote:possible',
                    'local_attendancezoomimport',
                    (string)$proposal->rows[$index]['name']
                );
            }
            $remaining[] = ['name' => $name($uid), 'note' => implode(' ', $notes), 'hasnote' => !empty($notes)];
        }
        \core_collator::asort_array_of_arrays_by_key($remaining, 'name');
        $data['remaining'] = array_values($remaining);
        $data['hasremaining'] = !empty($remaining);
        $data['remainingcount'] = count($remaining);
        $notinreport = array_map($name, $proposal->notinreport);
        \core_collator::asort($notinreport);
        $data['notinreport'] = array_map(fn($n) => ['name' => $n], array_values($notinreport));
        $data['hasnotinreport'] = !empty($data['notinreport']);

        $pairs = [];
        foreach ($proposal->snapshot as $uid => $statusid) {
            $pairs[] = $uid . '_' . $statusid;
        }
        $data['snapshot'] = implode(',', $pairs);

        $counts = $proposal->counts();
        $data['counts'] = [];
        foreach (
            ['rows', 'auto', 'review', 'unmatched', 'notlearners', 'ignored', 'notinreport', 'preserved', 'already',
                'tomark', 'flagged', 'unmarkable'] as $key
        ) {
            if (in_array($key, ['flagged', 'unmarkable', 'ignored'], true) && !$counts[$key]) {
                continue;
            }
            $data['counts'][] = ['label' => get_string('count:' . $key, 'local_attendancezoomimport', $statuslabel),
                'value' => $counts[$key]];
        }
        $data['hasproposal'] = true;
        return $data;
    }
}
