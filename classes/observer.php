<?php
/**
 * Event observers.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash;

use report_coursedash\local\auto_rewards;

/**
 * Observer.
 */
class observer {
    /**
     * Removes the rewards and settings of a deleted course (its files go with the course context).
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records('report_coursedash_reward', ['courseid' => $event->objectid]);
        $DB->delete_records('report_coursedash_msg', ['courseid' => $event->objectid]);
        auto_rewards::delete_rules((int) $event->objectid);
        unset_config('ranking_' . $event->objectid, 'report_coursedash');
    }

    /**
     * An activity has been completed (or un-completed): completion milestones.
     *
     * @param \core\event\course_module_completion_updated $event
     */
    public static function completion_updated(\core\event\course_module_completion_updated $event): void {
        self::check((int) $event->courseid, (int) $event->relateduserid);
    }

    /**
     * The course has been completed.
     *
     * @param \core\event\course_completed $event
     */
    public static function course_completed(\core\event\course_completed $event): void {
        self::check((int) $event->courseid, (int) $event->relateduserid);
    }

    /**
     * Gives the completion rewards earned by a student. Never breaks the action that triggered the event.
     *
     * @param int $courseid
     * @param int $userid
     */
    protected static function check(int $courseid, int $userid): void {
        if (!$courseid || !$userid || !auto_rewards::rewards_completion(auto_rewards::get_rules($courseid))) {
            return;
        }
        try {
            auto_rewards::check_user(get_course($courseid), $userid);
        } catch (\Throwable $e) {
            debugging('report_coursedash: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
