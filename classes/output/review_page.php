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
    /** @var array|null choices posted with an apply that failed, null on a first view */
    protected ?array $decisions;
    /** @var string[] names of learners whose choice was dropped because their recorded status changed, by user id */
    protected array $cleared = [];

    /**
     * Constructor.
     *
     * @param session_target $target
     * @param stdClass $run
     * @param int|null $statusid status to apply, null when ambiguous
     * @param array|null $decisions choices to show again after a failed apply, as given to importer::apply()
     */
    public function __construct(session_target $target, stdClass $run, ?int $statusid, ?array $decisions = null) {
        $this->target = $target;
        $this->run = $run;
        $this->statusid = $statusid;
        $this->proposal = $statusid ? importer::proposal($target, $run, $statusid) : null;
        $this->decisions = $this->proposal ? $decisions : null;
        if ($this->decisions !== null) {
            $this->keep_valid_decisions();
        }
    }

    /**
     * Reduces the posted choices to those that still fit the proposal just rebuilt, and applies the ticks to it.
     *
     * The page shows (and posts next time) the statuses recorded now. A choice about a learner whose status is no
     * longer the one the user saw is dropped, so that it cannot be applied to a record the user never looked at.
     */
    protected function keep_valid_decisions(): void {
        $proposal = $this->proposal;
        $learners = $this->target->learners();
        $seen = array_map('intval', $this->decisions['snapshot'] ?? []);
        $keep = function (int $uid) use ($proposal, $learners, $seen): bool {
            if (!isset($learners[$uid])) {
                return false;
            }
            if (isset($seen[$uid]) && $seen[$uid] === $proposal->snapshot[$uid]) {
                return true;
            }
            $this->cleared[$uid] = fullname($learners[$uid]);
            return false;
        };

        foreach (['approve', 'override'] as $key) {
            $this->decisions[$key] = array_filter(array_map('intval', $this->decisions[$key] ?? []), $keep);
        }
        $resolve = [];
        foreach ($this->decisions['resolve'] ?? [] as $index => $uids) {
            $uids = array_filter(array_map('intval', (array)$uids), $keep);
            if ($uids && in_array((int)$index, $proposal->exceptions, true)) {
                $resolve[(int)$index] = array_values(array_unique($uids));
            }
        }
        $this->decisions['resolve'] = $resolve;
        foreach (['remember', 'ignore'] as $key) {
            $this->decisions[$key] = array_map('intval', $this->decisions[$key] ?? []);
        }

        foreach ($proposal->learners as $uid => $entry) {
            $proposal->learners[$uid]['selected'] = $entry['action'] === proposal::ACTION_MARK
                && in_array((int)$uid, $this->decisions['approve'], true);
        }
    }

    /**
     * Whether an id is among the posted choices of one kind.
     *
     * @param string $key override, remember or ignore
     * @param int $id
     * @return bool
     */
    protected function chosen(string $key, int $id): bool {
        return $this->decisions !== null && in_array($id, $this->decisions[$key], true);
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

        if ($this->cleared) {
            $data['warnings'][] = ['text' => get_string(
                'choicescleared',
                'local_attendancezoomimport',
                implode(', ', $this->cleared)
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
                // Unformatted, for sorting in the browser.
                'durationraw' => $row['duration'] === null ? -1 : (float)$row['duration'],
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
            $item['remembered'] = $this->chosen('remember', $index);
            $item['ignorechosen'] = $this->chosen('ignore', $index);
            // Learners chosen for this row before; those not among the candidates go into the "someone else" list.
            $resolved = $this->decisions['resolve'][$index] ?? [];
            $item['candidates'] = [];
            foreach ($match['candidates'] as $uid) {
                if (!isset($learners[$uid])) {
                    continue;
                }
                $current = $proposal->snapshot[$uid] ?? 0;
                $picked = !empty($learners[$uid]->markable) && in_array((int)$uid, $resolved, true);
                if ($picked) {
                    $resolved = array_diff($resolved, [(int)$uid]);
                }
                $item['candidates'][] = [
                    'picked' => $picked,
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
            $other = (int)reset($resolved);
            $item['choices'] = $other ? array_map(
                fn($choice) => $choice + ['chosen' => $choice['id'] === $other],
                $choices
            ) : $choices;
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
                'overridden' => $this->chosen('override', (int)$uid),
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
        $postedabsent = (int)($this->decisions['absentstatusid'] ?? 0);
        if ($postedabsent !== (int)$this->statusid && isset($target->statuses()[$postedabsent])) {
            $absentid = $postedabsent;
        }
        $data['markabsent'] = !empty($this->decisions['markabsent']);
        $data['dateconfirmed'] = !empty($this->decisions['dateconfirmed']);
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
        $marking = array_merge($proposal->default_marking(), ...array_values($this->decisions['resolve'] ?? []));
        foreach ($proposal->remaining($learners, $marking) as $uid) {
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
