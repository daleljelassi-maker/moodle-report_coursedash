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
 * Daily task: engagement podium of the past week / month, completion catch-up, weekly summary.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\task;

use report_coursedash\local\auto_rewards as rules;

/**
 * Automatic rewards task.
 */
class auto_rewards extends \core\task\scheduled_task {

    /**
     * Name shown in the task list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_autorewards', 'report_coursedash');
    }

    /**
     * Runs every course having at least one rule. An error in one course does not stop the others.
     */
    public function execute() {
        global $DB;
        $now = time();
        foreach (rules::courses() as $courseid) {
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$course) {
                rules::delete_rules($courseid);
                continue;
            }
            try {
                [$podium, $completion, $digests] = rules::run_course($course, $now);
                if ($podium || $completion || $digests) {
                    mtrace("  report_coursedash: course {$courseid}: {$podium} medal(s), {$completion} completion reward(s), "
                        . "{$digests} summary message(s).");
                }
            } catch (\Throwable $e) {
                mtrace("  report_coursedash: course {$courseid}: " . $e->getMessage());
            }
        }
    }
}
