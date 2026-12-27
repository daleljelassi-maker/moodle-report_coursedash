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
 * Rewards: a title, an image and a message sent by the teacher to a student.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Rewards.
 */
class rewards {

    /** Table. */
    const TABLE = 'report_coursedash_reward';
    /** Maximum image size. */
    const MAXBYTES = 2097152;
    /** Accepted images (SVG excluded on purpose: it can carry scripts). */
    const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /**
     * Default trophy image.
     *
     * @return string
     */
    public static function default_image(): string {
        global $OUTPUT;
        return $OUTPUT->image_url('trophy', 'report_coursedash')->out(false);
    }

    /**
     * Image of a reward.
     *
     * @param \stdClass $reward
     * @return string
     */
    public static function image_url(\stdClass $reward): string {
        $context = \context_course::instance($reward->courseid);
        $files = get_file_storage()->get_area_files($context->id, 'report_coursedash', 'reward', $reward->id, 'id', false);
        if ($files) {
            $file = reset($files);
            return \moodle_url::make_pluginfile_url($context->id, 'report_coursedash', 'reward', $reward->id,
                $file->get_filepath(), $file->get_filename(), false)->out(false);
        }
        $rule = (string) ($reward->rulekey ?? '');
        if ($rule !== '') {
            global $OUTPUT;
            return $OUTPUT->image_url(self::rule_image($rule), 'report_coursedash')->out(false);
        }
        return self::default_image();
    }

    /**
     * Image (pix name) of an automatic reward.
     *
     * @param string $rulekey e.g. "podium:week:2026-W44:1", "milestone:50", "coursecompleted"
     * @return string
     */
    public static function rule_image(string $rulekey): string {
        $parts = explode(':', $rulekey);
        if ($parts[0] === 'podium') {
            return ['1' => 'medal-gold', '2' => 'medal-silver', '3' => 'medal-bronze'][end($parts)] ?? 'star';
        }
        if ($parts[0] === 'milestone') {
            return 'milestone';
        }
        if ($parts[0] === 'coursecompleted') {
            return 'graduation';
        }
        return 'trophy';
    }

    /**
     * Is this reward given automatically (by a rule) rather than by a teacher?
     *
     * @param \stdClass $reward
     * @return bool
     */
    public static function is_auto(\stdClass $reward): bool {
        return (string) ($reward->rulekey ?? '') !== '';
    }

    /**
     * Rewards of some students in a course.
     *
     * @param int $courseid
     * @param int[] $userids
     * @return array userid => list of ['id', 'title', 'image']
     */
    public static function get_for_users(int $courseid, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'cdu');
        $params['courseid'] = $courseid;
        $result = [];
        foreach ($DB->get_records_select(self::TABLE, "courseid = :courseid AND userid $usql", $params, 'timecreated DESC') as $r) {
            $result[$r->userid][] = ['id' => $r->id, 'title' => $r->title, 'image' => self::image_url($r),
                'date' => (int) $r->timecreated, 'auto' => self::is_auto($r)];
        }
        return $result;
    }

    /**
     * Gives a reward to a student and notifies them.
     *
     * @param \stdClass $course
     * @param int $userid
     * @param string $title
     * @param string $message
     * @param array|null $upload entry of $_FILES, or null
     * @return array [bool success, string message]
     */
    public static function create(\stdClass $course, int $userid, string $title, string $message, ?array $upload): array {
        global $DB, $USER;
        $context = \context_course::instance($course->id);

        $title = \core_text::substr(trim($title), 0, 255);
        if ($title === '') {
            return [false, get_string('reward_notitle', 'report_coursedash')];
        }
        if (!is_enrolled($context, $userid, '', true)) {
            return [false, get_string('reward_notenrolled', 'report_coursedash')];
        }
        if (!security::can_see_student($course, $userid)) {
            return [false, get_string('reward_notenrolled', 'report_coursedash')];
        }

        // Check the image before saving anything.
        $hasfile = $upload && isset($upload['error']) && (int) $upload['error'] !== UPLOAD_ERR_NO_FILE;
        $extension = null;
        if ($hasfile) {
            if ((int) $upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                return [false, get_string('reward_uploaderror', 'report_coursedash')];
            }
            if ($upload['size'] > self::MAXBYTES) {
                return [false, get_string('reward_toobig', 'report_coursedash')];
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
            if (!isset(self::TYPES[$mime])) {
                return [false, get_string('reward_badtype', 'report_coursedash')];
            }
            $extension = self::TYPES[$mime];
        }

        $record = (object) [
            'courseid'    => $course->id,
            'userid'      => $userid,
            'issuerid'    => $USER->id,
            'title'       => $title,
            'message'     => trim($message),
            'rulekey'     => '',
            'timecreated' => time(),
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);

        if ($hasfile) {
            $file = get_file_storage()->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'report_coursedash',
                'filearea'  => 'reward',
                'itemid'    => $record->id,
                'filepath'  => '/',
                'filename'  => 'reward.' . $extension,
            ], $upload['tmp_name']);
            if (!$file->is_valid_image()) {
                self::delete($record->id, $course->id);
                return [false, get_string('reward_badtype', 'report_coursedash')];
            }
        }

        self::notify($course, $record, $USER);

        \report_coursedash\event\reward_given::create([
            'context' => $context,
            'objectid' => $record->id,
            'relateduserid' => $userid,
        ])->trigger();

        $student = \core_user::get_user($userid);
        return [true, get_string('reward_done', 'report_coursedash',
            (object) ['title' => $title, 'student' => fullname($student)])];
    }

    /**
     * Gives an automatic reward (from a rule), unless the student already has it, and notifies them.
     *
     * @param \stdClass $course
     * @param int $userid
     * @param string $rulekey unique for the student in the course (e.g. "milestone:50")
     * @param string $title
     * @param string $message
     * @param bool $notify false to record it silently
     * @return bool true when the reward has been created
     */
    public static function award_auto(\stdClass $course, int $userid, string $rulekey, string $title,
            string $message = '', bool $notify = true): bool {
        global $DB;
        if (self::has_rule($course->id, $userid, $rulekey)) {
            return false;
        }
        $record = (object) [
            'courseid'    => $course->id,
            'userid'      => $userid,
            'issuerid'    => 0,
            'title'       => \core_text::substr(trim($title), 0, 255),
            'message'     => trim($message),
            'rulekey'     => \core_text::substr($rulekey, 0, 100),
            'timecreated' => time(),
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);
        if ($notify) {
            self::notify($course, $record, null);
        }
        return true;
    }

    /**
     * Has the student already received the reward of this rule?
     * A key ending with ":" is a prefix (e.g. "podium:week:2026-W44:" = any rank of that week).
     *
     * @param int $courseid
     * @param int $userid
     * @param string $rulekey
     * @return bool
     */
    public static function has_rule(int $courseid, int $userid, string $rulekey): bool {
        global $DB;
        if (substr($rulekey, -1) === ':') {
            return $DB->record_exists_select(self::TABLE,
                'courseid = :courseid AND userid = :userid AND ' . $DB->sql_like('rulekey', ':rule'),
                ['courseid' => $courseid, 'userid' => $userid, 'rule' => $DB->sql_like_escape($rulekey) . '%']);
        }
        return $DB->record_exists(self::TABLE, ['courseid' => $courseid, 'userid' => $userid, 'rulekey' => $rulekey]);
    }

    /**
     * Sends the notification (popup and e-mail, according to the student's preferences).
     *
     * @param \stdClass $course
     * @param \stdClass $record
     * @param \stdClass|null $issuer the teacher, or null for an automatic reward
     */
    protected static function notify(\stdClass $course, \stdClass $record, ?\stdClass $issuer): void {
        $url = new \moodle_url('/report/coursedash/student.php', ['id' => $course->id]);
        $a = (object) [
            'title'   => $record->title,
            'course'  => format_string($course->fullname),
            'teacher' => $issuer ? fullname($issuer) : '',
        ];
        $body = get_string($issuer ? 'reward_notify_body' : 'reward_auto_notify_body', 'report_coursedash', $a);

        $html = '<p><img src="' . s(self::image_url($record)) . '" alt="" width="120" height="120" '
              . 'style="object-fit: contain;"></p>'
              . '<p><strong>' . s($record->title) . '</strong></p>'
              . '<p>' . s($body) . '</p>';
        if ($record->message !== '') {
            $html .= '<blockquote>' . nl2br(s($record->message)) . '</blockquote>';
        }

        $message = new \core\message\message();
        $message->component         = 'report_coursedash';
        $message->name              = 'reward';
        $message->courseid          = $course->id;
        $message->userfrom          = $issuer ?: \core_user::get_noreply_user();
        $message->userto            = \core_user::get_user($record->userid);
        $message->subject           = get_string('reward_notify_subject', 'report_coursedash', $a);
        $message->fullmessage       = $body . ($record->message !== '' ? "\n\n" . $record->message : '');
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml   = $html;
        $message->smallmessage      = $message->subject;
        $message->notification      = 1;
        $message->contexturl        = $url->out(false);
        $message->contexturlname    = get_string('studentdash_title', 'report_coursedash');
        if (!$message->userto || !empty($message->userto->deleted) || !empty($message->userto->suspended)) {
            return;
        }
        message_send($message);
    }

    /**
     * Deletes a reward and its image.
     *
     * @param int $id
     * @param int $courseid
     */
    public static function delete(int $id, int $courseid): void {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['id' => $id, 'courseid' => $courseid])) {
            return;
        }
        $context = \context_course::instance($courseid);
        get_file_storage()->delete_area_files($context->id, 'report_coursedash', 'reward', $id);
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }
}
