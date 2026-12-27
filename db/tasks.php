<?php
/**
 * Scheduled tasks: automatic rewards and weekly progress summary.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => '\report_coursedash\task\auto_rewards',
        'blocking'  => 0,
        'minute'    => '20',
        'hour'      => '1',
        'day'       => '*',
        'month'     => '*',
        'dayofweek' => '*',
    ],
];
