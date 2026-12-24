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
 * End-to-end tests of an import into a real mod_attendance session.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(importer::class)]
#[CoversClass(session_target::class)]
#[CoversClass(alias_manager::class)]
final class importer_test extends \advanced_testcase {
    /** @var \stdClass */
    protected \stdClass $course;
    /** @var \stdClass attendance course module */
    protected \stdClass $cm;
    /** @var \stdClass */
    protected \stdClass $session;
    /** @var \stdClass */
    protected \stdClass $teacher;
    /** @var array<string, \stdClass> learners by first name */
    protected array $users = [];
    /** @var array<string, int> status ids by acronym */
    protected array $statuses = [];

    /**
     * Course, Attendance activity, a session on the fixture's meeting day, learners matching the fixture.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Pacific/Auckland');
        $gen = $this->getDataGenerator();
        // Attendance grades only sessions on or after the course start (mod_attendance classes/summary.php).
        $this->course = $gen->create_course(['summary' => '',
            'startdate' => (new \DateTimeImmutable('2026-01-01', new \DateTimeZone('Pacific/Auckland')))->getTimestamp()]);
        $attendance = $gen->create_module('attendance', ['course' => $this->course->id]);
        $this->cm = get_coursemodule_from_instance('attendance', $attendance->id, 0, false, MUST_EXIST);
        $this->session = $gen->get_plugin_generator('local_attendancezoomimport')->create_session(
            ['cmid' => $this->cm->id, 'date' => '2026-11-26 14:30']
        );
        foreach ($DB->get_records('attendance_statuses', ['attendanceid' => $attendance->id, 'deleted' => 0]) as $status) {
            $this->statuses[$status->acronym] = (int)$status->id;
        }

        $this->teacher = $gen->create_user(['firstname' => 'Test', 'lastname' => 'Host', 'email' => 'host@example.com']);
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        foreach (
            [
            ['Aroha', 'Ngata', 'aroha.ngata@example.com'],
            ['Hemi', 'Walker', 'hemi.walker@example.com'],
            ['Mere', 'Rāwiri', 'mere.rawiri@example.com'],
            ['Ana', 'Smith', 'ana1@example.com'],
            ['Ana2', 'Smith', 'ana2@example.com'],
            ['Wiremu', 'Tane', 'wiremu.tane@example.com'],
            ['Kiri', 'Tane', 'kiri.tane@example.com'],
            ['Nikau', 'Pene', 'nikau@example.com'],
            ['Tui', 'Rangi', 'tui@example.com'],
            ] as [$first, $last, $email]
        ) {
            $user = $gen->create_user(['firstname' => $first === 'Ana2' ? 'Ana' : $first, 'lastname' => $last,
                'email' => $email]);
            // Enrolled before the session: Attendance does not mark a learner whose enrolment starts after it.
            $gen->enrol_user($user->id, $this->course->id, 'student', 'manual', $this->session->sessdate - 30 * DAYSECS);
            $this->users[$first] = $user;
        }
        // Tui already has Absent recorded, with a remark.
        $gen->get_plugin_generator('local_attendancezoomimport')->create_record(['cmid' => $this->cm->id,
            'sessionid' => $this->session->id, 'userid' => $this->users['Tui']->id, 'status' => 'A', 'remarks' => 'Sick note']);
        $this->setUser($this->teacher);
    }

    /**
     * A target for the session.
     *
     * @return session_target
     */
    protected function target(): session_target {
        return new session_target(
            get_coursemodule_from_id('attendance', $this->cm->id, 0, false, MUST_EXIST),
            (int)$this->session->id
        );
    }

    /**
     * Uploads the fixture.
     *
     * @return \stdClass run
     */
    protected function upload(): \stdClass {
        $content = file_get_contents(__DIR__ . '/../fixtures/zoom_synthetic.csv');
        $runid = importer::create_run($this->target(), 'zoom.csv', $content, 0, 0);
        return importer::get_run($runid);
    }

    /**
     * What the review form posts when the user changes nothing, plus overrides.
     *
     * @param \stdClass $run
     * @param array $extra
     * @return array
     */
    protected function defaults(\stdClass $run, array $extra = []): array {
        $target = $this->target();
        $statusid = importer::effective_status($target, $run);
        $proposal = importer::proposal($target, $run, $statusid);
        return $extra + [
            'statusid' => $statusid,
            'approve' => $proposal->default_marking(),
            'override' => [],
            'resolve' => [],
            'remember' => [],
            'ignore' => [],
            'snapshot' => $proposal->snapshot,
            'dateconfirmed' => false,
        ];
    }

    /**
     * Current log as user id => status acronym.
     *
     * @return array<int, string>
     */
    protected function log(): array {
        global $DB;
        $acronyms = array_flip($this->statuses);
        $out = [];
        foreach ($DB->get_records('attendance_log', ['sessionid' => $this->session->id]) as $row) {
            $this->assertArrayNotHasKey((int)$row->studentid, $out, 'one log row per learner');
            $out[(int)$row->studentid] = $acronyms[(int)$row->statusid];
        }
        return $out;
    }

    /**
     * Row index of a fixture participant.
     *
     * @param \stdClass $run
     * @param string $name
     * @return int
     */
    protected function row(\stdClass $run, string $name): int {
        foreach (json_decode($run->participants, true) as $index => $row) {
            if ($row['name'] === $name) {
                return $index;
            }
        }
        $this->fail("No row $name");
    }

    /**
     * The default import marks confident matches Present once, preserves recorded statuses and writes the audit.
     */
    public function test_default_import(): void {
        global $DB;
        $run = $this->upload();
        $target = $this->target();
        $this->assertSame($this->statuses['P'], importer::effective_status($target, $run), 'top-graded status');
        $this->assertSame('match', importer::date_check($target, $run));

        $proposal = importer::proposal($target, $run, $this->statuses['P']);
        $counts = $proposal->counts();
        $this->assertSame(10, $counts['rows']);
        $this->assertSame(1, $counts['notlearners'], 'the host');
        $this->assertSame(1, $counts['unmatched']);
        $this->assertSame(3, $counts['review'], 'Ana Smith, Kiri/Wiremu conflict, reversed Pene');
        $this->assertSame(3, $counts['tomark']);
        $this->assertSame(1, $counts['preserved']);

        $sink = $this->redirectEvents();
        $result = importer::apply($target, $run, $this->defaults($run));
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame(3, $result['marked']);
        $this->assertSame(4, $result['skippedrows'], 'three review rows and the unmatched one');
        $this->assertSame(1, $result['preserved'], 'Tui keeps Absent');
        $this->assertSame(0, $result['already']);
        $log = $this->log();
        $this->assertSame('P', $log[$this->users['Aroha']->id]);
        $this->assertSame('P', $log[$this->users['Hemi']->id]);
        $this->assertSame('P', $log[$this->users['Mere']->id], 'two Zoom rows, one record');
        $this->assertSame('A', $log[$this->users['Tui']->id]);
        $this->assertCount(4, $log);
        $this->assertSame('Sick note', $DB->get_field(
            'attendance_log',
            'remarks',
            ['sessionid' => $this->session->id, 'studentid' => $this->users['Tui']->id]
        ));

        $classes = array_map(fn($e) => get_class($e), $events);
        $this->assertSame(1, count(array_keys($classes, 'mod_attendance\event\attendance_taken')));
        $this->assertContains('local_attendancezoomimport\event\attendance_imported', $classes);

        $changes = $DB->get_records(importer::CHANGE, ['runid' => $run->id]);
        $this->assertCount(3, $changes);
        foreach ($changes as $change) {
            $this->assertNull($change->oldstatusid);
            $this->assertSame('local_attendancezoomimport', $change->source);
        }
        $methods = array_column($changes, 'matchmethod', 'studentid');
        $this->assertSame('email', $methods[$this->users['Aroha']->id]);
        $this->assertSame('name', $methods[$this->users['Hemi']->id]);

        $run = $DB->get_record(importer::RUN, ['id' => $run->id]);
        $this->assertSame(importer::STATUS_APPLIED, $run->status);
        $this->assertNull($run->participants, 'participant rows are not retained after apply');

        // Grades follow, as for a manual take (grade 100 by the Attendance generator).
        $grades = grade_get_grades(
            $this->course->id,
            'mod',
            'attendance',
            $this->cm->instance,
            [$this->users['Aroha']->id]
        );
        $this->assertEquals(100.0, (float)reset($grades->items[0]->grades)->grade);
    }

    /**
     * Re-importing the same file changes nothing and is flagged on review.
     */
    public function test_repeat_import(): void {
        global $DB;
        $first = $this->upload();
        importer::apply($this->target(), $first, $this->defaults($first));
        $before = $DB->count_records('attendance_log', ['sessionid' => $this->session->id]);

        $second = $this->upload();
        $this->assertNotNull(importer::previous_import($second));
        $result = importer::apply($this->target(), $second, $this->defaults($second));
        $this->assertSame(0, $result['marked']);
        $this->assertSame(3, $result['already']);
        $this->assertSame(1, $result['preserved']);
        $this->assertSame($before, $DB->count_records('attendance_log', ['sessionid' => $this->session->id]));
        $this->assertSame(0, $DB->count_records(importer::CHANGE, ['runid' => $second->id]));
    }

    /**
     * Manual resolution, a remembered alias used next time, the ignore list, and skipping.
     */
    public function test_resolve_remember_ignore(): void {
        global $DB;
        $run = $this->upload();
        $ana = $this->row($run, 'Ana Smith');
        $pene = $this->row($run, 'Pene, Nikau');
        $unknown = $this->row($run, 'Unknown Person');
        $result = importer::apply($this->target(), $run, $this->defaults($run, [
            'resolve' => [$ana => [$this->users['Ana']->id], $pene => [$this->users['Nikau']->id]],
            'remember' => [$pene],
            'ignore' => [$unknown],
        ]));
        $this->assertSame(5, $result['marked']);
        $this->assertSame(2, $result['skippedrows'], 'the Kiri/Wiremu conflict and the newly ignored row');
        $this->assertSame(1, $result['aliases']);
        $this->assertSame(1, $result['ignoredadded']);
        $log = $this->log();
        $this->assertSame('P', $log[$this->users['Ana']->id]);
        $this->assertArrayNotHasKey($this->users['Ana2']->id, $log);
        $this->assertSame('manual', $DB->get_field(
            importer::CHANGE,
            'matchmethod',
            ['runid' => $run->id, 'studentid' => $this->users['Nikau']->id]
        ));

        // Next week: the alias matches automatically, the ignored participant is no longer an exception.
        $next = $this->upload();
        $proposal = importer::proposal($this->target(), $next, $this->statuses['P']);
        $this->assertSame('alias', $proposal->learners[$this->users['Nikau']->id]['method']);
        $this->assertContains($unknown, $proposal->ignored);
        $this->assertNotContains($unknown, $proposal->exceptions);

        // A choice of someone who is not an eligible learner is refused.
        $result = importer::apply($this->target(), $next, $this->defaults($next, [
            'resolve' => [$this->row($next, 'Ana Smith') => [$this->teacher->id]],
        ]));
        $this->assertSame(1, $result['noteligible']);
        $this->assertArrayNotHasKey($this->teacher->id, $this->log());
    }

    /**
     * Overrides need mod/attendance:changeattendances and keep the remark.
     */
    public function test_override(): void {
        global $DB;
        $tui = $this->users['Tui']->id;
        $context = \context_module::instance($this->cm->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/attendance:changeattendances', CAP_PROHIBIT, $roleid, $context->id);

        $run = $this->upload();
        $result = importer::apply($this->target(), $run, $this->defaults($run, ['override' => [$tui]]));
        $this->assertSame(1, $result['overridedenied']);
        $this->assertSame('A', $this->log()[$tui]);

        unassign_capability('mod/attendance:changeattendances', $roleid, $context->id);
        $run = $this->upload();
        $result = importer::apply($this->target(), $run, $this->defaults($run, ['override' => [$tui]]));
        $this->assertSame(1, $result['overridden']);
        $this->assertSame('P', $this->log()[$tui]);
        $change = $DB->get_record(importer::CHANGE, ['runid' => $run->id, 'studentid' => $tui]);
        $this->assertSame(1, (int)$change->override);
        $this->assertSame($this->statuses['A'], (int)$change->oldstatusid);
        $this->assertSame('Sick note', $DB->get_field(
            'attendance_log',
            'remarks',
            ['sessionid' => $this->session->id, 'studentid' => $tui]
        ));
    }

    /**
     * A record written by someone else after the review was shown is not overwritten.
     */
    public function test_changed_since_preview(): void {
        $run = $this->upload();
        $decisions = $this->defaults($run);
        // Another writer records Late for Aroha after the review screen was built.
        $this->getDataGenerator()->get_plugin_generator('local_attendancezoomimport')->create_record(['cmid' => $this->cm->id,
            'sessionid' => $this->session->id, 'userid' => $this->users['Aroha']->id, 'status' => 'L']);
        $result = importer::apply($this->target(), $run, $decisions);
        $this->assertSame(1, $result['changed']);
        $this->assertSame(2, $result['marked']);
        $this->assertSame('L', $this->log()[$this->users['Aroha']->id]);
    }

    /**
     * "Also mark the remaining learners": only learners with nothing recorded, never a recorded status.
     */
    public function test_mark_remaining(): void {
        global $DB;
        $target = $this->target();
        $absent = $target->default_absent_status();
        $this->assertSame($this->statuses['A'], $absent, 'lowest-graded status when none is set-when-unmarked');

        $run = $this->upload();
        // Off by default: nobody else is touched.
        importer::apply($target, $run, $this->defaults($run));
        $this->assertCount(4, $this->log());

        $run = $this->upload();
        $result = importer::apply($this->target(), $run, $this->defaults($run, ['markabsent' => 1,
            'absentstatusid' => $absent]));
        $log = $this->log();
        // Ana, Ana2, Wiremu, Kiri, Nikau had nothing recorded.
        $this->assertSame(5, $result['markedabsent']);
        $this->assertCount(9, $log);
        foreach (['Ana', 'Ana2', 'Wiremu', 'Kiri', 'Nikau'] as $first) {
            $this->assertSame('A', $log[$this->users[$first]->id]);
        }
        $this->assertSame('P', $log[$this->users['Aroha']->id]);
        $this->assertSame('remaining', $DB->get_field(
            importer::CHANGE,
            'matchmethod',
            ['runid' => $run->id, 'studentid' => $this->users['Nikau']->id]
        ));

        // The set-when-unmarked status wins when exactly one has it.
        $DB->set_field('attendance_statuses', 'setunmarked', 1, ['id' => $this->statuses['E']]);
        $this->assertSame($this->statuses['E'], $this->target()->default_absent_status());

        // The same status as Present is refused.
        $run = $this->upload();
        $this->expectExceptionMessage(get_string('error:badabsentstatus', 'local_attendancezoomimport'));
        importer::apply($this->target(), $run, $this->defaults($run, ['markabsent' => 1,
            'absentstatusid' => $this->statuses['P']]));
    }

    /**
     * A group session sees only its group, and a teacher outside the group cannot import.
     */
    public function test_group_boundaries(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $group = $gen->create_group(['courseid' => $this->course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->users['Aroha']->id]);
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->cm->id]);
        $this->session = $gen->get_plugin_generator('local_attendancezoomimport')->create_session(
            ['cmid' => $this->cm->id, 'date' => '2026-11-26 14:30', 'groupid' => $group->id]
        );

        $run = $this->upload();
        importer::apply($this->target(), $run, $this->defaults($run));
        $this->assertSame(['P'], array_values($this->log()), 'only the group member, Aroha');

        $outsider = $gen->create_user();
        $gen->enrol_user($outsider->id, $this->course->id, 'teacher');
        $this->setUser($outsider);
        $this->assert_error('cannottakeforgroup', fn() => $this->target()->require_access());

        // Common session in separate-groups mode: a teacher without access to all groups sees only their groups.
        $common = $gen->get_plugin_generator('local_attendancezoomimport')->create_session(
            ['cmid' => $this->cm->id, 'date' => '2026-11-26 18:00']
        );
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $outsider->id]);
        $target = new session_target(
            get_coursemodule_from_id('attendance', $this->cm->id, 0, false, MUST_EXIST),
            (int)$common->id
        );
        $this->assertSame([(int)$this->users['Aroha']->id], array_map('intval', array_keys($target->learners())));
    }

    /**
     * Asserts that a call throws a moodle_exception with an error code.
     *
     * @param string $code
     * @param callable $call
     */
    protected function assert_error(string $code, callable $call): void {
        try {
            $call();
            $this->fail("Expected the error $code");
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
        }
    }

    /**
     * A learner cannot import; a session from another activity is refused.
     */
    public function test_permissions(): void {
        $this->setUser($this->users['Aroha']);
        try {
            $this->target()->require_access();
            $this->fail('A learner must not import');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($this->teacher);
        $other = $this->getDataGenerator()->create_module('attendance', ['course' => $this->course->id]);
        $othercm = get_coursemodule_from_instance('attendance', $other->id, 0, false, MUST_EXIST);
        $this->assert_error('error:nosession', fn() => new session_target($othercm, (int)$this->session->id));
    }

    /**
     * A report from another day needs explicit confirmation; another user's run cannot be opened.
     */
    public function test_date_and_ownership(): void {
        global $DB;
        $DB->set_field(
            'attendance_sessions',
            'sessdate',
            $this->session->sessdate + 7 * DAYSECS,
            ['id' => $this->session->id]
        );
        $run = $this->upload();
        $this->assertSame('mismatch', importer::date_check($this->target(), $run));
        try {
            importer::apply($this->target(), $run, $this->defaults($run));
            $this->fail('Date mismatch must be confirmed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:dateconfirm', $e->errorcode);
        }
        $this->assertCount(1, $this->log(), 'nothing written');
        $result = importer::apply($this->target(), $run, $this->defaults($run, ['dateconfirmed' => true]));
        $this->assertSame(3, $result['marked']);

        $this->setUser($this->users['Aroha']);
        $this->assert_error('error:notyourrun', fn() => importer::get_run((int)$run->id));
    }

    /**
     * Cancel discards the rows; the cleanup task expires old previews and deletes old history.
     */
    public function test_cancel_and_cleanup(): void {
        global $DB;
        $run = $this->upload();
        importer::cancel($run);
        $record = $DB->get_record(importer::RUN, ['id' => $run->id]);
        $this->assertSame(importer::STATUS_CANCELLED, $record->status);
        $this->assertNull($record->participants);
        $this->assertCount(1, $this->log());

        $stale = $this->upload();
        $DB->set_field(importer::RUN, 'timemodified', time() - 2 * DAYSECS, ['id' => $stale->id]);
        $old = $this->upload();
        importer::apply($this->target(), $old, $this->defaults($old));
        $DB->set_field(importer::RUN, 'timecreated', time() - 400 * DAYSECS, ['id' => $old->id]);

        (new \local_attendancezoomimport\task\cleanup())->execute();
        $this->assertSame(importer::STATUS_EXPIRED, $DB->get_field(importer::RUN, 'status', ['id' => $stale->id]));
        $this->assertNull($DB->get_field(importer::RUN, 'participants', ['id' => $stale->id]));
        $this->assertFalse($DB->record_exists(importer::RUN, ['id' => $old->id]));
        $this->assertSame(0, $DB->count_records(importer::CHANGE, ['runid' => $old->id]));
        $this->assertCount(4, $this->log(), 'attendance itself is never touched by the cleanup');
    }

    /**
     * The review and result templates render with every string resolved and CSV text escaped.
     */
    public function test_render_review(): void {
        global $PAGE;
        $PAGE->set_url('/local/attendancezoomimport/review.php');
        // A real renderer: after the per-test reset the global output can still be core's bootstrap_renderer.
        $output = $PAGE->get_renderer('core');
        $run = $this->upload();
        $target = $this->target();
        $page = new \local_attendancezoomimport\output\review_page($target, $run, importer::effective_status($target, $run));
        $html = $output->render_from_template('local_attendancezoomimport/review', $page->export_for_template($output));
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringContainsString('01. Synthetic Test Class', $html);
        $this->assertStringContainsString('Unknown Person', $html);
        $this->assertStringContainsString('name="markabsent"', $html);
        $this->assertStringContainsString('Learners who would get this status (5)', $html, 'Ana x2, Wiremu, Kiri, Nikau');
        $this->assertStringContainsString('possible match in the report', $html);

        $html = $output->render_from_template('local_attendancezoomimport/result', ['sessionlabel' => 'x',
            'counts' => [['label' => 'Learners marked', 'value' => 3]], 'takeurl' => '#', 'uploadurl' => '#']);
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * The review screen as shown after an apply that failed (a lock timeout, for example).
     *
     * @param \stdClass $run
     * @param array $decisions what the form posted
     * @return array [template data, \DOMXPath of the rendered page]
     */
    protected function review_again(\stdClass $run, array $decisions): array {
        global $PAGE;
        $PAGE->set_url('/local/attendancezoomimport/review.php');
        $output = $PAGE->get_renderer('core');
        $page = new \local_attendancezoomimport\output\review_page($this->target(), $run, $decisions['statusid'], $decisions);
        $data = $page->export_for_template($output);
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' .
            $output->render_from_template('local_attendancezoomimport/review', $data));
        libxml_clear_errors();
        libxml_use_internal_errors(false);
        return [$data, new \DOMXPath($document)];
    }

    /**
     * Whether a tick box of the review screen, which must be there, is ticked.
     *
     * @param \DOMXPath $page
     * @param string $id the end of its element id
     * @return bool
     */
    protected function is_ticked(\DOMXPath $page, string $id): bool {
        $boxes = $page->query("//input[@type='checkbox'][@id='local_attendancezoomimport-$id']");
        $this->assertSame(1, $boxes->length, $id);
        return $boxes->item(0)->hasAttribute('checked');
    }

    /**
     * The value selected in a list of the review screen.
     *
     * @param \DOMXPath $page
     * @param string $id the end of its element id
     * @return int 0 when none is marked as selected
     */
    protected function selected(\DOMXPath $page, string $id): int {
        $options = $page->query("//select[@id='local_attendancezoomimport-$id']/option[@selected]");
        return $options->length ? (int)$options->item(0)->getAttribute('value') : 0;
    }

    /**
     * An apply that fails shows the review screen again with the choices made on it.
     */
    public function test_failed_apply_keeps_choices(): void {
        $run = $this->upload();
        $ana = $this->row($run, 'Ana Smith');
        $unknown = $this->row($run, 'Unknown Person');
        $pene = $this->row($run, 'Pene, Nikau');
        $id = fn(string $name): int => (int)$this->users[$name]->id;
        [, $page] = $this->review_again($run, $this->defaults($run, [
            'approve' => [$id('Aroha'), $id('Mere')],
            'override' => [$id('Tui')],
            'resolve' => [$ana => [$id('Ana2')], $pene => [$id('Wiremu')]],
            'remember' => [$pene],
            'ignore' => [$unknown],
            'markabsent' => 1,
            'absentstatusid' => $this->statuses['L'],
        ]));

        $this->assertFalse($this->is_ticked($page, 'approve-' . $id('Hemi')), 'unticked by the user');
        $this->assertTrue($this->is_ticked($page, 'approve-' . $id('Aroha')));
        $this->assertTrue($this->is_ticked($page, 'approve-' . $id('Mere')));
        $this->assertTrue($this->is_ticked($page, 'override-' . $id('Tui')));
        $this->assertTrue($this->is_ticked($page, "pick-$ana-" . $id('Ana2')));
        $this->assertFalse($this->is_ticked($page, "pick-$ana-" . $id('Ana')));
        $this->assertSame($id('Wiremu'), $this->selected($page, "other-$pene"));
        $this->assertTrue($this->is_ticked($page, "remember-$pene"));
        $this->assertFalse($this->is_ticked($page, "remember-$ana"));
        $this->assertTrue($this->is_ticked($page, "ignore-$unknown"));
        $this->assertTrue($this->is_ticked($page, 'markabsent'));
        $this->assertSame($this->statuses['L'], $this->selected($page, 'absentstatus'));
    }

    /**
     * A choice about a learner whose record changed since is dropped and named; the other choices stay.
     */
    public function test_failed_apply_clears_choices_about_changed_records(): void {
        global $DB;
        $run = $this->upload();
        $id = fn(string $name): int => (int)$this->users[$name]->id;
        $decisions = $this->defaults($run, ['approve' => [$id('Aroha'), $id('Hemi')], 'override' => [$id('Tui')]]);
        // Someone else records Late for Aroha and changes Tui from Absent to Late.
        $this->getDataGenerator()->get_plugin_generator('local_attendancezoomimport')->create_record(['cmid' => $this->cm->id,
            'sessionid' => $this->session->id, 'userid' => $id('Aroha'), 'status' => 'L']);
        $DB->set_field('attendance_log', 'statusid', $this->statuses['L'], ['sessionid' => $this->session->id,
            'studentid' => $id('Tui')]);

        [$data, $page] = $this->review_again($run, $decisions);
        $this->assertFalse($this->is_ticked($page, 'approve-' . $id('Mere')), 'unticked by the user');
        $this->assertTrue($this->is_ticked($page, 'approve-' . $id('Hemi')));
        $this->assertFalse($this->is_ticked($page, 'override-' . $id('Tui')));
        $this->assertFalse($this->is_ticked($page, 'override-' . $id('Aroha')));
        $this->assertContains(
            get_string('choicescleared', 'local_attendancezoomimport', 'Aroha Ngata, Tui Rangi'),
            array_column($data['warnings'], 'text')
        );
        // The page now posts the statuses it shows.
        $this->assertStringContainsString($id('Tui') . '_' . $this->statuses['L'], $data['snapshot']);
    }

    /**
     * An ignored email address is shown in full only to someone who may see learners' email addresses.
     */
    public function test_ignored_email_masked(): void {
        global $DB;
        set_config('showuseridentity', 'email');
        $context = \context_module::instance($this->cm->id);
        $email = (object)['kind' => 'email', 'value' => 'listener@example.com'];
        $name = (object)['kind' => 'name', 'value' => 'Koro (listening)'];
        $emailasname = (object)['kind' => 'name', 'value' => 'phone@example.com'];
        $this->assertSame('listener@example.com', alias_manager::display_value($email, $context));

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:viewuseridentity', CAP_PROHIBIT, $roleid, $context->id);
        $this->assertSame('l***@example.com', alias_manager::display_value($email, $context));
        $this->assertSame('p***@example.com', alias_manager::display_value($emailasname, $context));
        $this->assertSame('Koro (listening)', alias_manager::display_value($name, $context));
    }

    /**
     * The remembered names page manages only names of this course, and only of learners the user may see.
     */
    public function test_alias_limits(): void {
        $courseid = (int)$this->course->id;
        $aliasid = alias_manager::remember($courseid, 'Koro', (int)$this->users['Tui']->id);
        $allowed = [(int)$this->users['Aroha']->id => 'Aroha Ngata'];
        $this->assertSame('Koro', alias_manager::get_manageable($aliasid, $courseid, null)->alias);
        $this->assert_error('error:notalearner', fn() => alias_manager::get_manageable($aliasid, $courseid, $allowed));

        $other = $this->getDataGenerator()->create_course(['summary' => '']);
        $ignoreid = alias_manager::ignore($courseid, 'Listener', '');
        alias_manager::unignore((int)$other->id, $ignoreid);
        $this->assertCount(1, alias_manager::ignore_map($courseid)['names'], 'another course cannot remove it');
        $this->expectException(\dml_missing_record_exception::class);
        alias_manager::get_manageable($aliasid, (int)$other->id, null);
    }

    /**
     * CSV text is escaped on the review screen.
     */
    public function test_hostile_names_escaped(): void {
        global $PAGE;
        $PAGE->set_url('/local/attendancezoomimport/review.php');
        // A real renderer: after the per-test reset the global output can still be core's bootstrap_renderer.
        $output = $PAGE->get_renderer('core');
        $content = "Name (original name),Email,Total duration (minutes)\n" .
            "\"<img src=x onerror=alert(1)>\",\"<b>x</b>@example.com\",5\n";
        $run = importer::get_run(importer::create_run($this->target(), 'zoom.csv', $content, 0, 0));
        $target = $this->target();
        $page = new \local_attendancezoomimport\output\review_page($target, $run, importer::effective_status($target, $run));
        $html = $output->render_from_template('local_attendancezoomimport/review', $page->export_for_template($output));
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    /**
     * A second submit of the same review (double click, second tab) is refused and writes nothing.
     */
    public function test_double_apply(): void {
        global $DB;
        $run = $this->upload();
        $decisions = $this->defaults($run);
        importer::apply($this->target(), $run, $decisions);
        $changes = $DB->count_records(importer::CHANGE);
        try {
            importer::apply($this->target(), $run, $decisions);
            $this->fail('A second apply must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:runnotpreview', $e->errorcode);
        }
        $this->assertSame($changes, $DB->count_records(importer::CHANGE));
    }

    /**
     * "Always ignore" on a row carrying an eligible learner's email ignores the name, never that email.
     */
    public function test_ignore_never_a_learner_email(): void {
        global $DB;
        $run = $this->upload();
        $result = importer::apply($this->target(), $run, $this->defaults($run, [
            'ignore' => [$this->row($run, 'Kiri Tane'), $this->row($run, 'Unknown Person')],
        ]));
        $this->assertSame(1, $result['ignorerefused'], 'a row naming a learner is never put on the ignore list');
        $this->assertSame(1, $result['ignoredadded']);
        $entries = $DB->get_records(alias_manager::IGNORE_TABLE, ['courseid' => $this->course->id]);
        $this->assertSame(['unknown person'], array_values(array_column($entries, 'valuenorm')));
    }

    /**
     * An ignore entry never hides an eligible learner, even one enrolled after the entry was made (B1).
     */
    public function test_ignore_never_hides_a_learner(): void {
        alias_manager::ignore((int)$this->course->id, 'Rua Kenana', '');
        $rua = $this->getDataGenerator()->create_user(['firstname' => 'Rua', 'lastname' => 'Kenana', 'email' => 'rua@example.com']);
        $this->getDataGenerator()->enrol_user(
            $rua->id,
            $this->course->id,
            'student',
            'manual',
            $this->session->sessdate - DAYSECS
        );
        $content = "Name (original name),Email,Total duration (minutes)\nRua Kenana,,60\n";
        $run = importer::get_run(importer::create_run($this->target(), 'zoom.csv', $content, 0, 0));
        $proposal = importer::proposal($this->target(), $run, $this->statuses['P']);
        $this->assertSame([], $proposal->ignored);
        $this->assertSame([0], $proposal->exceptions);
        $this->assertSame([(int)$rua->id], $proposal->rows[0]['match']['candidates']);
    }

    /**
     * "Mark the remaining learners" keeps the remark of a remark-only log row (S-D).
     */
    public function test_mark_remaining_keeps_remark(): void {
        global $DB;
        $nikau = (int)$this->users['Nikau']->id;
        $DB->insert_record('attendance_log', (object)['sessionid' => $this->session->id, 'studentid' => $nikau,
            'statusid' => 0, 'statusset' => '', 'timetaken' => time(), 'takenby' => $this->teacher->id,
            'remarks' => 'Joined by phone']);
        $run = $this->upload();
        $result = importer::apply($this->target(), $run, $this->defaults($run, ['markabsent' => 1,
            'absentstatusid' => $this->statuses['A']]));
        $this->assertGreaterThan(0, $result['markedabsent']);
        $row = $DB->get_record('attendance_log', ['sessionid' => $this->session->id, 'studentid' => $nikau], '*', MUST_EXIST);
        $this->assertSame($this->statuses['A'], (int)$row->statusid);
        $this->assertSame('Joined by phone', $row->remarks);
    }

    /**
     * Module deletion, reset with "delete attendance data" and user deletion clean up this plugin's rows.
     */
    public function test_observers(): void {
        global $DB;
        $run = $this->upload();
        importer::apply($this->target(), $run, $this->defaults($run));
        alias_manager::remember((int)$this->course->id, 'Koro', (int)$this->users['Tui']->id);

        delete_user($this->users['Tui']);
        $this->assertSame(0, $DB->count_records(alias_manager::TABLE));

        $this->assertSame(1, $DB->count_records(importer::RUN));
        \core\event\course_reset_ended::create(['context' => \context_course::instance($this->course->id),
            'courseid' => $this->course->id, 'other' => ['reset_options' => ['reset_attendance_log' => 0]]])->trigger();
        $this->assertSame(1, $DB->count_records(importer::RUN), 'kept when attendance data is not reset');
        \core\event\course_reset_ended::create(['context' => \context_course::instance($this->course->id),
            'courseid' => $this->course->id, 'other' => ['reset_options' => ['reset_attendance_log' => 1]]])->trigger();
        $this->assertSame(0, $DB->count_records(importer::RUN));
        $this->assertSame(0, $DB->count_records(importer::CHANGE));

        $run = $this->upload();
        \core_courseformat\formatactions::cm($this->course->id)->delete((int)$this->cm->id);
        $this->assertSame(0, $DB->count_records(importer::RUN, ['id' => $run->id]));
    }

    /**
     * Course deletion removes everything of the course.
     */
    public function test_course_deleted(): void {
        global $DB;
        $run = $this->upload();
        importer::apply($this->target(), $run, $this->defaults($run));
        alias_manager::remember((int)$this->course->id, 'Koro', (int)$this->users['Tui']->id);
        alias_manager::ignore((int)$this->course->id, 'Listener', '');
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(importer::RUN));
        $this->assertSame(0, $DB->count_records(importer::CHANGE));
        $this->assertSame(0, $DB->count_records(alias_manager::TABLE));
        $this->assertSame(0, $DB->count_records(alias_manager::IGNORE_TABLE));
    }
}
