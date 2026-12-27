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
 * Engagement ranking for the students of a course. Teachers see it too and can turn it on or off.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_coursedash\local\student_ranking;

require(__DIR__ . '/../../config.php');

$id     = required_param('id', PARAM_INT);
$enable = optional_param('enable', null, PARAM_BOOL);
$hide   = optional_param('hide', null, PARAM_BOOL);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/coursedash:viewranking', $context);

$canmanage = has_capability('moodle/course:update', $context);
$isstaff   = has_capability('report/coursedash:view', $context);
$url = new moodle_url('/report/coursedash/ranking.php', ['id' => $course->id]);

// Actions (POST + sesskey).
if ($enable !== null && $canmanage) {
    require_sesskey();
    student_ranking::set_enabled($course->id, (bool) $enable);
    redirect($url, get_string($enable ? 'ranking_enabled_msg' : 'ranking_disabled_msg', 'report_coursedash'),
        null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($hide !== null && !isguestuser()) {
    require_sesskey();
    student_ranking::set_hidden((int) $USER->id, $course->id, (bool) $hide);
    redirect($url, get_string($hide ? 'ranking_hidden_msg' : 'ranking_shown_msg', 'report_coursedash'),
        null, \core\output\notification::NOTIFY_SUCCESS);
}

$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$title = get_string('ranking_title', 'report_coursedash');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$siteenabled = student_ranking::is_site_enabled();
$enabled = student_ranking::is_enabled($course->id);

// Not available to students: say why, and let teachers who can edit the course turn it on.
if (!$enabled && !$canmanage) {
    echo $OUTPUT->notification(get_string('ranking_unavailable', 'report_coursedash'), 'info');
    echo $OUTPUT->footer();
    die;
}

// Groups: same rules as the teacher dashboard.
$groupid = groups_get_course_group($course, true);
if (groups_get_course_groupmode($course) == SEPARATEGROUPS && empty($groupid)
        && !has_capability('moodle/site:accessallgroups', $context)) {
    echo $OUTPUT->notification(get_string('nogroup', 'report_coursedash'), 'warning');
    echo $OUTPUT->footer();
    die;
}

$data = $enabled
    ? student_ranking::build($course, (int) $groupid, (int) $USER->id, $isstaff, $OUTPUT)
    : ['hasitems' => false, 'hasme' => false, 'isstudent' => false];

$data += [
    'enabled'      => $enabled,
    'canmanage'    => $canmanage,
    'siteenabled'  => $siteenabled,
    'isstaff'      => $isstaff,
    'formurl'      => $url->out(false),
    'sesskey'      => sesskey(),
    'id'           => $course->id,
    'toenable'     => $enabled ? 0 : 1,
    'hidden'       => student_ranking::is_hidden((int) $USER->id, $course->id),
    'tohide'       => student_ranking::is_hidden((int) $USER->id, $course->id) ? 0 : 1,
    'backurl'      => $isstaff ? (new moodle_url('/report/coursedash/index.php', ['id' => $course->id]))->out(false) : '',
    'showhideform' => $enabled && !empty($data['isstudent']),
    'empty'        => $enabled && empty($data['hasitems']),
];

echo $OUTPUT->render_from_template('report_coursedash/ranking_page', $data);
echo $OUTPUT->footer();
