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
 * Library functions: navigation and files.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Adds the teacher dashboard to the course "More" menu.
 *
 * Moodle passes the "Reports" node to report plugins; the link is attached to its
 * parent (the course node) so that it appears directly in the "More" menu.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function report_coursedash_extend_navigation_course($navigation, $course, $context) {
    $target = ($navigation->parent instanceof navigation_node) ? $navigation->parent : $navigation;

    // Teachers. Students never reach this function (Moodle calls it only for users who can view reports):
    // their links are added by the secondary navigation hook (classes/local/hook_callbacks.php).
    if (has_capability('report/coursedash:view', $context)) {
        $target->add(get_string('pluginname', 'report_coursedash'),
            new moodle_url('/report/coursedash/index.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING, null, 'report_coursedash', new pix_icon('i/report', ''));
    }
}

/**
 * Serves reward images: to the student who received the reward and to teachers.
 *
 * @param stdClass $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function report_coursedash_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;
    if ($context->contextlevel != CONTEXT_COURSE || $filearea !== 'reward') {
        return false;
    }
    require_login($course);
    $itemid = (int) array_shift($args);
    $reward = $DB->get_record('report_coursedash_reward', ['id' => $itemid, 'courseid' => $course->id]);
    if (!$reward) {
        return false;
    }
    if ((int) $reward->userid !== (int) $USER->id) {
        if (!has_capability('report/coursedash:view', $context)
                || !\report_coursedash\local\security::can_see_student($course, (int) $reward->userid)) {
            return false;
        }
    }
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'report_coursedash', 'reward', $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, DAYSECS, 0, $forcedownload, $options);
}
