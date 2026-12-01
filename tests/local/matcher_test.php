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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the matching rules (brief §4a) and the proposal (§4b, §5).
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(matcher::class)]
#[CoversClass(proposal::class)]
final class matcher_test extends \basic_testcase {
    /**
     * Synthetic learners.
     *
     * @return array<int, \stdClass>
     */
    protected function learners(): array {
        $make = fn($id, $first, $last, $email) => (object)['id' => $id, 'firstname' => $first, 'lastname' => $last,
            'email' => $email, 'markable' => true];
        return [
            1 => $make(1, 'Aroha', 'Ngata', 'aroha.ngata@example.com'),
            2 => $make(2, 'Hemi', 'Walker', 'hemi.walker@example.com'),
            3 => $make(3, 'Mere', 'Rāwiri', 'mere.rawiri@example.com'),
            4 => $make(4, 'Ana', 'Smith', 'ana1@example.com'),
            5 => $make(5, 'Ana', 'Smith', 'ana2@example.com'),
            6 => $make(6, 'Wiremu', 'Tane', 'wiremu.tane@example.com'),
            7 => $make(7, 'Kiri', 'Tane', 'kiri.tane@example.com'),
            8 => $make(8, 'Nikau', 'Pene', 'nikau@example.com'),
            9 => $make(9, 'Tui', 'Rangi', 'tui@example.com'),
        ];
    }

    /**
     * Course participants who are not learners.
     *
     * @return array<int, \stdClass>
     */
    protected function others(): array {
        return [20 => (object)['id' => 20, 'firstname' => 'Test', 'lastname' => 'Host', 'email' => 'host@example.com']];
    }

    /**
     * Runs one row.
     *
     * @param string $name
     * @param string $email
     * @param array $aliases
     * @return array
     */
    protected function match(string $name, string $email = '', array $aliases = []): array {
        return (new matcher($this->learners(), $this->others(), $aliases))->match(['name' => $name, 'email' => $email]);
    }

    /**
     * Each rule in order, and the cases that must go to review.
     */
    public function test_rules(): void {
        $r = $this->match('Someone Else', 'Aroha.Ngata@EXAMPLE.com');
        $this->assertSame([matcher::AUTO, 'email', 1], [$r['status'], $r['method'], $r['userid']]);

        $r = $this->match('hemi   WALKER');
        $this->assertSame([matcher::AUTO, 'name', 2], [$r['status'], $r['method'], $r['userid']]);

        $r = $this->match('Hemi Walker | Taiwhirinaki (Hemi Walker)');
        $this->assertSame([matcher::AUTO, 'name', 2], [$r['status'], $r['method'], $r['userid']]);

        $r = $this->match('Koro', '', [normaliser::name('Koro') => 9]);
        $this->assertSame([matcher::AUTO, 'alias', 9], [$r['status'], $r['method'], $r['userid']]);

        $r = $this->match('mere rawiri');
        $this->assertSame([matcher::AUTO, 'folded', 3], [$r['status'], $r['method'], $r['userid']]);

        $r = $this->match('Mere Rāwiri');
        $this->assertSame([matcher::AUTO, 'name', 3], [$r['status'], $r['method'], $r['userid']]);
    }

    /**
     * Identity conflicts, duplicate names and loose matches never resolve automatically.
     */
    public function test_review_cases(): void {
        // Email says Wiremu, name says Kiri.
        $r = $this->match('Kiri Tane', 'wiremu.tane@example.com');
        $this->assertSame([matcher::REVIEW, matcher::REASON_CONFLICT], [$r['status'], $r['reason']]);
        $this->assertEqualsCanonicalizing([6, 7], $r['candidates']);

        // Two learners share the name.
        $r = $this->match('Ana Smith');
        $this->assertSame([matcher::REVIEW, matcher::REASON_AMBIGUOUS], [$r['status'], $r['reason']]);
        $this->assertEqualsCanonicalizing([4, 5], $r['candidates']);

        // Email of a non-learner, name of a learner.
        $r = $this->match('Tui Rangi', 'host@example.com');
        $this->assertSame(matcher::REASON_CONFLICT, $r['reason']);

        // An alias contradicted by an exact name.
        $r = $this->match('Hemi Walker', '', [normaliser::name('Hemi Walker') => 9]);
        $this->assertSame(matcher::REASON_CONFLICT, $r['reason']);

        // Reversed order, comma form: a suggestion only.
        $r = $this->match('Pene, Nikau');
        $this->assertSame([matcher::REVIEW, matcher::REASON_SUGGESTED, [8]], [$r['status'], $r['reason'], $r['candidates']]);

        // Spelling variation.
        $r = $this->match('Aroha Ngatta');
        $this->assertSame([matcher::REVIEW, matcher::REASON_SUGGESTED, [1]], [$r['status'], $r['reason'], $r['candidates']]);

        // The name without its bracketed nickname is exact; the nickname form is only ever suggested.
        $r = $this->match('Kiri (Wiremu) Tane');
        $this->assertSame([matcher::AUTO, 7], [$r['status'], $r['userid']]);
        $r = $this->match('Pita (Wiremu) Tane');
        $this->assertSame([matcher::REVIEW, matcher::REASON_SUGGESTED], [$r['status'], $r['reason']]);
        $this->assertContains(6, $r['candidates']);

        // The course's ignore list: an ignored email wins, an ignored name yields to a learner's own email.
        $ignore = ['names' => [normaliser::name('Hemi Walker') => true], 'emails' => ['listener@example.com' => true]];
        $m = new matcher($this->learners(), [], [], $ignore);
        // An ignore entry hides only participants with no learner evidence; otherwise a person decides (B1).
        $this->assertSame(matcher::IGNORED, $m->match(['name' => 'Kaiako Listener', 'email' => 'listener@example.com'])['status']);
        $r = $m->match(['name' => 'Aroha Ngata', 'email' => 'listener@example.com']);
        $this->assertSame([matcher::REVIEW, matcher::REASON_CONFLICT, [1]], [$r['status'], $r['reason'], $r['candidates']]);
        $r = $m->match(['name' => 'Hemi Walker', 'email' => '']);
        $this->assertSame([matcher::REVIEW, matcher::REASON_CONFLICT, [2]], [$r['status'], $r['reason'], $r['candidates']]);
        $r = $m->match(['name' => 'Hemi Walker', 'email' => 'hemi.walker@example.com']);
        $this->assertSame([matcher::REVIEW, [2]], [$r['status'], $r['candidates']]);

        // S-A: names that differ only by a macron go to review, never to the exact one.
        $learners = $this->learners();
        $learners[30] = (object)['id' => 30, 'firstname' => 'Mere', 'lastname' => 'Rawiri', 'email' => '', 'markable' => true];
        $m = new matcher($learners);
        $r = $m->match(['name' => 'Mere Rawiri', 'email' => '']);
        $this->assertSame([matcher::REVIEW, matcher::REASON_AMBIGUOUS], [$r['status'], $r['reason']]);
        $this->assertEqualsCanonicalizing([3, 30], $r['candidates']);

        // S-B: an email of A with a name that is B's alias, or that also names B, is a conflict.
        $r = $this->match('Koro', 'aroha.ngata@example.com', [normaliser::name('Koro') => 9]);
        $this->assertSame([matcher::REVIEW, matcher::REASON_CONFLICT], [$r['status'], $r['reason']]);
        $this->assertEqualsCanonicalizing([1, 9], $r['candidates']);
        $r = $this->match('Aroha Ngata & Tui Rangi', 'aroha.ngata@example.com');
        $this->assertSame(matcher::REVIEW, $r['status']);
        $this->assertEqualsCanonicalizing([1, 9], $r['candidates']);

        // S-C: a one-word alias that is also another learner's first name is no longer unique.
        $r = $this->match('Tui', '', [normaliser::name('Tui') => 1]);
        $this->assertSame([matcher::REVIEW, matcher::REASON_AMBIGUOUS], [$r['status'], $r['reason']]);
        $this->assertEqualsCanonicalizing([1, 9], $r['candidates']);

        // Two people on one device: both are candidates for review.
        $r = $this->match('Hemi Walker & Tui Rangi');
        $this->assertSame([matcher::REVIEW, matcher::REASON_AMBIGUOUS], [$r['status'], $r['reason']]);
        $this->assertEqualsCanonicalizing([2, 9], $r['candidates']);

        // Host and nobody.
        $this->assertSame(matcher::NOTLEARNER, $this->match('Test Host', 'host@example.com')['status']);
        $this->assertSame(matcher::NOTLEARNER, $this->match('test host')['status']);
        $this->assertSame(matcher::UNMATCHED, $this->match('Unknown Person')['status']);
    }

    /**
     * An alias to someone who is not an eligible learner of this session is ignored.
     */
    public function test_alias_out_of_scope(): void {
        $r = $this->match('Koro', '', [normaliser::name('Koro') => 999]);
        $this->assertSame(matcher::UNMATCHED, $r['status']);
    }

    /**
     * Duplicate rows give one learner entry; existing statuses are protected; durations are flagged.
     */
    public function test_proposal(): void {
        $participants = [
            ['line' => 5, 'name' => 'mere rawiri', 'email' => '', 'duration' => 20.0],
            ['line' => 6, 'name' => 'Mere Rāwiri (phone)', 'email' => '', 'duration' => 25.0],
            ['line' => 7, 'name' => 'Tui Rangi', 'email' => '', 'duration' => 100.0],
            ['line' => 8, 'name' => 'Aroha Ngata', 'email' => '', 'duration' => 10.0],
            ['line' => 9, 'name' => 'Hemi Walker', 'email' => '', 'duration' => 60.0],
            ['line' => 10, 'name' => 'Ana Smith', 'email' => '', 'duration' => 60.0],
        ];
        $learners = $this->learners();
        $learners[2]->markable = false;
        $present = 50;
        $absent = 53;
        $log = [9 => (object)['studentid' => 9, 'statusid' => $absent, 'remarks' => 'note']];

        $p = new proposal($participants, $learners, $this->others(), [], $log, $present, 30);

        $this->assertCount(4, $p->learners);
        $this->assertSame([0, 1], $p->learners[3]['rows']);
        $this->assertSame(proposal::ACTION_MARK, $p->learners[3]['action']);
        // 20 + 25 reaches 30 only when summed: flagged, not selected.
        $this->assertSame(proposal::DURATION_COMBINED, $p->learners[3]['duration']);
        $this->assertFalse($p->learners[3]['selected']);

        $this->assertSame(proposal::ACTION_PRESERVE, $p->learners[9]['action']);
        $this->assertFalse($p->learners[9]['selected']);

        $this->assertSame(proposal::DURATION_BELOW, $p->learners[1]['duration']);
        $this->assertSame(proposal::ACTION_UNMARKABLE, $p->learners[2]['action']);
        $this->assertSame([5], $p->exceptions);
        $this->assertSame(0, $p->snapshot[3]);
        $this->assertSame($absent, $p->snapshot[9]);
        $this->assertNotContains(2, $p->notinreport, 'unmarkable learners are not listed as missing');

        // Without a minimum, appearing is enough.
        $p = new proposal($participants, $this->learners(), [], [], [], $present, 0);
        $this->assertTrue($p->learners[3]['selected']);
        $this->assertTrue($p->learners[1]['selected']);
        $this->assertSame(proposal::ACTION_ALREADY, proposal::action($learners[1], $present, $present));
    }
}
