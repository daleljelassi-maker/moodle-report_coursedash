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
 * Teacher page: automatic rewards of the course (podium, completion milestones, weekly summary).
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_coursedash\form\autorewards_form;
use report_coursedash\local\auto_rewards;

require(__DIR__ . '/../../config.php');

$id     = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/coursedash:reward', $context);

$url = new moodle_url('/report/coursedash/autorewards.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$title = get_string('auto_title', 'report_coursedash');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$dashboardurl = new moodle_url('/report/coursedash/index.php', ['id' => $course->id]);

// Give now: medals of the last finished period and completion catch-up (never twice the same reward).
if ($action === 'runnow') {
    require_sesskey();
    $cfg = auto_rewards::get_rules($course->id);
    $given = auto_rewards::award_podium($course, $cfg, time(), true) + auto_rewards::check_course_completion($course, $cfg);
    redirect($url, get_string('auto_runnow_done', 'report_coursedash', $given), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$form = new autorewards_form($url);
$form->set_data(autorewards_form::to_form($course->id));
if ($form->is_cancelled()) {
    redirect($dashboardurl);
}
if ($data = $form->get_data()) {
    $rules = autorewards_form::from_form($data);
    $old = auto_rewards::get_rules($course->id);
    auto_rewards::set_rules($course->id, $rules);
    // A new podium frequency starts with the last finished period.
    if ($old['podiumfreq'] !== $rules['podiumfreq']) {
        unset_config('podiumdone_' . $course->id, 'report_coursedash');
    }
    // Students who already reached a newly selected milestone are rewarded right away.
    $given = auto_rewards::check_course_completion($course, auto_rewards::get_rules($course->id));
    $message = get_string('auto_saved', 'report_coursedash');
    if ($given) {
        $message .= ' ' . get_string('auto_saved_given', 'report_coursedash', $given);
    }
    redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', html_writer::link($dashboardurl, '← ' . get_string('backtodashboard', 'report_coursedash')));
echo html_writer::div(get_string('auto_intro', 'report_coursedash'), 'alert alert-info');
$form->display();

$cfg = auto_rewards::get_rules($course->id);
if ($cfg['podium'] || auto_rewards::rewards_completion($cfg)) {
    echo $OUTPUT->box_start('generalbox mt-4');
    echo html_writer::tag('p', get_string('auto_runnow_desc', 'report_coursedash'));
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'runnow', 'sesskey' => sesskey()]),
        get_string('auto_runnow', 'report_coursedash'), 'post');
    echo $OUTPUT->box_end();
}
echo html_writer::tag('p', html_writer::link(new moodle_url('/report/coursedash/rewards.php', ['id' => $course->id]),
    get_string('courserewards_link', 'report_coursedash')), ['class' => 'mt-3']);
echo $OUTPUT->footer();
