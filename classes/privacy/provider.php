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

use context;
use context_course;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_attendancezoomimport\local\alias_manager;
use local_attendancezoomimport\local\importer;

/**
 * Privacy provider.
 *
 * Import history lives in the Attendance module context; aliases in the course context.
 * Deleting an importer's data anonymises their runs (the history of the learners they marked stays);
 * deleting a learner's data removes their change rows and the aliases pointing at them.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(importer::RUN, [
            'userid' => 'privacy:metadata:run:userid',
            'sessionid' => 'privacy:metadata:run:sessionid',
            'meetingtopic' => 'privacy:metadata:run:meetingtopic',
            'filename' => 'privacy:metadata:run:filename',
            'participants' => 'privacy:metadata:run:participants',
            'timecreated' => 'privacy:metadata:run:timecreated',
        ], 'privacy:metadata:run');
        $collection->add_database_table(importer::CHANGE, [
            'studentid' => 'privacy:metadata:change:studentid',
            'oldstatusid' => 'privacy:metadata:change:oldstatusid',
            'newstatusid' => 'privacy:metadata:change:newstatusid',
            'matchmethod' => 'privacy:metadata:change:matchmethod',
            'override' => 'privacy:metadata:change:override',
            'timecreated' => 'privacy:metadata:change:timecreated',
        ], 'privacy:metadata:change');
        $collection->add_database_table(alias_manager::TABLE, [
            'alias' => 'privacy:metadata:alias:alias',
            'userid' => 'privacy:metadata:alias:userid',
            'usercreated' => 'privacy:metadata:alias:usercreated',
            'timecreated' => 'privacy:metadata:alias:timecreated',
        ], 'privacy:metadata:alias');
        $collection->add_database_table(alias_manager::IGNORE_TABLE, [
            'value' => 'privacy:metadata:ignore:value',
            'usercreated' => 'privacy:metadata:ignore:usercreated',
            'timecreated' => 'privacy:metadata:ignore:timecreated',
        ], 'privacy:metadata:ignore');
        $collection->add_user_preference(
            'local_attendancezoomimport_minduration',
            'privacy:metadata:preference:minduration'
        );
        return $collection;
    }

    /**
     * Contexts holding data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $params = ['ctxmodule' => CONTEXT_MODULE, 'userid' => $userid, 'studentid' => $userid];
        $contextlist->add_from_sql("SELECT ctx.id
                                      FROM {context} ctx
                                      JOIN {" . importer::RUN . "} r ON r.cmid = ctx.instanceid AND ctx.contextlevel = :ctxmodule
                                 LEFT JOIN {" . importer::CHANGE . "} c ON c.runid = r.id AND c.studentid = :studentid
                                     WHERE r.userid = :userid OR c.id IS NOT NULL", $params);
        $contextlist->add_from_sql(
            "SELECT ctx.id
                                      FROM {context} ctx
                                      JOIN {" . alias_manager::TABLE . "} a ON a.courseid = ctx.instanceid
                                           AND ctx.contextlevel = :ctxcourse
                                     WHERE a.userid = :userid OR a.usercreated = :creator",
            ['ctxcourse' => CONTEXT_COURSE, 'userid' => $userid, 'creator' => $userid]
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
                                      FROM {context} ctx
                                      JOIN {" . alias_manager::IGNORE_TABLE . "} i ON i.courseid = ctx.instanceid
                                           AND ctx.contextlevel = :ctxcourse
                                     WHERE i.usercreated = :creator",
            ['ctxcourse' => CONTEXT_COURSE, 'creator' => $userid]
        );
        // An ignore entry holding the user's own email (a kaiako listening in) is about them.
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {" . alias_manager::IGNORE_TABLE . "} i ON i.courseid = ctx.instanceid AND ctx.contextlevel = :ctxcourse
               JOIN {user} u ON u.id = :userid AND i.kind = :kind AND i.valuenorm = LOWER(u.email)",
            ['ctxcourse' => CONTEXT_COURSE, 'userid' => $userid, 'kind' => 'email']
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof context_module) {
            $params = ['cmid' => $context->instanceid];
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {' . importer::RUN . '} WHERE cmid = :cmid AND userid > 0',
                $params
            );
            $userlist->add_from_sql('studentid', 'SELECT c.studentid FROM {' . importer::CHANGE . '} c
                JOIN {' . importer::RUN . '} r ON r.id = c.runid WHERE r.cmid = :cmid', $params);
        } else if ($context instanceof context_course) {
            $params = ['courseid' => $context->instanceid];
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {' . alias_manager::TABLE . '} WHERE courseid = :courseid',
                $params
            );
            $userlist->add_from_sql('usercreated', 'SELECT usercreated FROM {' . alias_manager::TABLE . '}
                WHERE courseid = :courseid', $params);
            $userlist->add_from_sql('usercreated', 'SELECT usercreated FROM {' . alias_manager::IGNORE_TABLE . '}
                WHERE courseid = :courseid', $params);
            $userlist->add_from_sql('id', 'SELECT u.id FROM {' . alias_manager::IGNORE_TABLE . '} i
                JOIN {user} u ON i.kind = :kind AND i.valuenorm = LOWER(u.email) AND u.deleted = 0
                WHERE i.courseid = :courseid', $params + ['kind' => 'email']);
        }
    }

    /**
     * Exports a user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $subcontext = [get_string('pluginname', 'local_attendancezoomimport')];
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_module) {
                $runs = $DB->get_records(importer::RUN, ['cmid' => $context->instanceid, 'userid' => $userid], 'id');
                $export = [];
                foreach ($runs as $run) {
                    $export[] = [
                        'sessionid' => $run->sessionid,
                        'status' => $run->status,
                        'meetingid' => $run->meetingid,
                        'meetingtopic' => $run->meetingtopic,
                        'filename' => $run->filename,
                        'rowcount' => $run->rowcount,
                        'counts' => $run->counts,
                        'timecreated' => transform::datetime($run->timecreated),
                    ];
                }
                $changes = $DB->get_records_sql(
                    'SELECT c.* FROM {' . importer::CHANGE . '} c
                                                   JOIN {' . importer::RUN . '} r ON r.id = c.runid
                                                  WHERE r.cmid = :cmid AND c.studentid = :studentid ORDER BY c.id',
                    ['cmid' => $context->instanceid, 'studentid' => $userid]
                );
                $changeexport = [];
                foreach ($changes as $change) {
                    $changeexport[] = [
                        'sessionid' => $change->sessionid,
                        'oldstatusid' => $change->oldstatusid,
                        'newstatusid' => $change->newstatusid,
                        'matchmethod' => $change->matchmethod,
                        'override' => transform::yesno($change->override),
                        'timecreated' => transform::datetime($change->timecreated),
                    ];
                }
                if ($export || $changeexport) {
                    writer::with_context($context)->export_data($subcontext, (object)[
                        'imports' => $export,
                        'attendancechanges' => $changeexport,
                    ]);
                }
            } else if ($context instanceof context_course) {
                $aliases = $DB->get_records_select(
                    alias_manager::TABLE,
                    'courseid = :courseid AND (userid = :userid OR usercreated = :creator)',
                    ['courseid' => $context->instanceid, 'userid' => $userid, 'creator' => $userid],
                    'id'
                );
                $export = [];
                foreach ($aliases as $alias) {
                    $export[] = [
                        'alias' => $alias->alias,
                        'aboutyou' => transform::yesno((int)$alias->userid === $userid),
                        'createdbyyou' => transform::yesno((int)$alias->usercreated === $userid),
                        'timecreated' => transform::datetime($alias->timecreated),
                    ];
                }
                $ignored = [];
                foreach (self::ignore_records((int)$context->instanceid, [$userid], true) as $record) {
                    $ignored[] = ['value' => $record->value, 'kind' => $record->kind,
                        'aboutyou' => transform::yesno($record->aboutuser),
                        'createdbyyou' => transform::yesno((int)$record->usercreated === $userid),
                        'timecreated' => transform::datetime($record->timecreated)];
                }
                if ($export || $ignored) {
                    writer::with_context($context)->export_data($subcontext, (object)['aliases' => $export,
                        'ignored' => $ignored]);
                }
            }
        }
    }

    /**
     * Exports user preferences.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid): void {
        $value = get_user_preferences('local_attendancezoomimport_minduration', null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                'local_attendancezoomimport',
                'local_attendancezoomimport_minduration',
                $value,
                get_string('privacy:metadata:preference:minduration', 'local_attendancezoomimport')
            );
        }
    }

    /**
     * Deletes all data in a context.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_module) {
            \local_attendancezoomimport\observer::delete_runs('cmid = ?', [$context->instanceid]);
        } else if ($context instanceof context_course) {
            $DB->delete_records(alias_manager::TABLE, ['courseid' => $context->instanceid]);
            $DB->delete_records(alias_manager::IGNORE_TABLE, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Deletes a user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users_in_context($context, [$userid]);
        }
    }

    /**
     * Deletes the data of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_users_in_context($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes or anonymises the data of users in a context.
     *
     * @param context $context
     * @param int[] $userids
     */
    protected static function delete_users_in_context(context $context, array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        if ($context instanceof context_module) {
            $params = $inparams + ['cmid' => $context->instanceid];
            $DB->delete_records_select(importer::CHANGE, "studentid $insql AND runid IN (
                SELECT id FROM {" . importer::RUN . "} WHERE cmid = :cmid)", $params);
            $DB->execute("UPDATE {" . importer::RUN . "} SET userid = 0, participants = NULL, filename = NULL
                           WHERE cmid = :cmid AND userid $insql", $params);
        } else if ($context instanceof context_course) {
            $params = $inparams + ['courseid' => $context->instanceid];
            $DB->delete_records_select(alias_manager::TABLE, "courseid = :courseid AND userid $insql", $params);
            $DB->execute("UPDATE {" . alias_manager::TABLE . "} SET usercreated = 0
                           WHERE courseid = :courseid AND usercreated $insql", $params);
            $DB->execute("UPDATE {" . alias_manager::IGNORE_TABLE . "} SET usercreated = 0
                           WHERE courseid = :courseid AND usercreated $insql", $params);
            $about = array_keys(array_filter(
                self::ignore_records((int)$context->instanceid, $userids, false),
                fn($r) => $r->aboutuser
            ));
            if ($about) {
                $DB->delete_records_list(alias_manager::IGNORE_TABLE, 'id', $about);
            }
        }
    }

    /**
     * Ignore entries of a course created by, or holding the email of, some users.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param bool $includecreated also return entries the users created
     * @return array<int, \stdClass> by id, each with "aboutuser" (holds one of the users' emails)
     */
    protected static function ignore_records(int $courseid, array $userids, bool $includecreated): array {
        global $DB;
        $emails = [];
        foreach ($DB->get_records_list('user', 'id', $userids, '', 'id, email') as $user) {
            $email = \core_text::strtolower(trim((string)$user->email));
            if ($email !== '') {
                $emails[$email] = true;
            }
        }
        $out = [];
        foreach ($DB->get_records(alias_manager::IGNORE_TABLE, ['courseid' => $courseid], 'id') as $record) {
            $record->aboutuser = $record->kind === 'email' && isset($emails[$record->valuenorm]);
            if ($record->aboutuser || ($includecreated && in_array((int)$record->usercreated, $userids))) {
                $out[(int)$record->id] = $record;
            }
        }
        return $out;
    }
}
