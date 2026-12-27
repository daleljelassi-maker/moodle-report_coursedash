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
 * History of the messages sent from the dashboard, with their read state.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Message log.
 */
class message_log {

    /** Table. */
    const TABLE = 'report_coursedash_msg';

    /**
     * Records one message (sent or not).
     *
     * @param int $courseid
     * @param int $userid student
     * @param int $senderid teacher
     * @param string $subject
     * @param string $message text received by the student
     * @param int $messageid Moodle message id, 0 if it could not be sent
     */
    public static function add(int $courseid, int $userid, int $senderid, string $subject, string $message, int $messageid): void {
        global $DB;
        $DB->insert_record(self::TABLE, (object) [
            'courseid'    => $courseid,
            'userid'      => $userid,
            'senderid'    => $senderid,
            'subject'     => \core_text::substr($subject, 0, 255),
            'message'     => $message,
            'messageid'   => $messageid,
            'timecreated' => time(),
        ]);
    }

    /**
     * Messages of some students in a course, most recent first, with their state.
     *
     * @param int $courseid
     * @param int[] $userids
     * @return array userid => list of stdClass (subject, message, timecreated, senderid, state: read, unread or failed)
     */
    public static function get_for_users(int $courseid, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'cdu');
        $params['courseid'] = $courseid;
        $records = $DB->get_records_select(self::TABLE, "courseid = :courseid AND userid $usql", $params, 'timecreated DESC, id DESC');
        if (!$records) {
            return [];
        }

        // Read state, as stored by Moodle messaging when the student opens the conversation.
        $read = [];
        $ids = array_filter(array_map(fn($r) => (int) $r->messageid, $records));
        if ($ids) {
            $action = defined('\core_message\api::MESSAGE_ACTION_READ') ? \core_message\api::MESSAGE_ACTION_READ : 1;
            [$msql, $mparams] = $DB->get_in_or_equal(array_values($ids), SQL_PARAMS_NAMED, 'cdm');
            $mparams['action'] = $action;
            $rs = $DB->get_recordset_select('message_user_actions', "action = :action AND messageid $msql", $mparams,
                '', 'id, userid, messageid');
            foreach ($rs as $a) {
                $read[$a->messageid . '-' . $a->userid] = true;
            }
            $rs->close();
        }

        $result = [];
        foreach ($records as $r) {
            if (!$r->messageid) {
                $r->state = 'failed';
            } else {
                $r->state = isset($read[$r->messageid . '-' . $r->userid]) ? 'read' : 'unread';
            }
            $result[$r->userid][] = $r;
        }
        return $result;
    }
}
