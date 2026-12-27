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
 * Teacher dashboard.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id       = required_param('id', PARAM_INT);
$period   = optional_param('period', '30', PARAM_ALPHANUM);
$from     = optional_param('from', '', PARAM_RAW_TRIMMED);
$to       = optional_param('to', '', PARAM_RAW_TRIMMED);
$download = optional_param('download', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/coursedash:view', $context);

// Period: 7, 30 or 90 last days, since the course started, or custom dates (both days included).
if (!in_array($period, ['7', '30', '90', 'all', 'custom'], true)) {
    $period = '30';
}
$tz = core_date::get_user_timezone_object();
$today = new DateTime('today', $tz);
$parse = function(string $value) use ($tz): ?DateTime {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value, $tz);
    return $date ?: null;
};
if ($period === 'custom') {
    $todate = $parse($to) ?? clone $today;
    $fromdate = $parse($from) ?? (clone $todate)->modify('-29 days');
    if ($fromdate > $todate) {
        [$fromdate, $todate] = [$todate, $fromdate];
    }
} else if ($period === 'all') {
    $todate = clone $today;
    if ($course->startdate > 0 && $course->startdate < time()) {
        $fromdate = new DateTime('@' . $course->startdate);
        $fromdate->setTimezone($tz);
        $fromdate->setTime(0, 0);
    } else {
        $fromdate = (clone $today)->modify('-364 days');
    }
} else {
    $todate = clone $today;
    $fromdate = (clone $today)->modify('-' . ((int) $period - 1) . ' days');
}
$fromts = $fromdate->getTimestamp();
$tots = (clone $todate)->modify('+1 day')->getTimestamp();

// Grouping of the "active students" chart, chosen from the length of the period.
$nbdays = (int) round(($tots - $fromts) / DAYSECS);
$bucket = $nbdays <= 31 ? 'day' : ($nbdays <= 200 ? 'week' : 'month');

$params = ['id' => $course->id, 'period' => $period];
if ($period === 'custom') {
    $params += ['from' => $fromdate->format('Y-m-d'), 'to' => $todate->format('Y-m-d')];
}
$PAGE->set_url(new moodle_url('/report/coursedash/index.php', $params));
$PAGE->set_pagelayout('report');
$PAGE->set_title(format_string($course->shortname) . ': ' . get_string('pluginname', 'report_coursedash'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// Group handling: respects separate groups mode.
// First visit only (no group in the URL, none chosen yet in this session): a teacher who belongs to a group
// of the course lands directly on it. The menu still allows switching to another group or to everyone.
if (optional_param('group', null, PARAM_INT) === null && !isset($SESSION->activegroup[$course->id])
        && groups_get_course_groupmode($course)) {
    $mygroups = groups_get_all_groups($course->id, $USER->id, $course->defaultgroupingid, 'g.id');
    if ($mygroups) {
        $_GET['group'] = (int) reset($mygroups)->id;
    }
}
$groupid = groups_get_course_group($course, true);
if (groups_get_course_groupmode($course) == SEPARATEGROUPS && empty($groupid)
        && !has_capability('moodle/site:accessallgroups', $context)) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('nogroup', 'report_coursedash'), 'warning');
    echo $OUTPUT->footer();
    die;
}

$provider  = new \report_coursedash\local\data_provider($course, (int) $groupid, $fromts, $tots);
$dashboard = new \report_coursedash\output\dashboard($provider, $course, (int) $groupid,
    $period, $fromdate, $todate, $bucket);

if ($download !== '') {
    $dashboard->download($download);
    die;
}

\report_coursedash\event\report_viewed::create(['context' => $context])->trigger();

$PAGE->requires->js_call_amd('report_coursedash/dashboard', 'init', ['#report-coursedash']);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('report_coursedash/dashboard', $dashboard->export_for_template($OUTPUT));
echo $OUTPUT->footer();
