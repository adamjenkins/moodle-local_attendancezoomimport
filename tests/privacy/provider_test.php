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

namespace local_attendancezoomimport\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_attendancezoomimport\local\alias_manager;
use local_attendancezoomimport\local\importer;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Privacy provider tests.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    protected \stdClass $course;
    /** @var \context_module */
    protected \context_module $modcontext;
    /** @var \context_course */
    protected \context_course $coursecontext;
    /** @var \stdClass */
    protected \stdClass $teacher;
    /** @var \stdClass */
    protected \stdClass $student;
    /** @var int */
    protected int $runid;

    /**
     * One applied run with one change row, one alias and one ignore entry.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['summary' => '']);
        $attendance = $gen->create_module('attendance', ['course' => $this->course->id]);
        $cm = get_coursemodule_from_instance('attendance', $attendance->id, 0, false, MUST_EXIST);
        $this->modcontext = \context_module::instance($cm->id);
        $this->coursecontext = \context_course::instance($this->course->id);
        $this->teacher = $gen->create_user();
        $this->student = $gen->create_user();
        $session = $gen->get_plugin_generator('local_attendancezoomimport')->create_session(['cmid' => $cm->id]);
        $now = time();
        $this->runid = $DB->insert_record(importer::RUN, (object)['courseid' => $this->course->id, 'cmid' => $cm->id,
            'attendanceid' => $attendance->id, 'sessionid' => $session->id, 'userid' => $this->teacher->id,
            'status' => importer::STATUS_APPLIED, 'meetingid' => '1', 'meetingtopic' => 'Class', 'filehash' => 'x',
            'filename' => 'zoom.csv', 'rowcount' => 1, 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record(importer::CHANGE, (object)['runid' => $this->runid, 'sessionid' => $session->id,
            'studentid' => $this->student->id, 'newstatusid' => 1, 'matchmethod' => 'email', 'override' => 0,
            'source' => 'local_attendancezoomimport', 'timecreated' => $now]);
        $this->setUser($this->teacher);
        alias_manager::remember((int)$this->course->id, 'Koro', (int)$this->student->id);
        alias_manager::ignore((int)$this->course->id, 'Listener', 'listener@example.com');
        $this->setUser();
    }

    /**
     * Contexts and users are found for both roles.
     */
    public function test_contexts_and_users(): void {
        $ids = provider::get_contexts_for_userid((int)$this->student->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$this->modcontext->id, $this->coursecontext->id], array_map('intval', $ids));
        $ids = provider::get_contexts_for_userid((int)$this->teacher->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$this->modcontext->id, $this->coursecontext->id], array_map('intval', $ids));

        $userlist = new userlist($this->modcontext, 'local_attendancezoomimport');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->teacher->id, $this->student->id], $userlist->get_userids());
        $userlist = new userlist($this->coursecontext, 'local_attendancezoomimport');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->teacher->id, $this->student->id], $userlist->get_userids());
    }

    /**
     * Export writes the user's data.
     */
    public function test_export(): void {
        $this->export_context_data_for_user((int)$this->student->id, $this->modcontext, 'local_attendancezoomimport');
        $data = writer::with_context($this->modcontext)->get_data([get_string('pluginname', 'local_attendancezoomimport')]);
        $this->assertCount(1, $data->attendancechanges);
        $this->export_context_data_for_user((int)$this->teacher->id, $this->coursecontext, 'local_attendancezoomimport');
        $data = writer::with_context($this->coursecontext)->get_data(
            [get_string('pluginname', 'local_attendancezoomimport')]
        );
        $this->assertCount(1, $data->aliases);
        $this->assertCount(1, $data->ignored);
    }

    /**
     * Deleting a learner removes their rows; deleting an importer anonymises theirs.
     */
    public function test_delete_for_user(): void {
        global $DB;
        $contexts = [$this->modcontext->id, $this->coursecontext->id];
        provider::delete_data_for_user(new approved_contextlist($this->student, 'local_attendancezoomimport', $contexts));
        $this->assertSame(0, $DB->count_records(importer::CHANGE));
        $this->assertSame(0, $DB->count_records(alias_manager::TABLE));

        provider::delete_data_for_users(new approved_userlist(
            $this->coursecontext,
            'local_attendancezoomimport',
            [$this->teacher->id]
        ));
        $this->assertSame('0', $DB->get_field(alias_manager::IGNORE_TABLE, 'usercreated', []));
        provider::delete_data_for_user(new approved_contextlist($this->teacher, 'local_attendancezoomimport', $contexts));
        $this->assertSame('0', $DB->get_field(importer::RUN, 'userid', ['id' => $this->runid]));
        $this->assertSame([], provider::get_contexts_for_userid((int)$this->teacher->id)->get_contextids());
    }

    /**
     * An ignore entry holding a user's own email is that user's data: found, exported and deleted.
     */
    public function test_ignore_entry_about_user(): void {
        global $DB;
        $listener = $this->getDataGenerator()->create_user(['email' => 'Listener@example.com']);
        $ids = provider::get_contexts_for_userid((int)$listener->id)->get_contextids();
        $this->assertSame([(int)$this->coursecontext->id], array_map('intval', $ids));
        $userlist = new userlist($this->coursecontext, 'local_attendancezoomimport');
        provider::get_users_in_context($userlist);
        $this->assertContains((int)$listener->id, array_map('intval', $userlist->get_userids()));

        $this->export_context_data_for_user((int)$listener->id, $this->coursecontext, 'local_attendancezoomimport');
        $data = writer::with_context($this->coursecontext)->get_data(
            [get_string('pluginname', 'local_attendancezoomimport')]
        );
        $this->assertCount(1, $data->ignored);

        provider::delete_data_for_user(new approved_contextlist(
            $listener,
            'local_attendancezoomimport',
            [$this->coursecontext->id]
        ));
        $this->assertSame(0, $DB->count_records(alias_manager::IGNORE_TABLE));
    }

    /**
     * Deleting a context removes everything in it.
     */
    public function test_delete_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->modcontext);
        $this->assertSame(0, $DB->count_records(importer::RUN));
        $this->assertSame(0, $DB->count_records(importer::CHANGE));
        provider::delete_data_for_all_users_in_context($this->coursecontext);
        $this->assertSame(0, $DB->count_records(alias_manager::TABLE));
        $this->assertSame(0, $DB->count_records(alias_manager::IGNORE_TABLE));
    }
}
