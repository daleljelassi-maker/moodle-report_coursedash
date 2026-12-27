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
 * Sends a message to several students from the dashboard, then returns to it.
 *
 * Messages go to each student's Moodle messaging (they can reply there).
 * Variables: {prenom}, {nom}, {courriel}.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/message/lib.php');

$id      = required_param('id', PARAM_INT);
$userids = optional_param_array('userids', [], PARAM_INT);
$subject = optional_param('subject', '', PARAM_TEXT);
$text    = required_param('message', PARAM_TEXT);
$period  = optional_param('period', '30', PARAM_ALPHANUM);
$from    = optional_param('from', '', PARAM_RAW_TRIMMED);
$to      = optional_param('to', '', PARAM_RAW_TRIMMED);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/coursedash:view', $context);
require_capability('report/coursedash:message', $context);
require_capability('moodle/site:sendmessage', context_system::instance());
require_sesskey();

$PAGE->set_url(new moodle_url('/report/coursedash/message.php', ['id' => $course->id]));

$params = ['id' => $course->id, 'period' => $period];
if ($period === 'custom') {
    foreach (['from' => $from, 'to' => $to] as $key => $value) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $params[$key] = $value;
        }
    }
}
$returnurl = new moodle_url('/report/coursedash/index.php', $params);
$returnurl->set_anchor('cd-details');

$text = trim($text);
$subject = trim($subject);
if ($text === '' || empty($CFG->messaging)) {
    redirect($returnurl, get_string('msg_empty', 'report_coursedash'), null, \core\output\notification::NOTIFY_ERROR);
}

// Only students the teacher can see in this course (groups respected).
$groupid = (int) groups_get_course_group($course, true);
$provider = new \report_coursedash\local\data_provider($course, $groupid, 0, time());
$students = $provider->get_students();
$userids = array_slice(array_unique(array_filter($userids, fn($uid) => isset($students[$uid]))), 0, 1000);
if (!$userids) {
    redirect($returnurl, get_string('msg_none', 'report_coursedash'), null, \core\output\notification::NOTIFY_ERROR);
}

$showemail = \report_coursedash\local\security::can_see_email($context);
$sent = 0;
$failed = 0;
foreach ($userids as $uid) {
    $user = core_user::get_user($uid);
    if (!$user || $user->deleted) {
        $failed++;
        continue;
    }
    $replace = ['{prenom}' => $user->firstname, '{nom}' => $user->lastname, '{courriel}' => $showemail ? $user->email : ''];
    $personalsubject = strtr($subject, $replace);
    $personaltext = strtr($text, $replace);
    $messageid = 0;
    $cansend = !$user->suspended && (!method_exists('\core_message\api', 'can_send_message')
        || \core_message\api::can_send_message($user->id, $USER->id));
    if ($cansend) {
        $html = ($personalsubject !== '' ? '<p><strong>' . s($personalsubject) . '</strong></p>' : '')
            . '<p>' . nl2br(s($personaltext)) . '</p>';
        $messageid = (int) message_post_message($USER, $user, $html, FORMAT_HTML);
    }
    // Keep a trace in the dashboard, sent or not.
    \report_coursedash\local\message_log::add($course->id, (int) $user->id, (int) $USER->id,
        $personalsubject, $personaltext, $messageid);
    if ($messageid) {
        \report_coursedash\event\message_sent::create([
            'context' => $context,
            'relateduserid' => (int) $user->id,
            'other' => ['messageid' => $messageid],
        ])->trigger();
        $sent++;
    } else {
        $failed++;
    }
}

$result = get_string('msg_sent', 'report_coursedash', $sent);
if ($failed) {
    $result .= ' ' . get_string('msg_failed', 'report_coursedash', $failed);
}
redirect($returnurl, $result, null,
    $failed ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
