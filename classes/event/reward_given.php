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
 * Reward given to a student.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\event;

/**
 * Reward given to a student.
 */
class reward_given extends \core\event\base {

    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'report_coursedash_reward';
    }

    public static function get_name() {
        return get_string('eventrewardgiven', 'report_coursedash');
    }

    public function get_description() {
        return "The user with id '{$this->userid}' gave the reward with id '{$this->objectid}' to the user with id '{$this->relateduserid}' in the course with id '{$this->courseid}'.";
    }

    public function get_url() {
        return new \moodle_url('/report/coursedash/rewards.php', ['id' => $this->courseid]);
    }

    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
    }
}
