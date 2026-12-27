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
 * Hook callbacks.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Hook callbacks.
 */
class hook_callbacks {

    /**
     * Adds the student links to the course secondary navigation (they go to the "More" menu when there is no room).
     *
     * @param \core\hook\navigation\secondary_extend $hook
     */
    public static function secondary_extend(\core\hook\navigation\secondary_extend $hook): void {
        global $PAGE, $DB, $USER;
        try {
            $course = $PAGE->course;
            if (empty($course->id) || $course->id == SITEID || !isloggedin() || isguestuser()) {
                return;
            }
            $context = \context_course::instance($course->id, IGNORE_MISSING);
            if (!$context || has_capability('report/coursedash:view', $context)) {
                // Teachers: the dashboard link is in the "Reports" part of the course menu.
                return;
            }
            $view = $hook->get_secondaryview();
            $add = function(string $key, string $text, \moodle_url $url, string $icon) use ($view) {
                if (!$view->get($key)) {
                    $view->add($text, $url, \navigation_node::TYPE_CUSTOM, null, $key, new \pix_icon($icon, ''));
                }
            };
            if (has_capability('report/coursedash:viewown', $context)) {
                $add('report_coursedash_student', get_string('studentdash_title', 'report_coursedash'),
                    new \moodle_url('/report/coursedash/student.php', ['id' => $course->id]), 'i/dashboard');
            }
            if (has_capability('report/coursedash:viewranking', $context) && student_ranking::is_enabled((int) $course->id)) {
                $add('report_coursedash_ranking', get_string('ranking_title', 'report_coursedash'),
                    new \moodle_url('/report/coursedash/ranking.php', ['id' => $course->id]), 'i/stats');
            }
            if ($DB->record_exists(rewards::TABLE, ['courseid' => $course->id, 'userid' => $USER->id])) {
                $add('report_coursedash_rewards', get_string('myrewards', 'report_coursedash'),
                    new \moodle_url('/report/coursedash/rewards.php', ['id' => $course->id]), 'i/badge');
            }
        } catch (\Throwable $e) {
            // Never break the course page (e.g. upgrade pending).
            debugging('report_coursedash: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
