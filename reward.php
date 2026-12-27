<?php
/**
 * Gives a reward from the dashboard, then returns to it.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id      = required_param('id', PARAM_INT);
$userid  = required_param('userid', PARAM_INT);
$title   = required_param('title', PARAM_TEXT);
$message = optional_param('message', '', PARAM_TEXT);
$period  = optional_param('period', '30', PARAM_ALPHANUM);
$from    = optional_param('from', '', PARAM_RAW_TRIMMED);
$to      = optional_param('to', '', PARAM_RAW_TRIMMED);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/coursedash:reward', $context);
require_sesskey();

$PAGE->set_url(new moodle_url('/report/coursedash/reward.php', ['id' => $course->id]));

$params = ['id' => $course->id, 'period' => $period];
if ($period === 'custom') {
    foreach (['from' => $from, 'to' => $to] as $key => $value) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $params[$key] = $value;
        }
    }
}
$returnurl = new moodle_url('/report/coursedash/index.php', $params);
$returnurl->set_anchor('cd-rankings');

[$success, $text] = \report_coursedash\local\rewards::create($course, $userid, $title, $message, $_FILES['image'] ?? null);
redirect($returnurl, $text, null,
    $success ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR);
