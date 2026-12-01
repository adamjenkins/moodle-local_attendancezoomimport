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
 * Matches Zoom participant rows to eligible learners (brief §4a). No database access.
 *
 * Automatic methods, in order: email, name, alias, folded (diacritics removed). Everything else
 * is a suggestion that needs a person's decision. An identity conflict is never resolved
 * automatically.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matcher {
    /** @var string Matched automatically. */
    const AUTO = 'auto';
    /** @var string Needs a person's decision. */
    const REVIEW = 'review';
    /** @var string Identified as a course participant who is not an eligible learner (host, kaiako). */
    const NOTLEARNER = 'notlearner';
    /** @var string Nothing found. */
    const UNMATCHED = 'unmatched';
    /** @var string On the course's ignore list (never a learner match). */
    const IGNORED = 'ignored';

    /** @var string Review reason: email and name point at different people. */
    const REASON_CONFLICT = 'conflict';
    /** @var string Review reason: several learners fit equally. */
    const REASON_AMBIGUOUS = 'ambiguous';
    /** @var string Review reason: only a loose match. */
    const REASON_SUGGESTED = 'suggested';

    /** @var array<int, \stdClass> Eligible learners by id. */
    protected array $learners;
    /** @var array<string, int[]> learner ids by email */
    protected array $byemail = [];
    /** @var array<string, int[]> learner ids by normalised name */
    protected array $byname = [];
    /** @var array<string, int[]> learner ids by folded name */
    protected array $byfolded = [];
    /** @var array<string, int[]> learner ids by folded "lastname firstname" */
    protected array $byreversed = [];
    /** @var array<string, int[]> learner ids by folded first name */
    protected array $byfirstname = [];
    /** @var array<string, int[]> non-learner ids by email */
    protected array $otheremail = [];
    /** @var array<string, int[]> non-learner ids by folded name */
    protected array $othername = [];
    /** @var array<string, int> alias user ids by normalised alias */
    protected array $aliases;
    /** @var array{names: array<string, bool>, emails: array<string, bool>} the course's ignore list */
    protected array $ignore;

    /**
     * Constructor.
     *
     * @param array<int, \stdClass> $learners eligible learners: id, firstname, lastname, email, optional alternatename
     * @param array<int, \stdClass> $others other course participants (not eligible), same fields
     * @param array<string, int> $aliases normalised alias => user id
     * @param array $ignore ['names' => [normalised name => true], 'emails' => [email => true]]
     */
    public function __construct(array $learners, array $others = [], array $aliases = [], array $ignore = []) {
        $this->learners = $learners;
        $this->aliases = $aliases;
        $this->ignore = ['names' => $ignore['names'] ?? [], 'emails' => $ignore['emails'] ?? []];
        foreach ($learners as $id => $user) {
            $email = normaliser::email((string)($user->email ?? ''));
            if ($email !== '') {
                $this->byemail[$email][] = (int)$id;
            }
            foreach (self::user_names($user) as $name) {
                self::add($this->byname, normaliser::name($name), (int)$id);
                self::add($this->byfolded, normaliser::folded($name), (int)$id);
            }
            self::add(
                $this->byreversed,
                normaliser::folded(trim(($user->lastname ?? '') . ' ' . ($user->firstname ?? ''))),
                (int)$id
            );
            foreach (array_filter([$user->firstname ?? '', $user->alternatename ?? '']) as $first) {
                self::add($this->byfirstname, normaliser::folded($first), (int)$id);
            }
        }
        foreach ($others as $id => $user) {
            if (isset($learners[$id])) {
                continue;
            }
            $email = normaliser::email((string)($user->email ?? ''));
            if ($email !== '') {
                $this->otheremail[$email][] = (int)$id;
            }
            foreach (self::user_names($user) as $name) {
                self::add($this->othername, normaliser::folded($name), (int)$id);
            }
        }
    }

    /**
     * The full names a user is known by.
     *
     * @param \stdClass $user
     * @return string[]
     */
    protected static function user_names(\stdClass $user): array {
        $names = [];
        if (!empty($user->firstname) || !empty($user->lastname)) {
            $names[] = trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? ''));
        }
        if (!empty($user->alternatename)) {
            $names[] = trim($user->alternatename . ' ' . ($user->lastname ?? ''));
        }
        if (!empty($user->fullname)) {
            // Temporary users and the site's fullname display format.
            $names[] = $user->fullname;
        }
        return array_unique(array_filter($names));
    }

    /**
     * Adds an id under a key once.
     *
     * @param array $index
     * @param string $key
     * @param int $id
     */
    protected static function add(array &$index, string $key, int $id): void {
        if ($key === '') {
            return;
        }
        if (!isset($index[$key]) || !in_array($id, $index[$key], true)) {
            $index[$key][] = $id;
        }
    }

    /**
     * Ids found under any of several keys.
     *
     * @param array $index
     * @param string[] $keys
     * @return int[]
     */
    protected static function lookup(array $index, array $keys): array {
        $ids = [];
        foreach ($keys as $key) {
            foreach ($index[$key] ?? [] as $id) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * Matches one participant row.
     *
     * @param array $row parsed participant row (name, email)
     * @return array{status: string, method: ?string, userid: ?int, candidates: int[], reason: ?string, others: int[]}
     */
    public function match(array $row): array {
        $names = normaliser::zoom_names((string)$row['name']);
        $namekeys = array_unique(array_map([normaliser::class, 'name'], $names['exact']));
        $foldedkeys = array_unique(array_map([normaliser::class, 'folded'], $names['exact']));
        $email = normaliser::email((string)($row['email'] ?? ''));

        $byemail = $email === '' ? [] : ($this->byemail[$email] ?? []);
        $byname = self::lookup($this->byname, $namekeys);
        $byalias = [];
        foreach ($namekeys as $key) {
            if (isset($this->aliases[$key]) && isset($this->learners[$this->aliases[$key]])) {
                $byalias[$this->aliases[$key]] = $this->aliases[$key];
            }
        }
        $byalias = array_values($byalias);
        $byfolded = self::lookup($this->byfolded, $foldedkeys);
        $otheremail = $email === '' ? [] : ($this->otheremail[$email] ?? []);

        // The course's ignore list: an ignored email always wins; an ignored name yields only to a learner's own email.
        $ignored = ['status' => self::IGNORED, 'method' => null, 'userid' => null, 'candidates' => [], 'reason' => null,
            'others' => []];
        if ($email !== '' && isset($this->ignore['emails'][$email])) {
            return $ignored;
        }
        if (count($byemail) !== 1) {
            foreach ($namekeys as $key) {
                if (isset($this->ignore['names'][$key])) {
                    return $ignored;
                }
            }
        }

        // Rule 1: email.
        if (count($byemail) > 1) {
            return self::review(self::REASON_AMBIGUOUS, $byemail);
        }
        if (count($byemail) === 1) {
            $userid = $byemail[0];
            $namedothers = array_values(array_diff(array_unique(array_merge($byname, $byfolded)), [$userid]));
            $nameduser = in_array($userid, $byname, true) || in_array($userid, $byfolded, true);
            if ($namedothers && !$nameduser) {
                // The email says one learner, the name another.
                return self::review(self::REASON_CONFLICT, array_merge([$userid], $namedothers));
            }
            return self::auto('email', $userid);
        }

        // The email belongs to someone in the course who is not an eligible learner: any name match conflicts.
        if ($otheremail && ($byname || $byfolded || $byalias)) {
            return self::review(self::REASON_CONFLICT, array_unique(array_merge($byname, $byalias, $byfolded)));
        }

        // Rule 2: exact name.
        if (count($byname) > 1) {
            return self::review(self::REASON_AMBIGUOUS, $byname);
        }
        if (count($byname) === 1) {
            if ($byalias && $byalias !== $byname) {
                return self::review(self::REASON_CONFLICT, array_unique(array_merge($byname, $byalias)));
            }
            return self::auto('name', $byname[0]);
        }

        // Rule 3: remembered alias.
        if (count($byalias) > 1) {
            return self::review(self::REASON_AMBIGUOUS, $byalias);
        }
        if (count($byalias) === 1) {
            if ($byfolded && !in_array($byalias[0], $byfolded, true)) {
                return self::review(self::REASON_CONFLICT, array_unique(array_merge($byalias, $byfolded)));
            }
            return self::auto('alias', $byalias[0]);
        }

        // Rule 4: name without diacritics.
        if (count($byfolded) > 1) {
            return self::review(self::REASON_AMBIGUOUS, $byfolded);
        }
        if (count($byfolded) === 1) {
            return self::auto('folded', $byfolded[0]);
        }

        // A course participant who is not an eligible learner (host, kaiako, support staff).
        $others = array_unique(array_merge($otheremail, self::lookup($this->othername, $foldedkeys)));
        if ($others) {
            return ['status' => self::NOTLEARNER, 'method' => null, 'userid' => null, 'candidates' => [],
                'reason' => null, 'others' => array_values($others)];
        }

        // Rule 5: suggestions only.
        $suggested = $this->suggest(array_merge($names['exact'], $names['loose']));
        if ($suggested) {
            return self::review(self::REASON_SUGGESTED, $suggested);
        }

        // Rule 6.
        return ['status' => self::UNMATCHED, 'method' => null, 'userid' => null, 'candidates' => [],
            'reason' => null, 'others' => []];
    }

    /**
     * Loose candidates: reversed order, a known first name alone, a partial name or a spelling variation.
     *
     * @param string[] $names
     * @return int[]
     */
    protected function suggest(array $names): array {
        $found = [];
        foreach ($names as $name) {
            $folded = normaliser::folded($name);
            if ($folded === '') {
                continue;
            }
            $tokens = explode(' ', $folded);
            foreach ($this->byreversed[$folded] ?? [] as $id) {
                $found[$id] = $id;
            }
            foreach ($this->byname as $key => $ids) {
                // Byname keys are not folded; compare folded forms.
                $learnerfolded = normaliser::folded($key);
                $learnertokens = explode(' ', $learnerfolded);
                $partial = count($tokens) >= 2 && count(array_intersect($tokens, $learnertokens)) >= 2;
                $firstandlast = count($learnertokens) >= 2 && count($tokens) >= 2
                    && $tokens[0] === $learnertokens[0] && end($tokens) === end($learnertokens);
                $spelling = \core_text::strlen($folded) >= 6
                    && abs(strlen($folded) - strlen($learnerfolded)) <= 2
                    && levenshtein($folded, $learnerfolded) <= 2;
                if ($partial || $firstandlast || $spelling) {
                    foreach ($ids as $id) {
                        $found[$id] = $id;
                    }
                }
            }
            if (count($tokens) === 1) {
                $ids = $this->byfirstname[$folded] ?? [];
                if (count($ids) === 1) {
                    $found[$ids[0]] = $ids[0];
                }
            }
        }
        return array_values($found);
    }

    /**
     * An automatic result.
     *
     * @param string $method
     * @param int $userid
     * @return array
     */
    protected static function auto(string $method, int $userid): array {
        return ['status' => self::AUTO, 'method' => $method, 'userid' => $userid, 'candidates' => [$userid],
            'reason' => null, 'others' => []];
    }

    /**
     * A result that needs review.
     *
     * @param string $reason
     * @param int[] $candidates
     * @return array
     */
    protected static function review(string $reason, array $candidates): array {
        return ['status' => self::REVIEW, 'method' => null, 'userid' => null,
            'candidates' => array_values(array_unique(array_map('intval', $candidates))), 'reason' => $reason, 'others' => []];
    }
}
