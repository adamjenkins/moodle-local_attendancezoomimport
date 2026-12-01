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

use moodle_exception;
use stdClass;

/**
 * Creates import runs (previews) and applies them to mod_attendance.
 *
 * The only attendance write is one mod_attendance_structure::save_log() call per import, made
 * inside the shared session-write lock agreed with local_attendancecatchup
 * (lock factory 'mod_attendance_sessionwrite', resource 'session_<id>') after re-reading the log.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class importer {
    /** @var string Run table. */
    const RUN = 'local_attendancezoomimport_run';
    /** @var string Change table. */
    const CHANGE = 'local_attendancezoomimport_change';
    /** @var string Lock factory shared by every plugin that writes attendance_log. */
    const LOCK_TYPE = 'mod_attendance_sessionwrite';
    /** @var int Seconds to wait for the session lock. */
    const LOCK_TIMEOUT = 10;

    /** @var string Run states. */
    const STATUS_PREVIEW = 'preview';
    /** @var string Applied. */
    const STATUS_APPLIED = 'applied';
    /** @var string Cancelled by the user. */
    const STATUS_CANCELLED = 'cancelled';
    /** @var string Preview expired by the cleanup task. */
    const STATUS_EXPIRED = 'expired';

    /**
     * Parses a report and stores it as a preview run. Changes no attendance.
     *
     * @param session_target $target
     * @param string $filename
     * @param string $content
     * @param int $statusid status to apply, 0 = automatic
     * @param int $minduration minimum minutes, 0 = off
     * @return int run id
     */
    public static function create_run(
        session_target $target,
        string $filename,
        string $content,
        int $statusid,
        int $minduration
    ): int {
        global $DB, $USER;
        $maxrows = max(1, (int)(get_config('local_attendancezoomimport', 'maxrows') ?: 5000));
        $parsed = (new csv_parser($maxrows))->parse($content);
        $tz = \core_date::get_user_timezone_object();
        $meetingstart = csv_parser::parse_date($parsed['meta']['start'], $tz);

        $now = time();
        return (int)$DB->insert_record(self::RUN, (object)[
            'courseid' => $target->course->id,
            'cmid' => $target->cm->id,
            'attendanceid' => $target->att->id,
            'sessionid' => $target->session->id,
            'userid' => $USER->id,
            'status' => self::STATUS_PREVIEW,
            'meetingid' => $parsed['meta']['meetingid'],
            'meetingtopic' => $parsed['meta']['topic'],
            'meetingstart' => $meetingstart,
            'filehash' => hash('sha256', $content),
            'filename' => \core_text::substr(clean_param($filename, PARAM_FILE), 0, 255),
            'rowcount' => count($parsed['participants']),
            'settings' => json_encode(['statusid' => $statusid, 'minduration' => max(0, $minduration),
                'warnings' => $parsed['warnings'], 'metaparticipants' => $parsed['meta']['participants'],
                'metastart' => $parsed['meta']['start']]),
            'participants' => json_encode($parsed['participants']),
            'counts' => null,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Loads a run of the current user.
     *
     * @param int $runid
     * @return stdClass
     */
    public static function get_run(int $runid): stdClass {
        global $DB, $USER;
        $run = $DB->get_record(self::RUN, ['id' => $runid], '*', MUST_EXIST);
        if ((int)$run->userid !== (int)$USER->id) {
            // A preview holds a report only its uploader has seen and approved.
            throw new moodle_exception('error:notyourrun', 'local_attendancezoomimport');
        }
        return $run;
    }

    /**
     * Decoded run settings.
     *
     * @param stdClass $run
     * @return array
     */
    public static function settings(stdClass $run): array {
        $settings = json_decode((string)$run->settings, true) ?: [];
        return $settings + ['statusid' => 0, 'minduration' => 0, 'warnings' => [], 'metaparticipants' => null,
            'metastart' => ''];
    }

    /**
     * The status to apply: the run's choice when still valid, else the session's default.
     *
     * @param session_target $target
     * @param stdClass $run
     * @return int|null null when the user must choose
     */
    public static function effective_status(session_target $target, stdClass $run): ?int {
        $chosen = (int)self::settings($run)['statusid'];
        if ($chosen && isset($target->statuses()[$chosen])) {
            return $chosen;
        }
        return $target->default_status();
    }

    /**
     * Compares the meeting date with the session date (brief §5d).
     *
     * @param session_target $target
     * @param stdClass $run
     * @return string 'match', 'mismatch' or 'unknown'
     */
    public static function date_check(session_target $target, stdClass $run): string {
        if (empty($run->meetingstart)) {
            return 'unknown';
        }
        $tz = \core_date::get_user_timezone_object();
        $day = fn(int $t) => (new \DateTimeImmutable('@' . $t))->setTimezone($tz)->format('Y-m-d');
        return $day((int)$run->meetingstart) === $day((int)$target->session->sessdate) ? 'match' : 'mismatch';
    }

    /**
     * Builds the proposal for a run from current data.
     *
     * @param session_target $target
     * @param stdClass $run
     * @param int $statusid
     * @return proposal
     */
    public static function proposal(session_target $target, stdClass $run, int $statusid): proposal {
        $participants = json_decode((string)$run->participants, true) ?: [];
        return new proposal(
            $participants,
            $target->learners(),
            $target->others(),
            alias_manager::map((int)$target->course->id),
            $target->current_log(),
            $statusid,
            (int)self::settings($run)['minduration'],
            alias_manager::ignore_map((int)$target->course->id)
        );
    }

    /**
     * An earlier applied import of the same file into the same session, if any.
     *
     * @param stdClass $run
     * @return stdClass|null
     */
    public static function previous_import(stdClass $run): ?stdClass {
        global $DB;
        $records = $DB->get_records_select(
            self::RUN,
            'sessionid = :sessionid AND filehash = :filehash AND status = :status AND id <> :id',
            ['sessionid' => $run->sessionid, 'filehash' => $run->filehash, 'status' => self::STATUS_APPLIED, 'id' => $run->id],
            'timemodified DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Cancels a preview: nothing is written and the participant rows are discarded.
     *
     * @param stdClass $run
     */
    public static function cancel(stdClass $run): void {
        global $DB;
        if ($run->status !== self::STATUS_PREVIEW) {
            return;
        }
        $DB->update_record(self::RUN, (object)['id' => $run->id, 'status' => self::STATUS_CANCELLED,
            'participants' => null, 'timemodified' => time()]);
    }

    /**
     * Applies a reviewed run.
     *
     * Everything the user posted is re-validated against data read inside the lock: the status must
     * belong to the session's set, every learner must be an eligible, markable learner of the
     * session, an override needs mod/attendance:changeattendances, and a learner whose recorded
     * status differs from the one the review showed is skipped as "changed since preview".
     *
     * @param session_target $target
     * @param stdClass $run
     * @param array $decisions approve: int[], override: int[], resolve: array<int, int[]>, remember: int[],
     *        ignore: int[] (row indexes to add to the course's ignore list), snapshot: array<int, int>, statusid: int,
     *        dateconfirmed: bool, markabsent: bool, absentstatusid: int
     * @return array<string, int> outcome counts
     */
    public static function apply(session_target $target, stdClass $run, array $decisions): array {
        global $DB, $USER;

        if ($run->status !== self::STATUS_PREVIEW || (int)$run->sessionid !== (int)$target->session->id) {
            throw new moodle_exception('error:runnotpreview', 'local_attendancezoomimport');
        }
        $target->require_access();
        $statusid = (int)($decisions['statusid'] ?? 0);
        if (!isset($target->statuses()[$statusid])) {
            throw new moodle_exception('error:badstatus', 'local_attendancezoomimport');
        }
        if (self::date_check($target, $run) !== 'match' && empty($decisions['dateconfirmed'])) {
            throw new moodle_exception('error:dateconfirm', 'local_attendancezoomimport');
        }
        $markabsent = !empty($decisions['markabsent']);
        $absentstatusid = (int)($decisions['absentstatusid'] ?? 0);
        if ($markabsent && (!isset($target->statuses()[$absentstatusid]) || $absentstatusid === $statusid)) {
            throw new moodle_exception('error:badabsentstatus', 'local_attendancezoomimport');
        }

        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);
        $lock = $factory->get_lock('session_' . (int)$target->session->id, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('error:locked', 'local_attendancezoomimport');
        }

        $counts = ['marked' => 0, 'overridden' => 0, 'already' => 0, 'preserved' => 0, 'changed' => 0,
            'unmarkable' => 0, 'noteligible' => 0, 'skippedrows' => 0, 'resolvedrows' => 0, 'aliases' => 0,
            'markedabsent' => 0, 'ignoredadded' => 0, 'ignorerefused' => 0, 'overridedenied' => 0];
        try {
            // A second submit (double click, another tab) must not apply the run twice.
            if ($DB->get_field(self::RUN, 'status', ['id' => $run->id]) !== self::STATUS_PREVIEW) {
                throw new moodle_exception('error:runnotpreview', 'local_attendancezoomimport');
            }
            $log = $target->current_log();
            $learners = $target->learners();
            $proposal = self::proposal($target, $run, $statusid);
            $canoverride = $target->can_override();
            $snapshot = array_map('intval', $decisions['snapshot'] ?? []);

            // What the user asked for, per learner.
            $wanted = [];
            foreach (array_map('intval', $decisions['approve'] ?? []) as $uid) {
                if (isset($proposal->learners[$uid])) {
                    $wanted[$uid] = ['method' => $proposal->learners[$uid]['method'], 'override' => false];
                } else {
                    $counts['noteligible']++;
                }
            }
            foreach (array_map('intval', $decisions['override'] ?? []) as $uid) {
                if (!isset($proposal->learners[$uid])) {
                    $counts['noteligible']++;
                } else if (!$canoverride) {
                    $counts['overridedenied']++;
                } else {
                    $wanted[$uid] = ['method' => $proposal->learners[$uid]['method'], 'override' => true];
                }
            }
            $resolvedrows = [];
            $reviewable = array_flip(array_merge($proposal->exceptions, $proposal->notlearners, $proposal->ignored));
            foreach (($decisions['resolve'] ?? []) as $rowindex => $uids) {
                $rowindex = (int)$rowindex;
                $uids = array_values(array_unique(array_filter(array_map('intval', (array)$uids))));
                if (!$uids || !isset($reviewable[$rowindex])) {
                    continue;
                }
                $resolvedrows[$rowindex] = $uids;
                foreach ($uids as $uid) {
                    if (!isset($learners[$uid])) {
                        $counts['noteligible']++;
                        continue;
                    }
                    if (!isset($wanted[$uid])) {
                        $wanted[$uid] = ['method' => 'manual', 'override' => false];
                    }
                }
            }
            $counts['resolvedrows'] = count($resolvedrows);
            $counts['skippedrows'] = count($proposal->exceptions) - count(array_intersect_key(
                $resolvedrows,
                array_flip($proposal->exceptions)
            ));

            $now = time();
            $statusset = $target->statusset_value();
            $sesslog = [];
            $changes = [];
            foreach ($wanted as $uid => $want) {
                if (!isset($learners[$uid])) {
                    continue;
                }
                if (empty($learners[$uid]->markable)) {
                    $counts['unmarkable']++;
                    continue;
                }
                $current = isset($log[$uid]) ? (int)$log[$uid]->statusid : 0;
                if (!array_key_exists($uid, $snapshot) || $snapshot[$uid] !== $current) {
                    $counts['changed']++;
                    continue;
                }
                if ($current === $statusid) {
                    $counts['already']++;
                    continue;
                }
                if ($current !== 0 && !$want['override']) {
                    $counts['preserved']++;
                    continue;
                }
                $sesslog[$uid] = (object)[
                    'studentid' => $uid,
                    'statusid' => $statusid,
                    'statusset' => $statusset,
                    // Existing remarks are passed back unchanged: save_log() overwrites them otherwise.
                    'remarks' => isset($log[$uid]) ? (string)$log[$uid]->remarks : '',
                    'sessionid' => (int)$target->session->id,
                    'timetaken' => $now,
                    'takenby' => $USER->id,
                ];
                $changes[] = (object)[
                    'runid' => $run->id,
                    'sessionid' => $target->session->id,
                    'studentid' => $uid,
                    'oldstatusid' => $current ?: null,
                    'newstatusid' => $statusid,
                    'matchmethod' => $want['method'],
                    'override' => $current !== 0 ? 1 : 0,
                    'source' => 'local_attendancezoomimport',
                    'timecreated' => $now,
                ];
                $counts[$current !== 0 ? 'overridden' : 'marked']++;
            }

            // Matched learners nobody asked to change: report what the import left as it was.
            foreach (array_keys($proposal->learners) as $uid) {
                if (isset($wanted[$uid]) || empty($learners[$uid]->markable)) {
                    continue;
                }
                $current = isset($log[$uid]) ? (int)$log[$uid]->statusid : 0;
                if ($current === $statusid) {
                    $counts['already']++;
                } else if ($current !== 0) {
                    $counts['preserved']++;
                }
            }

            // The "Also mark the remaining learners" option: only learners with nothing recorded now and nothing recorded when
            // the review was shown; never an existing status.
            if ($markabsent) {
                foreach ($proposal->remaining($learners, array_keys($sesslog)) as $uid) {
                    $current = isset($log[$uid]) ? (int)$log[$uid]->statusid : 0;
                    if (isset($wanted[$uid]) || $current !== 0) {
                        // Chosen for marking but skipped above (changed, preserved): leave it alone.
                        continue;
                    }
                    if (!array_key_exists($uid, $snapshot) || $snapshot[$uid] !== 0) {
                        $counts['changed']++;
                        continue;
                    }
                    $sesslog[$uid] = (object)[
                        'studentid' => $uid,
                        'statusid' => $absentstatusid,
                        'statusset' => $statusset,
                        // A remark-only row keeps its remark: save_log() overwrites remarks that differ.
                        'remarks' => isset($log[$uid]) ? (string)$log[$uid]->remarks : '',
                        'sessionid' => (int)$target->session->id,
                        'timetaken' => $now,
                        'takenby' => $USER->id,
                    ];
                    $changes[] = (object)[
                        'runid' => $run->id,
                        'sessionid' => $target->session->id,
                        'studentid' => $uid,
                        'oldstatusid' => null,
                        'newstatusid' => $absentstatusid,
                        'matchmethod' => 'remaining',
                        'override' => 0,
                        'source' => 'local_attendancezoomimport',
                        'timecreated' => $now,
                    ];
                    $counts['markedabsent']++;
                }
            }

            $transaction = $DB->start_delegated_transaction();
            try {
                if ($sesslog) {
                    $target->att->save_log($sesslog);
                }
                if ($changes) {
                    $DB->insert_records(self::CHANGE, $changes);
                }
                foreach (array_map('intval', $decisions['remember'] ?? []) as $rowindex) {
                    $uids = $resolvedrows[$rowindex] ?? [];
                    if (count($uids) === 1 && isset($learners[$uids[0]]) && isset($proposal->rows[$rowindex])) {
                        // Never re-point an alias that belongs to a learner outside this session (another group).
                        $existing = alias_manager::map((int)$target->course->id)[normaliser::name(
                            (string)$proposal->rows[$rowindex]['name']
                        )] ?? null;
                        if ($existing !== null && !isset($learners[$existing])) {
                            continue;
                        }
                        alias_manager::remember((int)$target->course->id, (string)$proposal->rows[$rowindex]['name'], $uids[0]);
                        $counts['aliases']++;
                    }
                }
                $resolvedanywhere = array_keys($resolvedrows);
                // Never put a course participant on the ignore list: a row whose name or email matches anyone in the
                // course, even loosely, is refused (an ignore entry must not later hide a learner).
                $guard = new matcher($learners + $target->others());
                foreach (array_map('intval', $decisions['ignore'] ?? []) as $rowindex) {
                    // Only an exception row the user did not also resolve to a learner.
                    if (in_array($rowindex, $proposal->exceptions, true) && !in_array($rowindex, $resolvedanywhere, true)) {
                        $row = $proposal->rows[$rowindex];
                        if ($guard->match($row)['status'] !== matcher::UNMATCHED) {
                            $counts['ignorerefused']++;
                        } else if (alias_manager::ignore((int)$target->course->id, (string)$row['name'], (string)$row['email'])) {
                            $counts['ignoredadded']++;
                        }
                    }
                }
                $DB->update_record(self::RUN, (object)[
                'id' => $run->id,
                'status' => self::STATUS_APPLIED,
                'counts' => json_encode($counts),
                'participants' => null,
                'timemodified' => time(),
                ]);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        } finally {
            $lock->release();
        }

        \local_attendancezoomimport\event\attendance_imported::create([
            'objectid' => $run->id,
            'context' => $target->context,
            'other' => ['sessionid' => (int)$target->session->id, 'marked' => $counts['marked'],
                'overridden' => $counts['overridden'], 'changed' => $counts['changed'],
                'markedabsent' => $counts['markedabsent']],
        ])->trigger();

        return $counts;
    }
}
