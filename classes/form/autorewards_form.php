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
 * Settings of the automatic rewards of a course.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use report_coursedash\local\auto_rewards;

/**
 * Form.
 */
class autorewards_form extends \moodleform {

    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $c = 'report_coursedash';
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        // Podium.
        $mform->addElement('header', 'podiumhdr', get_string('auto_podium_hdr', $c));
        $mform->setExpanded('podiumhdr');
        $mform->addElement('static', 'podiumdesc', '', get_string('auto_podium_desc', $c));
        $mform->addElement('advcheckbox', 'podium', get_string('auto_podium', $c));
        $mform->addElement('select', 'podiumfreq', get_string('auto_podiumfreq', $c), [
            'week'  => get_string('auto_freq_week', $c),
            'month' => get_string('auto_freq_month', $c),
        ]);
        $mform->addElement('select', 'podiumsize', get_string('auto_podiumsize', $c), [
            1 => get_string('auto_size_1', $c),
            3 => get_string('auto_size_3', $c),
            5 => get_string('auto_size_5', $c),
        ]);
        $mform->hideIf('podiumfreq', 'podium');
        $mform->hideIf('podiumsize', 'podium');

        // Completion.
        $mform->addElement('header', 'completionhdr', get_string('auto_completion_hdr', $c));
        $mform->setExpanded('completionhdr');
        $mform->addElement('static', 'completiondesc', '', get_string('auto_completion_desc', $c));
        $group = [];
        foreach (auto_rewards::MILESTONES as $m) {
            $group[] = $mform->createElement('advcheckbox', 'milestone' . $m, '', $m . ' %');
        }
        $mform->addGroup($group, 'milestonesgrp', get_string('auto_milestones', $c), ' ', false);
        $mform->addElement('advcheckbox', 'coursecompleted', get_string('auto_coursecompleted', $c));

        // Weekly summary.
        $mform->addElement('header', 'digesthdr', get_string('auto_digest_hdr', $c));
        $mform->setExpanded('digesthdr');
        $mform->addElement('advcheckbox', 'digest', get_string('auto_digest', $c), get_string('auto_digest_desc', $c));

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Rules of the course as form data.
     *
     * @param int $courseid
     * @return array
     */
    public static function to_form(int $courseid): array {
        $cfg = auto_rewards::get_rules($courseid);
        $data = ['id' => $courseid, 'podium' => $cfg['podium'], 'podiumfreq' => $cfg['podiumfreq'],
                 'podiumsize' => $cfg['podiumsize'], 'coursecompleted' => $cfg['coursecompleted'], 'digest' => $cfg['digest']];
        foreach (auto_rewards::MILESTONES as $m) {
            $data['milestone' . $m] = in_array($m, $cfg['milestones'], true) ? 1 : 0;
        }
        return $data;
    }

    /**
     * Form data as rules.
     *
     * @param \stdClass $data
     * @return array
     */
    public static function from_form(\stdClass $data): array {
        $milestones = [];
        foreach (auto_rewards::MILESTONES as $m) {
            if (!empty($data->{'milestone' . $m})) {
                $milestones[] = $m;
            }
        }
        return [
            'podium'          => (int) !empty($data->podium),
            'podiumfreq'      => ($data->podiumfreq ?? 'week') === 'month' ? 'month' : 'week',
            'podiumsize'      => (int) ($data->podiumsize ?? 3),
            'milestones'      => $milestones,
            'coursecompleted' => (int) !empty($data->coursecompleted),
            'digest'          => (int) !empty($data->digest),
        ];
    }
}
