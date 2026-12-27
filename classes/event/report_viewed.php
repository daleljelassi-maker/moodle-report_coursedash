<?php
/**
 * Event triggered when the dashboard is viewed.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\event;

/**
 * Report viewed event.
 */
class report_viewed extends \core\event\base {

    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    public static function get_name() {
        return get_string('eventreportviewed', 'report_coursedash');
    }

    public function get_description() {
        return "The user with id '{$this->userid}' viewed the course dashboard of the course with id '{$this->courseid}'.";
    }

    public function get_url() {
        return new \moodle_url('/report/coursedash/index.php', ['id' => $this->courseid]);
    }
}
