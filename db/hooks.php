<?php
/**
 * Hook callbacks.
 *
 * Students do not have moodle/site:viewreports, so Moodle never calls report_coursedash_extend_navigation_course()
 * for them: their links ("My dashboard", "Ranking", "My rewards") are added to the course secondary navigation
 * through this hook instead.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook'     => \core\hook\navigation\secondary_extend::class,
        'callback' => [\report_coursedash\local\hook_callbacks::class, 'secondary_extend'],
    ],
];
