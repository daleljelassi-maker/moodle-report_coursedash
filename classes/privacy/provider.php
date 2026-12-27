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

/**
 * Privacy provider: rewards are personal data of the student who received them.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Provider.
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider,
        \core_privacy\local\request\user_preference_provider {

    /**
     * Stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('report_coursedash_msg', [
            'userid'      => 'privacy:metadata:msg:userid',
            'senderid'    => 'privacy:metadata:msg:senderid',
            'subject'     => 'privacy:metadata:msg:subject',
            'message'     => 'privacy:metadata:msg:message',
            'timecreated' => 'privacy:metadata:msg:timecreated',
        ], 'privacy:metadata:msg');
        $collection->add_database_table('report_coursedash_reward', [
            'userid'      => 'privacy:metadata:reward:userid',
            'issuerid'    => 'privacy:metadata:reward:issuerid',
            'title'       => 'privacy:metadata:reward:title',
            'message'     => 'privacy:metadata:reward:message',
            'rulekey'     => 'privacy:metadata:reward:rulekey',
            'timecreated' => 'privacy:metadata:reward:timecreated',
        ], 'privacy:metadata:reward');
        $collection->add_user_preference(\report_coursedash\local\student_ranking::PREF, 'privacy:metadata:preference:hiddenin');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Exports the user preference (courses where the user hides their name in the ranking).
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        $name = \report_coursedash\local\student_ranking::PREF;
        $value = get_user_preferences($name, null, $userid);
        if ($value !== null) {
            writer::export_user_preference('report_coursedash', $name, $value,
                get_string('privacy:metadata:preference:hiddenin', 'report_coursedash'));
        }
    }

    /**
     * Course contexts where the user received or gave a reward.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {report_coursedash_reward} r ON r.courseid = ctx.instanceid AND ctx.contextlevel = :lvl
                 WHERE r.userid = :u1 OR r.issuerid = :u2";
        $list = new contextlist();
        $list->add_from_sql($sql, ['lvl' => CONTEXT_COURSE, 'u1' => $userid, 'u2' => $userid]);
        $list->add_from_sql("SELECT ctx.id
                               FROM {context} ctx
                               JOIN {report_coursedash_msg} m ON m.courseid = ctx.instanceid AND ctx.contextlevel = :lvl
                              WHERE m.userid = :u1 OR m.senderid = :u2",
            ['lvl' => CONTEXT_COURSE, 'u1' => $userid, 'u2' => $userid]);
        return $list;
    }

    /**
     * Users having data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql('userid', "SELECT userid FROM {report_coursedash_reward} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('issuerid', "SELECT issuerid FROM {report_coursedash_reward} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('userid', "SELECT userid FROM {report_coursedash_msg} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('senderid', "SELECT senderid FROM {report_coursedash_msg} WHERE courseid = :courseid", $params);
    }

    /**
     * Export.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $records = $DB->get_records_select('report_coursedash_reward',
                'courseid = :courseid AND (userid = :u1 OR issuerid = :u2)',
                ['courseid' => $context->instanceid, 'u1' => $userid, 'u2' => $userid], 'timecreated');
            $subcontext = [get_string('pluginname', 'report_coursedash'), get_string('myrewards', 'report_coursedash')];
            $data = [];
            foreach ($records as $r) {
                $data[] = (object) [
                    'title'       => $r->title,
                    'message'     => $r->message,
                    'automatic'   => transform::yesno(($r->rulekey ?? '') !== ''),
                    'received'    => transform::yesno((int) $r->userid === (int) $userid),
                    'timecreated' => transform::datetime($r->timecreated),
                ];
                if ((int) $r->userid === (int) $userid) {
                    writer::with_context($context)->export_area_files($subcontext, 'report_coursedash', 'reward', $r->id);
                }
            }
            if ($data) {
                writer::with_context($context)->export_data($subcontext, (object) ['rewards' => $data]);
            }
            $messages = $DB->get_records_select('report_coursedash_msg',
                'courseid = :courseid AND (userid = :u1 OR senderid = :u2)',
                ['courseid' => $context->instanceid, 'u1' => $userid, 'u2' => $userid], 'timecreated');
            if ($messages) {
                $list = [];
                foreach ($messages as $m) {
                    $list[] = (object) [
                        'subject'     => $m->subject,
                        'message'     => $m->message,
                        'received'    => transform::yesno((int) $m->userid === (int) $userid),
                        'timecreated' => transform::datetime($m->timecreated),
                    ];
                }
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'report_coursedash'), get_string('col_messages', 'report_coursedash')],
                    (object) ['messages' => $list]);
            }
        }
    }

    /**
     * Deletes everything in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if (!$context instanceof \context_course) {
            return;
        }
        get_file_storage()->delete_area_files($context->id, 'report_coursedash', 'reward');
        $DB->delete_records('report_coursedash_reward', ['courseid' => $context->instanceid]);
        $DB->delete_records('report_coursedash_msg', ['courseid' => $context->instanceid]);
    }

    /**
     * Deletes the data of one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::delete_users_in_course($context, [$userid]);
            }
        }
    }

    /**
     * Deletes the data of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            self::delete_users_in_course($context, $userlist->get_userids());
        }
    }

    /**
     * Rewards received are deleted; for rewards given, the teacher is no longer linked.
     *
     * @param \context_course $context
     * @param int[] $userids
     */
    protected static function delete_users_in_course(\context_course $context, array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $ids = $DB->get_fieldset_select('report_coursedash_reward', 'id', "courseid = :courseid AND userid $usql", $params);
        foreach ($ids as $id) {
            get_file_storage()->delete_area_files($context->id, 'report_coursedash', 'reward', $id);
        }
        $DB->delete_records_select('report_coursedash_reward', "courseid = :courseid AND userid $usql", $params);
        $DB->set_field_select('report_coursedash_reward', 'issuerid', 0, "courseid = :courseid AND issuerid $usql", $params);
        $DB->delete_records_select('report_coursedash_msg', "courseid = :courseid AND userid $usql", $params);
        $DB->set_field_select('report_coursedash_msg', 'senderid', 0, "courseid = :courseid AND senderid $usql", $params);
    }
}
