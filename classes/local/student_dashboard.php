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
 * Student dashboard: my rank, my course completion, my activity, my assignments and my rewards.
 *
 * Everything is computed since the start of the course (one year at most), like the ranking.
 * Class averages use the same group as the ranking (the student's group in separate groups mode).
 * Grades are deliberately not shown (the gradebook already does it, with its own visibility rules).
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Data of the student dashboard.
 */
class student_dashboard {

    /** Colours (same as the teacher dashboard). */
    const C_RANK     = '#c58b00';
    const C_PROGRESS = '#6d3fd1';
    const C_ENGAGE   = '#0e8a7e';
    const C_ASSIGN   = '#e8890c';
    const C_REWARD   = '#c2185b';
    const C_CLASS    = '#94a3b8';

    /** Number of weeks in the activity chart. */
    const WEEKS = 10;
    /** Number of next activities listed. */
    const NEXT = 5;

    /** @var \stdClass */
    protected $course;
    /** @var \context_course */
    protected $context;
    /** @var \stdClass the student */
    protected $user;
    /** @var bool a teacher looks at the dashboard of a student */
    protected $staffview;
    /** @var int */
    protected $groupid = 0;
    /** @var bool can the ranking be shown (separate groups: the student must be in a group) */
    protected $rankingallowed = true;
    /** @var data_provider */
    protected $provider;
    /** @var int number of sections already built */
    protected $number = 0;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param \stdClass $user the student
     * @param bool $staffview
     */
    public function __construct(\stdClass $course, \stdClass $user, bool $staffview) {
        $this->course = $course;
        $this->context = \context_course::instance($course->id);
        $this->user = $user;
        $this->staffview = $staffview;

        if (groups_get_course_groupmode($course) == SEPARATEGROUPS) {
            $groups = groups_get_user_groups($course->id, $user->id);
            $mine = $groups[(int) $course->defaultgroupingid] ?? ($groups[0] ?? []);
            if ($mine) {
                $this->groupid = (int) reset($mine);
            } else {
                $this->rankingallowed = false;
            }
        }
        [$from, $to] = student_ranking::period($course);
        $this->provider = new data_provider($course, $this->groupid, $from, $to);
    }

    /**
     * Template context.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export(\renderer_base $output): array {
        $students = $this->provider->get_students();
        $uid = (int) $this->user->id;
        $data = [
            'staffview' => $this->staffview,
            'fullname'  => fullname($this->user),
            'firstname' => $this->user->firstname,
            'course'    => format_string($this->course->fullname, true, ['context' => $this->context]),
        ];
        if (!isset($students[$uid])) {
            $data['notstudent'] = true;
            return $data;
        }
        $data['isstudent'] = true;
        $data['logenabled'] = $this->provider->is_log_enabled();

        $logs = $this->provider->get_log_stats_per_user();
        $mine = $logs[$uid] ?? (object) ['views' => 0, 'actions' => 0, 'resources' => 0];
        $nbresources = count($this->provider->get_resource_views());
        $completion = $this->provider->get_completion_data();
        $nbstudents = count($students);

        // Ranking.
        $ranking = null;
        if ($this->rankingallowed && student_ranking::is_enabled((int) $this->course->id)) {
            $ranking = student_ranking::build($this->course, $this->groupid, $uid, $this->staffview, $output, $this->provider);
            $ranking['rankingurl'] = (new \moodle_url('/report/coursedash/ranking.php', ['id' => $this->course->id]))->out(false);
        }

        // Completion: mine and the class average.
        $mypct = null;
        $avgpct = null;
        $done = 0;
        if ($completion['enabled'] && $completion['total']) {
            $done = (int) ($completion['peruser'][$uid] ?? 0);
            $mypct = round($done / $completion['total'] * 100, 1);
            $sum = 0;
            foreach ($students as $sid => $unused) {
                $sum += (int) ($completion['peruser'][$sid] ?? 0);
            }
            $avgpct = round($sum / $nbstudents / $completion['total'] * 100, 1);
        }

        $rewards = $this->rewards($output);

        // Hero: avatar, completion ring, rank badge.
        $data['avatar'] = $output->user_picture($this->user, ['size' => 100, 'link' => false, 'class' => 'sd-avatar-img']);
        $data['hasring'] = $mypct !== null;
        $data['ring'] = (int) round((float) $mypct);
        $data['ringavg'] = $avgpct !== null ? format_float($avgpct, 0) : '';
        if ($ranking && !empty($ranking['hasme'])) {
            $data['rank'] = ['rank' => $ranking['me']['rank'], 'total' => $ranking['me']['total'],
                'podium' => $ranking['me']['rank'] <= 3, 'place' . min(4, $ranking['me']['rank']) => true];
        } else if ($ranking) {
            $data['norank'] = true;
        }
        $data['motivation'] = $this->motivation($mypct, $avgpct, $ranking, (int) $mine->resources);

        // Quick stats.
        $data['stats'] = [
            ['icon' => 'book-open', 'value' => (int) $mine->resources, 'suffix' => '/ ' . $nbresources,
             'label' => get_string('sd_kpi_resources', 'report_coursedash'), 'tone' => 'mint'],
            ['icon' => 'award', 'value' => $rewards['count'], 'suffix' => '',
             'label' => get_string('sd_kpi_rewards', 'report_coursedash'), 'tone' => 'sun'],
        ];

        // Blocks.
        $data['progress'] = $this->section_progress($completion, $mypct, $avgpct, $done);
        $data['activity'] = $this->section_activity($mine, $students);
        if ($days = $this->find_tile($data['activity']['kpis'], 'sd_kpi_days')) {
            array_splice($data['stats'], 1, 0, [['icon' => 'fire', 'value' => $days['value'], 'suffix' => '',
                'label' => get_string('sd_kpi_days30', 'report_coursedash'), 'tone' => 'coral']]);
        }
        $data['assignments'] = $this->section_assignments();
        if ($ranking) {
            $data['ranking'] = $this->podium($ranking);
        }
        $data['rewards'] = $rewards;
        $data['badges'] = $this->goals();
        $data['hasbadges'] = !empty($data['badges']);
        $data['autorules'] = $this->rules_for_students();
        $data['hasautorules'] = !empty($data['autorules']);
        return $data;
    }

    /**
     * A short encouraging sentence.
     *
     * @param float|null $mypct
     * @param float|null $avgpct
     * @param array|null $ranking
     * @param int $resources
     * @return string
     */
    protected function motivation(?float $mypct, ?float $avgpct, ?array $ranking, int $resources): string {
        if ($mypct !== null && $mypct >= 100) {
            return get_string('sd_mot_done', 'report_coursedash');
        }
        if ($ranking && !empty($ranking['hasme']) && $ranking['me']['rank'] <= 3) {
            return get_string('sd_mot_podium', 'report_coursedash', $ranking['me']['rank']);
        }
        if ($mypct !== null && $avgpct !== null) {
            return get_string($mypct >= $avgpct ? 'sd_mot_above' : 'sd_mot_below', 'report_coursedash');
        }
        return get_string($resources ? 'sd_mot_keepgoing' : 'sd_mot_start', 'report_coursedash');
    }

    /**
     * Section header data.
     *
     * @param string $id
     * @param string $icon
     * @param string $color
     * @return array
     */
    protected function section(string $id, string $icon, string $color): array {
        $this->number++;
        return [
            'id'     => 'cd-sd-' . $id,
            'key'    => $id,
            'is' . $id => true,
            'number' => $this->number,
            'title'  => get_string('sd_section_' . $id, 'report_coursedash'),
            'desc'   => get_string('sd_section_' . $id . '_desc', 'report_coursedash'),
            'icon'   => $icon,
            'color'  => $color,
        ];
    }

    /**
     * 1. My progress: completion compared with the class, next activities to complete.
     *
     * @param array $completion
     * @param float|null $mypct
     * @param float|null $avgpct
     * @param int $done
     * @return array
     */
    protected function section_progress(array $completion, ?float $mypct, ?float $avgpct, int $done): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $s = $this->section('progress', 'tasks', self::C_PROGRESS);
        if ($mypct === null) {
            $s['nocompletion'] = true;
            return $s;
        }
        $s['hascompletion'] = true;
        $s['mypct'] = (int) round($mypct);
        $s['compare'] = [
            ['label' => get_string('sd_me', 'report_coursedash'), 'pct' => (int) round($mypct),
             'display' => format_float($mypct, 0) . ' %', 'color' => self::C_PROGRESS, 'isme' => true],
            ['label' => get_string('sd_class', 'report_coursedash'), 'pct' => (int) round($avgpct),
             'display' => format_float($avgpct, 0) . ' %', 'color' => self::C_CLASS, 'isme' => false],
        ];
        $s['donetext'] = get_string('sd_done', 'report_coursedash', (object) ['done' => $done, 'total' => $completion['total']]);
        $uid = (int) $this->user->id;
        if (isset($completion['coursecompleted'][$uid])) {
            $s['coursecompleted'] = get_string('sd_coursecompleted', 'report_coursedash',
                userdate($completion['coursecompleted'][$uid], get_string('strftimedate', 'langconfig')));
        }

        // Next activities to complete, in the order of the course.
        $info = new \completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course, $uid);
        $next = [];
        $left = 0;
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->uservisible || $cm->deletioninprogress || $cm->completion == COMPLETION_TRACKING_NONE || !$cm->url) {
                continue;
            }
            $state = (int) $info->get_data($cm, false, $uid)->completionstate;
            if (in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)) {
                continue;
            }
            $left++;
            if (count($next) < self::NEXT) {
                $expected = (int) $cm->completionexpected;
                $next[] = [
                    'name'     => $cm->get_formatted_name(),
                    'icon'     => $cm->get_icon_url()->out(false),
                    'url'      => $cm->url->out(false),
                    'expected' => $expected ? userdate($expected, get_string('strftimedate', 'langconfig')) : '',
                    'overdue'  => $expected && $expected < time(),
                    'failed'   => $state === COMPLETION_COMPLETE_FAIL,
                ];
            }
        }
        $s['next'] = $next;
        $s['hasnext'] = !empty($next);
        $s['moreleft'] = $left > count($next) ? get_string('sd_moreleft', 'report_coursedash', $left - count($next)) : '';
        return $s;
    }

    /**
     * 2. My activity: views, contributions, active days, last access and activity per week compared with the class.
     *
     * @param \stdClass $mine
     * @param array $students
     * @return array
     */
    protected function section_activity(\stdClass $mine, array $students): array {
        global $DB;
        $s = $this->section('activity', 'chart-line', self::C_ENGAGE);
        $uid = (int) $this->user->id;
        $access = (int) ($students[$uid]->timeaccess ?? 0);

        $s['kpis'] = [
            $this->kpi('sd_kpi_views', (int) $mine->views, self::C_ENGAGE, 'eye'),
            $this->kpi('sd_kpi_actions', (int) $mine->actions, self::C_ENGAGE, 'pen'),
        ];
        if (!$this->provider->is_log_enabled()) {
            $s['nolog'] = true;
            $s['kpis'] = [];
        } else {
            $days = (int) $DB->get_field_sql("SELECT COUNT(DISTINCT FLOOR(l.timecreated / 86400))
                                                FROM {logstore_standard_log} l
                                               WHERE l.courseid = :courseid AND l.userid = :userid
                                                 AND l.timecreated >= :since",
                ['courseid' => $this->course->id, 'userid' => $uid, 'since' => time() - 30 * DAYSECS]);
            $s['kpis'][] = $this->kpi('sd_kpi_days', $days, self::C_ENGAGE, 'calendar-check', '', 0,
                get_string('sd_kpi_days_help', 'report_coursedash'));
        }
        $tile = $this->kpi('sd_kpi_lastaccess', 0, self::C_ENGAGE, 'clock');
        $tile['value'] = '';
        $tile['display'] = $access ? userdate($access, get_string('strftimedatetimeshort', 'langconfig'))
            : get_string('never', 'report_coursedash');
        $s['kpis'][] = $tile;

        if ($this->provider->is_log_enabled()) {
            $s['chart'] = $this->chart_weeks($students);
        }
        return $s;
    }

    /**
     * Activity per week: me and the class average (events in the course).
     *
     * @param array $students
     * @return array
     */
    protected function chart_weeks(array $students): array {
        global $DB;
        $uid = (int) $this->user->id;
        $start = new \DateTime('@' . time());
        $start->setTimezone(\core_date::get_user_timezone_object());
        $start->modify('monday this week')->setTime(0, 0)->modify('-' . (self::WEEKS - 1) . ' weeks');
        $origin = $start->getTimestamp();

        $labels = [];
        $cursor = clone $start;
        for ($i = 0; $i < self::WEEKS; $i++) {
            $labels[] = $cursor->format('d/m');
            $cursor->modify('+1 week');
        }
        $me = array_fill(0, self::WEEKS, 0);
        $all = array_fill(0, self::WEEKS, 0);

        [$usql, $params] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED, 'cdu');
        $params += ['courseid' => $this->course->id, 'since' => $origin];
        $bucket = "FLOOR((l.timecreated - {$origin}) / 604800)";
        $rs = $DB->get_recordset_sql("SELECT l.userid, {$bucket} AS wk, COUNT(1) AS cnt
                                        FROM {logstore_standard_log} l
                                       WHERE l.courseid = :courseid
                                         AND l.timecreated >= :since
                                         AND l.userid $usql
                                    GROUP BY l.userid, {$bucket}", $params);
        foreach ($rs as $row) {
            $wk = (int) $row->wk;
            if ($wk < 0 || $wk >= self::WEEKS) {
                continue;
            }
            $all[$wk] += (int) $row->cnt;
            if ((int) $row->userid === $uid) {
                $me[$wk] += (int) $row->cnt;
            }
        }
        $rs->close();
        $nb = max(1, count($students));
        $avg = array_map(fn($v) => round($v / $nb, 1), $all);

        $title = get_string('sd_chart_weeks', 'report_coursedash');
        return [
            'title'   => $title,
            'hasdata' => array_sum($all) > 0,
            'height'  => 260,
            'spec'    => json_encode([
                'labels'   => $labels,
                'datasets' => [
                    ['label' => get_string('sd_me', 'report_coursedash'), 'data' => $me, 'color' => self::C_ENGAGE],
                    ['label' => get_string('sd_classavg_series', 'report_coursedash'), 'data' => $avg, 'color' => self::C_CLASS],
                ],
            ]),
        ];
    }

    /**
     * 3. My assignments: to do (nearest due date first), missing, submitted.
     *
     * @return array|null null when the course has no assignment visible to the student
     */
    protected function section_assignments(): ?array {
        global $DB;
        $uid = (int) $this->user->id;
        $cms = [];
        foreach (get_fast_modinfo($this->course, $uid)->get_instances_of('assign') as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress) {
                $cms[$cm->instance] = $cm;
            }
        }
        if (!$cms) {
            return null;
        }
        $s = $this->section('assignments', 'file-alt', self::C_ASSIGN);
        $assigns = $DB->get_records_list('assign', 'id', array_keys($cms), '', 'id, duedate');
        [$asql, $params] = $DB->get_in_or_equal(array_keys($cms), SQL_PARAMS_NAMED, 'cda');
        $params['userid'] = $uid;
        $subs = $DB->get_records_select_menu('assign_submission',
            "assignment $asql AND userid = :userid AND latest = 1 AND status = 'submitted'", $params, '', 'assignment, timemodified');
        $ext = $DB->get_records_select_menu('assign_user_flags',
            "assignment $asql AND userid = :userid AND extensionduedate > 0", $params, '', 'assignment, extensionduedate');

        $now = time();
        $items = [];
        $count = ['ontime' => 0, 'late' => 0, 'missing' => 0, 'todo' => 0];
        $fmt = get_string('strftimedatetimeshort', 'langconfig');
        foreach ($cms as $instance => $cm) {
            if (!isset($assigns[$instance])) {
                continue;
            }
            $due = (int) $assigns[$instance]->duedate;
            if ($due && isset($ext[$instance])) {
                $due = max($due, (int) $ext[$instance]);
            }
            if (isset($subs[$instance])) {
                $state = ($due && $subs[$instance] > $due) ? 'late' : 'ontime';
                $sort = 3;
            } else if ($due && $due < $now) {
                $state = 'missing';
                $sort = 1;
            } else {
                $state = 'todo';
                $sort = 2;
            }
            $count[$state]++;
            $items[] = [
                'name'   => $cm->get_formatted_name(),
                'url'    => $cm->url ? $cm->url->out(false) : '',
                'state'  => $state,
                'label'  => get_string('sd_assign_' . $state, 'report_coursedash'),
                'due'    => $due ? get_string('sd_due', 'report_coursedash', userdate($due, $fmt)) : '',
                'soon'   => $state === 'todo' && $due && $due - $now < 3 * DAYSECS,
                'sort'   => [$sort, $due ?: PHP_INT_MAX],
            ];
        }
        usort($items, fn($a, $b) => $a['sort'] <=> $b['sort']);
        $s['items'] = array_map(function($i) {
            unset($i['sort']);
            return $i;
        }, $items);
        $total = count($items);
        $s['kpis'] = [
            $this->kpi('sd_kpi_submitted', $count['ontime'] + $count['late'], self::C_ASSIGN, 'check',
                get_string('sd_of', 'report_coursedash', $total)),
            $this->kpi('sd_kpi_todo', $count['todo'], '#0b7fa8', 'hourglass-half'),
            $this->kpi('sd_kpi_missing', $count['missing'], '#d4141c', 'exclamation-triangle'),
        ];
        return $s;
    }

    /**
     * My rewards (latest first).
     *
     * @param \renderer_base $output
     * @return array
     */
    protected function rewards(\renderer_base $output): array {
        global $DB;
        $records = $DB->get_records(rewards::TABLE, ['courseid' => $this->course->id, 'userid' => $this->user->id],
            'timecreated DESC');
        $items = [];
        foreach (array_slice($records, 0, 6) as $r) {
            $items[] = [
                'title'   => $r->title,
                'image'   => rewards::image_url($r),
                'date'    => userdate($r->timecreated, get_string('strftimedate', 'langconfig')),
                'auto'    => rewards::is_auto($r),
                'message' => $r->message,
            ];
        }
        return [
            'count'    => count($records),
            'items'    => $items,
            'hasitems' => !empty($items),
            'more'     => count($records) > count($items),
            'url'      => $this->staffview ? '' : (new \moodle_url('/report/coursedash/rewards.php',
                ['id' => $this->course->id]))->out(false),
        ];
    }

    /**
     * Finds a tile by its label string key.
     *
     * @param array $tiles
     * @param string $key
     * @return array|null
     */
    protected function find_tile(array $tiles, string $key): ?array {
        $label = get_string($key, 'report_coursedash');
        foreach ($tiles as $t) {
            if ($t['label'] === $label) {
                return $t;
            }
        }
        return null;
    }

    /**
     * Ranking shaped as a podium (2nd, 1st, 3rd), then the next places and the student's own line.
     *
     * @param array $ranking from student_ranking::build()
     * @return array
     */
    protected function podium(array $ranking): array {
        $items = $ranking['items'] ?? [];
        $top = array_slice($items, 0, 3);
        $podium = [];
        foreach ([1, 0, 2] as $i) {
            if (isset($top[$i])) {
                $podium[] = $top[$i] + ['step' => $i + 1];
            }
        }
        $ranking['podium'] = $podium;
        $ranking['haspodium'] = !empty($podium);
        $ranking['others'] = array_slice($items, 3);
        $ranking['hasothers'] = !empty($ranking['others']);
        $ranking['meline'] = !empty($ranking['hasmeitem']) ? $ranking['meitem']['items'][0] : null;
        return $ranking;
    }

    /**
     * Badges still to earn in this course (automatic rules), shown greyed out next to the rewards earned.
     *
     * @return array list of ['title', 'image', 'hint']
     */
    protected function goals(): array {
        global $OUTPUT;
        $cfg = auto_rewards::get_rules((int) $this->course->id);
        $uid = (int) $this->user->id;
        $cid = (int) $this->course->id;
        $goals = [];
        foreach ($cfg['milestones'] as $m) {
            if (!rewards::has_rule($cid, $uid, 'milestone:' . $m)) {
                $goals[] = [
                    'title' => get_string($m >= 100 ? 'auto_milestone_full' : 'auto_milestone_title', 'report_coursedash',
                        (object) ['pct' => $m]),
                    'image' => $OUTPUT->image_url('milestone', 'report_coursedash')->out(false),
                    'hint'  => get_string('sd_goal_milestone', 'report_coursedash', $m),
                ];
            }
        }
        if ($cfg['coursecompleted'] && !rewards::has_rule($cid, $uid, 'coursecompleted')) {
            $goals[] = [
                'title' => get_string('auto_coursecompleted_title', 'report_coursedash'),
                'image' => $OUTPUT->image_url('graduation', 'report_coursedash')->out(false),
                'hint'  => get_string('sd_goal_course', 'report_coursedash'),
            ];
        }
        if ($cfg['podium']) {
            $goals[] = [
                'title' => get_string('sd_goal_podium_title', 'report_coursedash'),
                'image' => $OUTPUT->image_url('medal-gold', 'report_coursedash')->out(false),
                'hint'  => get_string('sd_goal_podium_' . $cfg['podiumfreq'], 'report_coursedash', $cfg['podiumsize']),
            ];
        }
        return $goals;
    }

    /**
     * Automatic rewards of the course, explained to the students.
     *
     * @return array list of ['text']
     */
    protected function rules_for_students(): array {
        $cfg = auto_rewards::get_rules((int) $this->course->id);
        $rules = [];
        if ($cfg['podium']) {
            $rules[] = ['text' => get_string('sd_rule_podium_' . $cfg['podiumfreq'], 'report_coursedash', $cfg['podiumsize'])];
        }
        if ($cfg['milestones']) {
            $rules[] = ['text' => get_string('sd_rule_milestones', 'report_coursedash',
                implode(', ', array_map(fn($m) => $m . ' %', $cfg['milestones'])))];
        }
        if ($cfg['coursecompleted']) {
            $rules[] = ['text' => get_string('sd_rule_coursecompleted', 'report_coursedash')];
        }
        if ($cfg['digest']) {
            $rules[] = ['text' => get_string('sd_rule_digest', 'report_coursedash')];
        }
        return $rules;
    }

    /**
     * Indicator tile (same shape as the teacher dashboard).
     *
     * @param string $key
     * @param float|int $value
     * @param string $color
     * @param string $icon
     * @param string $suffix
     * @param int $decimals
     * @param string $help
     * @param float|null $bar
     * @return array
     */
    protected function kpi(string $key, $value, string $color, string $icon, string $suffix = '', int $decimals = 0,
            string $help = '', ?float $bar = null): array {
        $value = round((float) $value, $decimals);
        return [
            'label'    => get_string($key, 'report_coursedash'),
            'value'    => $value,
            'display'  => format_float($value, $decimals) . ($suffix ? ' ' . $suffix : ''),
            'decimals' => $decimals,
            'suffix'   => $suffix,
            'help'     => $help,
            'color'    => $color,
            'icon'     => $icon,
            'hasbar'   => $bar !== null,
            'bar'      => (int) round(max(0, min(100, (float) $bar))),
        ];
    }
}
