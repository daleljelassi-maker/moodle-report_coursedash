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
 * Automatic rewards, set by the teacher for each course (all off by default):
 *
 * - engagement podium: every week or every month, the most active students of the past period
 *   (same criteria as the ranking) receive a gold, silver or bronze medal;
 * - completion milestones (25, 50, 75, 100 % of the activities), rewarded as soon as they are reached;
 * - course completed;
 * - weekly summary: a notification to every student with their rank, completion and activity.
 *
 * Every student is notified (popup and e-mail according to their preferences). A rule never gives
 * the same reward twice (column rulekey).
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Automatic rewards.
 */
class auto_rewards {

    /** Completion milestones that can be rewarded. */
    const MILESTONES = [25, 50, 75, 100];

    /** Default rules: everything off. */
    const DEFAULTS = [
        'podium'          => 0,
        'podiumfreq'      => 'week',
        'podiumsize'      => 3,
        'milestones'      => [],
        'coursecompleted' => 0,
        'digest'          => 0,
    ];

    // ---------------------------------------------------------------------------------------------
    // Settings of a course.
    // ---------------------------------------------------------------------------------------------

    /**
     * Rules of a course.
     *
     * @param int $courseid
     * @return array
     */
    public static function get_rules(int $courseid): array {
        $raw = get_config('report_coursedash', 'auto_' . $courseid);
        $cfg = $raw ? json_decode($raw, true) : [];
        $cfg = array_merge(self::DEFAULTS, is_array($cfg) ? $cfg : []);
        $cfg['milestones'] = array_values(array_intersect(self::MILESTONES, array_map('intval', (array) $cfg['milestones'])));
        $cfg['podiumfreq'] = $cfg['podiumfreq'] === 'month' ? 'month' : 'week';
        $cfg['podiumsize'] = in_array((int) $cfg['podiumsize'], [1, 3, 5], true) ? (int) $cfg['podiumsize'] : 3;
        return $cfg;
    }

    /**
     * Saves the rules of a course (removed when everything is off).
     *
     * @param int $courseid
     * @param array $cfg
     */
    public static function set_rules(int $courseid, array $cfg): void {
        $cfg = array_intersect_key(array_merge(self::DEFAULTS, $cfg), self::DEFAULTS);
        if (!self::is_active($cfg)) {
            self::delete_rules($courseid);
            return;
        }
        set_config('auto_' . $courseid, json_encode($cfg), 'report_coursedash');
    }

    /**
     * Removes everything stored for a course.
     *
     * @param int $courseid
     */
    public static function delete_rules(int $courseid): void {
        foreach (['auto_', 'podiumdone_', 'digestdone_'] as $prefix) {
            unset_config($prefix . $courseid, 'report_coursedash');
        }
    }

    /**
     * Is at least one rule on?
     *
     * @param array $cfg
     * @return bool
     */
    public static function is_active(array $cfg): bool {
        return !empty($cfg['podium']) || !empty($cfg['milestones']) || !empty($cfg['coursecompleted']) || !empty($cfg['digest']);
    }

    /**
     * Does the course reward completion (milestones or course completed)?
     *
     * @param array $cfg
     * @return bool
     */
    public static function rewards_completion(array $cfg): bool {
        return !empty($cfg['milestones']) || !empty($cfg['coursecompleted']);
    }

    /**
     * Courses having at least one rule.
     *
     * @return int[]
     */
    public static function courses(): array {
        global $DB;
        $names = $DB->get_fieldset_select('config_plugins', 'name',
            'plugin = :plugin AND ' . $DB->sql_like('name', ':name'),
            ['plugin' => 'report_coursedash', 'name' => $DB->sql_like_escape('auto_') . '%']);
        $ids = [];
        foreach ($names as $name) {
            $id = (int) substr($name, 5);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    // ---------------------------------------------------------------------------------------------
    // Completion.
    // ---------------------------------------------------------------------------------------------

    /**
     * Share of the activities with completion tracking completed by a student (same definition as the dashboard).
     *
     * @param \stdClass $course
     * @param int $userid
     * @return float|null null when completion tracking is off or there is no tracked activity
     */
    public static function completion_pct(\stdClass $course, int $userid): ?float {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $info = new \completion_info($course);
        if (!$info->is_enabled()) {
            return null;
        }
        $activities = $info->get_activities();
        if (!$activities) {
            return null;
        }
        [$cmsql, $params] = $DB->get_in_or_equal(array_keys($activities), SQL_PARAMS_NAMED, 'cdcm');
        [$stsql, $stparams] = $DB->get_in_or_equal([COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], SQL_PARAMS_NAMED, 'cdst');
        $done = $DB->count_records_select('course_modules_completion',
            "coursemoduleid $cmsql AND completionstate $stsql AND userid = :userid",
            $params + $stparams + ['userid' => $userid]);
        return round($done / count($activities) * 100, 1);
    }

    /**
     * Is the user an active student of the course (enrolled, with a role used in the gradebook)?
     *
     * @param \context_course $context
     * @param int $userid
     * @return bool
     */
    public static function is_student(\context_course $context, int $userid): bool {
        global $CFG;
        if (!$userid || !is_enrolled($context, $userid, '', true)) {
            return false;
        }
        $roles = array_filter(array_map('intval', explode(',', (string) ($CFG->gradebookroles ?? ''))));
        if (!$roles) {
            return true;
        }
        foreach (get_user_roles($context, $userid, true) as $ra) {
            if (in_array((int) $ra->roleid, $roles, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Checks the completion rules for one student, right after a change (event observer).
     *
     * @param \stdClass $course
     * @param int $userid
     * @return int number of rewards given
     */
    public static function check_user(\stdClass $course, int $userid): int {
        global $DB;
        $cfg = self::get_rules((int) $course->id);
        if (!self::rewards_completion($cfg) || !self::is_student(\context_course::instance($course->id), $userid)) {
            return 0;
        }
        $completed = $DB->record_exists_select('course_completions',
            'course = :course AND userid = :userid AND timecompleted IS NOT NULL',
            ['course' => $course->id, 'userid' => $userid]);
        return self::apply_completion($course, $cfg, $userid, self::completion_pct($course, $userid), $completed);
    }

    /**
     * Gives the completion rewards a student has earned and does not have yet.
     * When several milestones are reached at once, only the highest is notified (the others are recorded silently).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $userid
     * @param float|null $pct
     * @param bool $completed course completed?
     * @return int number of rewards given
     */
    protected static function apply_completion(\stdClass $course, array $cfg, int $userid, ?float $pct, bool $completed): int {
        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted || $user->suspended) {
            return 0;
        }
        $given = 0;
        if ($pct !== null && $cfg['milestones']) {
            $todo = [];
            foreach ($cfg['milestones'] as $m) {
                if ($pct >= $m && !rewards::has_rule($course->id, $userid, 'milestone:' . $m)) {
                    $todo[] = $m;
                }
            }
            sort($todo);
            $highest = end($todo);
            foreach ($todo as $m) {
                $a = (object) ['pct' => $m, 'course' => format_string($course->fullname)];
                $title = self::str($m >= 100 ? 'auto_milestone_full' : 'auto_milestone_title', $a, $user);
                $message = self::str('auto_milestone_message', $a, $user);
                if (rewards::award_auto($course, $userid, 'milestone:' . $m, $title, $message, $m === $highest)) {
                    $given++;
                }
            }
        }
        if ($completed && !empty($cfg['coursecompleted'])) {
            $a = (object) ['course' => format_string($course->fullname)];
            if (rewards::award_auto($course, $userid, 'coursecompleted',
                    self::str('auto_coursecompleted_title', $a, $user), self::str('auto_coursecompleted_message', $a, $user))) {
                $given++;
            }
        }
        return $given;
    }

    /**
     * Catch-up for the whole course (scheduled task): students who reached a milestone before the rule was turned on,
     * or whose completion was computed without event.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return int
     */
    public static function check_course_completion(\stdClass $course, array $cfg): int {
        if (!self::rewards_completion($cfg)) {
            return 0;
        }
        $provider = new data_provider($course, 0, 0, time() + DAYSECS);
        $data = $provider->get_completion_data();
        $given = 0;
        foreach (array_keys($provider->get_students()) as $uid) {
            $pct = ($data['enabled'] && $data['total'])
                ? round((int) ($data['peruser'][$uid] ?? 0) / $data['total'] * 100, 1) : null;
            $given += self::apply_completion($course, $cfg, (int) $uid, $pct, isset($data['coursecompleted'][$uid]));
        }
        return $given;
    }

    // ---------------------------------------------------------------------------------------------
    // Engagement podium.
    // ---------------------------------------------------------------------------------------------

    /**
     * The last finished period (week from Monday to Sunday, or calendar month), in the server time zone.
     *
     * @param string $freq week | month
     * @param int $now
     * @return array [start, end (excluded), key]
     */
    public static function last_period(string $freq, int $now): array {
        $date = new \DateTime('@' . $now);
        $date->setTimezone(\core_date::get_server_timezone_object());
        if ($freq === 'month') {
            $end = (clone $date)->modify('first day of this month')->setTime(0, 0);
            $start = (clone $end)->modify('-1 month');
            $key = 'month:' . $start->format('Y-m');
        } else {
            $end = (clone $date)->modify('monday this week')->setTime(0, 0);
            $start = (clone $end)->modify('-7 days');
            $key = 'week:' . $start->format('o-\WW');
        }
        return [$start->getTimestamp(), $end->getTimestamp(), $key];
    }

    /**
     * Readable name of a period, in the language of a user.
     *
     * @param string $freq
     * @param int $start
     * @param int $end excluded
     * @param \stdClass $user
     * @return string
     */
    protected static function period_label(string $freq, int $start, int $end, \stdClass $user): string {
        $sm = get_string_manager();
        $lang = $user->lang ?: null;
        if ($freq === 'month') {
            return self::str('auto_period_month', userdate($start + DAYSECS,
                $sm->get_string('strftimemonthyear', 'langconfig', null, $lang), 99, false), $user);
        }
        $format = $sm->get_string('strftimedatefullshort', 'langconfig', null, $lang);
        return self::str('auto_period_week', (object) [
            'from' => userdate($start, $format, 99, false),
            'to'   => userdate($end - 1, $format, 99, false),
        ], $user);
    }

    /**
     * Gives the medals of the last finished period (once per period).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $now
     * @param bool $force true to run again for a period already processed (no reward is ever given twice)
     * @return int number of rewards given
     */
    public static function award_podium(\stdClass $course, array $cfg, int $now, bool $force = false): int {
        if (empty($cfg['podium'])) {
            return 0;
        }
        [$start, $end, $key] = self::last_period($cfg['podiumfreq'], $now);
        if (!$force && get_config('report_coursedash', 'podiumdone_' . $course->id) === $key) {
            return 0;
        }
        set_config('podiumdone_' . $course->id, $key, 'report_coursedash');
        if (!self::course_running($course, $start, $end)) {
            return 0;
        }

        $provider = new data_provider($course, 0, $start, $end);
        $given = 0;
        foreach (student_ranking::compute($provider) as $r) {
            if ($r->rank > $cfg['podiumsize']) {
                break;
            }
            if ($r->resources <= 0 && $r->actions <= 0) {
                continue;
            }
            $user = \core_user::get_user($r->uid);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $prefix = 'podium:' . $key . ':';
            if (rewards::has_rule($course->id, $r->uid, $prefix)) {
                continue;
            }
            $a = (object) [
                'rank'      => $r->rank,
                'size'      => $cfg['podiumsize'],
                'period'    => self::period_label($cfg['podiumfreq'], $start, $end, $user),
                'course'    => format_string($course->fullname),
                'resources' => $r->resources,
                'actions'   => $r->actions,
            ];
            $title = self::str($r->rank <= 3 ? 'auto_podium_title_' . $r->rank : 'auto_podium_title_top', $a, $user);
            if (rewards::award_auto($course, $r->uid, $prefix . $r->rank, $title, self::str('auto_podium_message', $a, $user))) {
                $given++;
            }
        }
        return $given;
    }

    /**
     * Is the course visible and running during the period?
     *
     * @param \stdClass $course
     * @param int $start
     * @param int $end
     * @return bool
     */
    protected static function course_running(\stdClass $course, int $start, int $end): bool {
        if (empty($course->visible)) {
            return false;
        }
        if (!empty($course->enddate) && $course->enddate < $start) {
            return false;
        }
        return empty($course->startdate) || $course->startdate < $end;
    }

    // ---------------------------------------------------------------------------------------------
    // Weekly summary.
    // ---------------------------------------------------------------------------------------------

    /**
     * Sends the weekly summary of the past week to every student (once per week).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $now
     * @return int number of messages sent
     */
    public static function send_digests(\stdClass $course, array $cfg, int $now): int {
        if (empty($cfg['digest'])) {
            return 0;
        }
        [$start, $end, $key] = self::last_period('week', $now);
        if (get_config('report_coursedash', 'digestdone_' . $course->id) === $key) {
            return 0;
        }
        set_config('digestdone_' . $course->id, $key, 'report_coursedash');
        if (!self::course_running($course, $start, $end)) {
            return 0;
        }

        $week = new data_provider($course, 0, $start, $end);
        $students = $week->get_students();
        if (!$students) {
            return 0;
        }
        $weeklogs = $week->get_log_stats_per_user();

        // Rank since the start of the course, when the ranking is shown to the students
        // (not in separate groups: each student's ranking is then limited to their group).
        $ranks = [];
        $nbranked = 0;
        if (student_ranking::is_enabled((int) $course->id) && groups_get_course_groupmode($course) != SEPARATEGROUPS) {
            [$from, $to] = student_ranking::period($course);
            $ranked = student_ranking::compute(new data_provider($course, 0, $from, $to));
            $nbranked = count($ranked);
            foreach ($ranked as $r) {
                $ranks[$r->uid] = $r->rank;
            }
        }
        $completion = (new data_provider($course, 0, 0, $now + DAYSECS))->get_completion_data();

        $url = new \moodle_url('/report/coursedash/student.php', ['id' => $course->id]);
        $sent = 0;
        foreach ($students as $uid => $unused) {
            $user = \core_user::get_user($uid);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $l = $weeklogs[$uid] ?? null;
            $a = (object) [
                'course'    => format_string($course->fullname),
                'period'    => self::period_label('week', $start, $end, $user),
                'resources' => $l ? (int) $l->resources : 0,
                'actions'   => $l ? (int) $l->actions : 0,
                'rank'      => $ranks[$uid] ?? 0,
                'total'     => $nbranked,
                'pct'       => ($completion['enabled'] && $completion['total'])
                    ? format_float((int) ($completion['peruser'][$uid] ?? 0) / $completion['total'] * 100, 0) : '',
            ];
            $lines = [self::str($a->resources || $a->actions ? 'digest_activity' : 'digest_noactivity', $a, $user)];
            if ($a->pct !== '') {
                $lines[] = self::str('digest_completion', $a, $user);
            }
            if ($a->rank) {
                $lines[] = self::str('digest_rank', $a, $user);
            }
            $lines[] = self::str('digest_cta', null, $user);

            $message = new \core\message\message();
            $message->component         = 'report_coursedash';
            $message->name              = 'progress';
            $message->courseid          = $course->id;
            $message->userfrom          = \core_user::get_noreply_user();
            $message->userto            = $user;
            $message->subject           = self::str('digest_subject', $a, $user);
            $message->fullmessage       = implode("\n", $lines);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml   = '<p>' . implode('</p><p>', array_map('s', $lines)) . '</p>';
            $message->smallmessage      = $message->subject;
            $message->notification      = 1;
            $message->contexturl        = $url->out(false);
            $message->contexturlname    = self::str('studentdash_title', null, $user);
            if (message_send($message)) {
                $sent++;
            }
        }
        return $sent;
    }

    // ---------------------------------------------------------------------------------------------
    // Scheduled task.
    // ---------------------------------------------------------------------------------------------

    /**
     * Runs every rule of a course.
     *
     * @param \stdClass $course
     * @param int $now
     * @return array [podium, completion, digests]
     */
    public static function run_course(\stdClass $course, int $now): array {
        $cfg = self::get_rules((int) $course->id);
        if (!self::is_active($cfg) || empty($course->visible)) {
            return [0, 0, 0];
        }
        return [
            self::award_podium($course, $cfg, $now),
            self::check_course_completion($course, $cfg),
            self::send_digests($course, $cfg, $now),
        ];
    }

    /**
     * A string in the language of the user who will receive it.
     *
     * @param string $key
     * @param mixed $a
     * @param \stdClass $user
     * @return string
     */
    protected static function str(string $key, $a, \stdClass $user): string {
        return get_string_manager()->get_string($key, 'report_coursedash', $a, $user->lang ?: null);
    }
}
