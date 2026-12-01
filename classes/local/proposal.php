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

/**
 * What an import would do: per participant row, and per learner (one update per learner, brief §4b).
 *
 * Built from the stored participant rows and the session's CURRENT learners, aliases and log every
 * time it is needed, so the review screen and the apply step never act on stale data.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proposal {
    /** @var string No record yet: will be marked. */
    const ACTION_MARK = 'mark';
    /** @var string Already has the status being applied. */
    const ACTION_ALREADY = 'already';
    /** @var string Has another recorded status: preserved unless overridden. */
    const ACTION_PRESERVE = 'preserve';
    /** @var string Enrolment not active at the session time: cannot be marked. */
    const ACTION_UNMARKABLE = 'unmarkable';

    /** @var string Duration below the minimum on every row. */
    const DURATION_BELOW = 'below';
    /** @var string No single row reaches the minimum but the rows together do (devices may overlap). */
    const DURATION_COMBINED = 'combined';
    /** @var string No duration recorded. */
    const DURATION_UNKNOWN = 'unknown';

    /** @var array<int, array> participant rows with their match, by row index */
    public array $rows = [];
    /** @var array<int, array> matched learners, by user id */
    public array $learners = [];
    /** @var int[] row indexes needing review (conflict, ambiguous, suggested) or unmatched */
    public array $exceptions = [];
    /** @var int[] row indexes identified as non-learners */
    public array $notlearners = [];
    /** @var int[] row indexes on the course's ignore list */
    public array $ignored = [];
    /** @var array<int, int[]> learner id => exception row indexes naming them as a candidate */
    public array $candidaterows = [];
    /** @var int[] eligible markable learners not found in the report */
    public array $notinreport = [];
    /** @var array<int, int> current status by learner id (0 = no record), the snapshot the review shows */
    public array $snapshot = [];
    /** @var int status being applied */
    public int $statusid;

    /**
     * Builds the proposal.
     *
     * @param array $participants parsed participant rows
     * @param array<int, \stdClass> $learners eligible learners (session_target::learners())
     * @param array<int, \stdClass> $others other course participants
     * @param array<string, int> $aliases normalised alias => user id
     * @param array<int, \stdClass> $log current log by user id
     * @param int $statusid status to apply
     * @param int $minduration minimum minutes, 0 = off
     * @param array $ignore the course's ignore list (alias_manager::ignore_map())
     */
    public function __construct(
        array $participants,
        array $learners,
        array $others,
        array $aliases,
        array $log,
        int $statusid,
        int $minduration = 0,
        array $ignore = []
    ) {
        $this->statusid = $statusid;
        $matcher = new matcher($learners, $others, $aliases, $ignore);

        foreach ($participants as $index => $row) {
            $match = $matcher->match($row);
            $this->rows[$index] = $row + ['index' => $index, 'match' => $match];
            if ($match['status'] === matcher::AUTO) {
                $uid = $match['userid'];
                if (!isset($this->learners[$uid])) {
                    $this->learners[$uid] = ['userid' => $uid, 'rows' => [], 'methods' => []];
                }
                $this->learners[$uid]['rows'][] = $index;
                $this->learners[$uid]['methods'][$match['method']] = $match['method'];
            } else if ($match['status'] === matcher::NOTLEARNER) {
                $this->notlearners[] = $index;
            } else if ($match['status'] === matcher::IGNORED) {
                $this->ignored[] = $index;
            } else {
                $this->exceptions[] = $index;
                foreach ($match['candidates'] as $uid) {
                    $this->candidaterows[(int)$uid][] = $index;
                }
            }
        }

        foreach ($learners as $uid => $learner) {
            $this->snapshot[(int)$uid] = isset($log[$uid]) ? (int)$log[$uid]->statusid : 0;
        }

        foreach ($this->learners as $uid => &$entry) {
            $entry['method'] = self::best_method($entry['methods']);
            $entry['current'] = $this->snapshot[$uid] ?? 0;
            $entry['remarks'] = isset($log[$uid]) ? (string)$log[$uid]->remarks : '';
            $entry['action'] = self::action($learners[$uid], $entry['current'], $statusid);
            $entry['duration'] = $this->duration_flag($entry['rows'], $minduration);
            $entry['selected'] = $entry['action'] === self::ACTION_MARK && $entry['duration'] === null;
        }
        unset($entry);

        foreach ($learners as $uid => $learner) {
            if (!isset($this->learners[$uid]) && !empty($learner->markable)) {
                $this->notinreport[] = (int)$uid;
            }
        }
    }

    /**
     * Learners the "also mark the remaining learners" option would mark: eligible, markable, nothing recorded
     * at the time of the snapshot, and not among the learners being marked by this import.
     *
     * @param array<int, \stdClass> $learners
     * @param int[] $marking learner ids this import marks
     * @return int[]
     */
    public function remaining(array $learners, array $marking): array {
        $marking = array_flip($marking);
        $remaining = [];
        foreach ($learners as $uid => $learner) {
            $uid = (int)$uid;
            if (!empty($learner->markable) && ($this->snapshot[$uid] ?? 0) === 0 && !isset($marking[$uid])) {
                $remaining[] = $uid;
            }
        }
        return $remaining;
    }

    /**
     * Learner ids selected for marking by default.
     *
     * @return int[]
     */
    public function default_marking(): array {
        $ids = [];
        foreach ($this->learners as $uid => $entry) {
            if ($entry['selected']) {
                $ids[] = (int)$uid;
            }
        }
        return $ids;
    }

    /**
     * The action for a learner given what is recorded now.
     *
     * @param \stdClass $learner
     * @param int $current current status id, 0 = none
     * @param int $statusid status being applied
     * @return string
     */
    public static function action(\stdClass $learner, int $current, int $statusid): string {
        if (empty($learner->markable)) {
            return self::ACTION_UNMARKABLE;
        }
        if ($current === 0) {
            return self::ACTION_MARK;
        }
        return $current === $statusid ? self::ACTION_ALREADY : self::ACTION_PRESERVE;
    }

    /**
     * The strongest automatic method among a learner's rows.
     *
     * @param string[] $methods
     * @return string
     */
    protected static function best_method(array $methods): string {
        foreach (['email', 'name', 'alias', 'folded'] as $method) {
            if (isset($methods[$method])) {
                return $method;
            }
        }
        return 'manual';
    }

    /**
     * The minimum-duration flag for a set of rows (brief §5c), null when none applies.
     *
     * @param int[] $indexes
     * @param int $minduration
     * @return string|null
     */
    public function duration_flag(array $indexes, int $minduration): ?string {
        if ($minduration <= 0) {
            return null;
        }
        $max = null;
        $sum = 0.0;
        foreach ($indexes as $index) {
            $duration = $this->rows[$index]['duration'] ?? null;
            if ($duration === null) {
                continue;
            }
            $max = $max === null ? $duration : max($max, $duration);
            $sum += $duration;
        }
        if ($max === null) {
            return self::DURATION_UNKNOWN;
        }
        if ($max >= $minduration) {
            return null;
        }
        return $sum >= $minduration ? self::DURATION_COMBINED : self::DURATION_BELOW;
    }

    /**
     * Summary counts for the review screen (brief §3b).
     *
     * @return array<string, int>
     */
    public function counts(): array {
        $counts = [
            'rows' => count($this->rows),
            'auto' => count($this->learners),
            'review' => 0,
            'unmatched' => 0,
            'notlearners' => count($this->notlearners),
            'ignored' => count($this->ignored),
            'notinreport' => count($this->notinreport),
            'preserved' => 0,
            'already' => 0,
            'tomark' => 0,
            'unmarkable' => 0,
            'flagged' => 0,
        ];
        foreach ($this->exceptions as $index) {
            if ($this->rows[$index]['match']['status'] === matcher::UNMATCHED) {
                $counts['unmatched']++;
            } else {
                $counts['review']++;
            }
        }
        foreach ($this->learners as $entry) {
            switch ($entry['action']) {
                case self::ACTION_PRESERVE:
                    $counts['preserved']++;
                    break;
                case self::ACTION_ALREADY:
                    $counts['already']++;
                    break;
                case self::ACTION_UNMARKABLE:
                    $counts['unmarkable']++;
                    break;
                default:
                    if ($entry['selected']) {
                        $counts['tomark']++;
                    } else {
                        $counts['flagged']++;
                    }
            }
        }
        return $counts;
    }
}
