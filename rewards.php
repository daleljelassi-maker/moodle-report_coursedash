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
 * Rewards of the course: the student sees their own, the teacher sees all of them.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_coursedash\local\rewards;

require(__DIR__ . '/../../config.php');

$id     = required_param('id', PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
$canmanage = has_capability('report/coursedash:reward', $context);

$url = new moodle_url('/report/coursedash/rewards.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$title = get_string($canmanage ? 'courserewards' : 'myrewards', 'report_coursedash');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($delete && $canmanage) {
    require_sesskey();
    $target = $DB->get_record(rewards::TABLE, ['id' => $delete, 'courseid' => $course->id]);
    if (!$target || !\report_coursedash\local\security::can_see_student($course, (int) $target->userid)) {
        throw new required_capability_exception($context, 'moodle/site:accessallgroups', 'nopermissions', '');
    }
    rewards::delete($delete, $course->id);
    redirect($url, get_string('reward_deleted', 'report_coursedash'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$conditions = ['courseid' => $course->id];
if (!$canmanage) {
    $conditions['userid'] = $USER->id;
}
$records = $DB->get_records(rewards::TABLE, $conditions, 'timecreated DESC');
if ($canmanage) {
    // Separate groups: a teacher only sees the rewards of the students of their groups.
    $records = array_filter($records,
        fn($r) => \report_coursedash\local\security::can_see_student($course, (int) $r->userid));
}

$userids = [];
foreach ($records as $r) {
    $userids[$r->userid] = $r->userid;
    $userids[$r->issuerid] = $r->issuerid;
}
$users = $userids ? $DB->get_records_list('user', 'id', array_filter($userids)) : [];

$items = [];
foreach ($records as $r) {
    $student = $users[$r->userid] ?? null;
    $issuer = $users[$r->issuerid] ?? null;
    $items[] = [
        'title'     => $r->title,
        'image'     => rewards::image_url($r),
        'message'   => $r->message,
        'hasmessage' => $r->message !== '' && $r->message !== null,
        'date'      => userdate($r->timecreated, get_string('strftimedate', 'langconfig')),
        'student'   => $student ? fullname($student) : '',
        'picture'   => $student ? $OUTPUT->user_picture($student, ['courseid' => $course->id, 'size' => 30]) : '',
        'issuer'    => rewards::is_auto($r) ? '' : ($issuer ? fullname($issuer) : ''),
        'auto'      => rewards::is_auto($r),
        'deleteurl' => $canmanage
            ? (new moodle_url($url, ['delete' => $r->id, 'sesskey' => sesskey()]))->out(false) : '',
    ];
}

$PAGE->requires->js_call_amd('report_coursedash/dashboard', 'init', ['.cd-rewards-page']);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->render_from_template('report_coursedash/rewards', [
    'items'     => $items,
    'hasitems'  => !empty($items),
    'canmanage' => $canmanage,
    'confirm'   => get_string('reward_deleteconfirm', 'report_coursedash'),
    'backurl'   => $canmanage && has_capability('report/coursedash:view', $context)
        ? (new moodle_url('/report/coursedash/index.php', ['id' => $course->id]))->out(false) : '',
    'studenturl' => !$canmanage && has_capability('report/coursedash:viewown', $context)
        ? (new moodle_url('/report/coursedash/student.php', ['id' => $course->id]))->out(false) : '',
]);
echo $OUTPUT->footer();
