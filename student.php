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
 * Student dashboard ("My dashboard"): rank, completion, activity, assignments and rewards.
 * A teacher can open the dashboard of one of their students (userid parameter).
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_coursedash\local\student_dashboard;

require(__DIR__ . '/../../config.php');

$id     = required_param('id', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
$isstaff = has_capability('report/coursedash:view', $context);

$url = new moodle_url('/report/coursedash/student.php', ['id' => $course->id]);
if ($userid && (int) $userid !== (int) $USER->id) {
    // A teacher looks at the dashboard of a student.
    require_capability('report/coursedash:view', $context);
    $user = core_user::get_user($userid, '*', MUST_EXIST);
    if ($user->deleted || !is_enrolled($context, $user)) {
        throw new moodle_exception('reward_notenrolled', 'report_coursedash');
    }
    if (groups_get_course_groupmode($course) == SEPARATEGROUPS && !groups_user_groups_visible($course, $user->id)) {
        throw new required_capability_exception($context, 'moodle/site:accessallgroups', 'nopermissions', '');
    }
    $staffview = true;
    $url->param('userid', $user->id);
} else {
    if (!$isstaff) {
        require_capability('report/coursedash:viewown', $context);
    }
    $user = $USER;
    $staffview = false;
}

$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$title = $staffview ? get_string('sd_title_of', 'report_coursedash', fullname($user))
                    : get_string('studentdash_title', 'report_coursedash');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->requires->js_call_amd('report_coursedash/dashboard', 'init', ['#report-coursedash-student']);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$data = (new student_dashboard($course, $user, $staffview))->export($OUTPUT);
$data['backurl'] = $isstaff ? (new moodle_url('/report/coursedash/index.php', ['id' => $course->id]))->out(false) : '';
echo $OUTPUT->render_from_template('report_coursedash/student_dashboard', $data);
echo $OUTPUT->footer();
