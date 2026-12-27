<?php
/**
 * Event observers.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_deleted',
        'callback'  => '\report_coursedash\observer::course_deleted',
    ],
    [
        // Completion milestones are rewarded as soon as they are reached.
        'eventname' => '\core\event\course_module_completion_updated',
        'callback'  => '\report_coursedash\observer::completion_updated',
    ],
    [
        'eventname' => '\core\event\course_completed',
        'callback'  => '\report_coursedash\observer::course_completed',
    ],
];
