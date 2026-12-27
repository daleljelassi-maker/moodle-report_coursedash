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
 * Shared security checks.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Shared security checks (groups, identity fields, exports).
 */
class security {

    /**
     * Can the current user see this student (separate groups respected)?
     *
     * @param \stdClass $course
     * @param int $userid
     * @return bool
     */
    public static function can_see_student(\stdClass $course, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/grouplib.php');
        return groups_user_groups_visible($course, $userid);
    }

    /**
     * Can the current user see the email of the students in this course?
     * Follows the site setting "Show user identity" and moodle/site:viewuseridentity.
     *
     * @param \context $context
     * @return bool
     */
    public static function can_see_email(\context $context): bool {
        return in_array('email', \core_user\fields::get_identity_fields($context, true), true);
    }

    /**
     * Neutralises spreadsheet formulas (CSV / Excel injection) in a text cell.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function spreadsheet_safe($value) {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        if (in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
