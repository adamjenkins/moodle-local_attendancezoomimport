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

namespace local_attendancezoomimport;

use backup;
use backup_controller;
use backup_setting;
use local_attendancezoomimport\local\alias_manager;
use PHPUnit\Framework\Attributes\CoversClass;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the remembered names and the ignore list in course backups.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\backup_local_attendancezoomimport_plugin::class)]
#[CoversClass(\restore_local_attendancezoomimport_plugin::class)]
final class backup_restore_test extends \advanced_testcase {
    /** @var \stdClass */
    protected \stdClass $course;
    /** @var \stdClass */
    protected \stdClass $learner;
    /** @var \stdClass */
    protected \stdClass $teacher;

    /**
     * A course with one remembered name, an ignored email address and an ignored name.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['summary' => '']);
        $this->learner = $gen->create_and_enrol($this->course, 'student');
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
        alias_manager::remember((int)$this->course->id, 'Koro Tāne', (int)$this->learner->id);
        alias_manager::ignore((int)$this->course->id, '', 'Listener@example.com');
        alias_manager::ignore((int)$this->course->id, 'Hui Room', '');
        $this->setAdminUser();
    }

    /**
     * Backs the course up, leaving the unpacked backup in the temporary directory.
     *
     * @param bool $users include users
     * @param bool $anonymize
     * @return string backup id
     */
    protected function backup(bool $users, bool $anonymize = false): string {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value($users);
        if ($anonymize) {
            $bc->get_plan()->get_setting('anonymize')->set_status(backup_setting::NOT_LOCKED);
            $bc->get_plan()->get_setting('anonymize')->set_value(true);
        }
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restores a backup into a new course.
     *
     * @param string $backupid
     * @param bool $users restore users
     * @return int new course id
     */
    protected function restore(string $backupid, bool $users): int {
        global $USER;
        $courseid = restore_dbops::create_new_course('Copy', 'COPY', $this->course->category);
        $rc = new restore_controller(
            $backupid,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value($users);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $courseid;
    }

    /**
     * With users, both lists arrive in the new course and still belong to the same people.
     */
    public function test_lists_restored_with_users(): void {
        global $DB;
        $courseid = $this->restore($this->backup(true), true);

        $aliases = array_values($DB->get_records(alias_manager::TABLE, ['courseid' => $courseid]));
        $this->assertCount(1, $aliases);
        $this->assertSame('Koro Tāne', $aliases[0]->alias);
        $this->assertSame('koro tāne', $aliases[0]->aliasnorm);
        $this->assertEquals($this->learner->id, $aliases[0]->userid);
        $this->assertEquals($this->teacher->id, $aliases[0]->usercreated);
        $this->assertSame(
            ['names' => ['hui room' => true], 'emails' => ['listener@example.com' => true]],
            alias_manager::ignore_map($courseid)
        );
        // The source course keeps its own.
        $this->assertCount(1, alias_manager::map((int)$this->course->id));
    }

    /**
     * Without users, or with anonymised users, no name or address is written to the backup.
     */
    public function test_lists_left_out_without_users(): void {
        foreach ([[false, false], [true, true]] as [$users, $anonymize]) {
            $file = make_backup_temp_directory($this->backup($users, $anonymize)) . '/course/course.xml';
            $xml = file_get_contents($file);
            $this->assertStringContainsString('<shortname>', $xml);
            $this->assertStringNotContainsString('Koro', $xml);
            $this->assertStringNotContainsString('Listener@example.com', $xml);
        }
    }

    /**
     * A backup with users restored without them brings no list.
     */
    public function test_lists_not_restored_without_users(): void {
        $courseid = $this->restore($this->backup(true), false);
        $this->assertSame([], alias_manager::map($courseid));
        $this->assertSame(['names' => [], 'emails' => []], alias_manager::ignore_map($courseid));
    }
}
