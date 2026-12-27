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
 * Dashboard renderable, organised in sections:
 * overview, engagement, progress, assignments, results, rankings, students to follow, details.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\output;

use report_coursedash\local\data_provider;
use report_coursedash\local\gender_guesser;
use report_coursedash\local\rewards;

/**
 * Course dashboard.
 */
class dashboard implements \renderable, \templatable {

    /** Section colours. */
    const C_OVERVIEW  = '#1f4e9a';
    const C_ENGAGE    = '#0e8a7e';
    const C_PROGRESS  = '#6d3fd1';
    const C_ASSIGN    = '#e8890c';
    const C_RESULTS   = '#c2185b';
    const C_RANKING   = '#c58b00';
    const C_ATTENTION = '#d4141c';
    const C_DETAIL    = '#1f3864';
    const C_GRADING   = '#0b7fa8';

    /** Meaning colours. */
    const C_OK      = '#16a34a';
    const C_LATE    = '#f97316';
    const C_MISSING = '#ef4444';
    const C_PENDING = '#94a3b8';
    const C_GIRL    = '#ec4899';
    const C_BOY     = '#3b82f6';

    /** @var data_provider */
    protected $provider;
    /** @var \stdClass */
    protected $course;
    /** @var int */
    protected $groupid;
    /** @var \DateTime first day of the period */
    protected $fromdate;
    /** @var \DateTime last day of the period (included) */
    protected $todate;
    /** @var string day, week or month */
    protected $bucket;
    /** @var int */
    protected $now;
    /** @var array|null */
    protected $metrics = null;
    /** @var array */
    protected $completion;
    /** @var array */
    protected $assign;
    /** @var int */
    protected $inactivitydays;
    /** @var int */
    protected $threshold;
    /** @var int */
    protected $nbresources = 0;
    /** @var bool */
    protected $genderenabled = false;
    /** @var string '', profile, guess or mixed */
    protected $gendersource = '';
    /** @var array rewards of the ranked students */
    protected $rewards = [];
    /** @var bool can the user give rewards? */
    protected $canreward = false;
    /** @var string 7, 30, 90, all or custom */
    protected $period;
    /** @var string suggested reward title for the list being built */
    protected $rewardtitle = '';

    /**
     * Constructor.
     *
     * @param data_provider $provider
     * @param \stdClass $course
     * @param int $groupid
     * @param string $period 7, 30, 90, all or custom
     * @param \DateTime $fromdate first day of the period
     * @param \DateTime $todate last day of the period (included)
     * @param string $bucket day, week or month
     */
    public function __construct(data_provider $provider, \stdClass $course, int $groupid,
            string $period, \DateTime $fromdate, \DateTime $todate, string $bucket) {
        $this->provider = $provider;
        $this->course   = $course;
        $this->groupid  = $groupid;
        $this->period   = $period;
        $this->fromdate = $fromdate;
        $this->todate   = $todate;
        $this->bucket   = $bucket;
        $this->now      = time();
        $this->inactivitydays = max(1, (int) (get_config('report_coursedash', 'inactivitydays') ?: 7));
        $this->threshold      = max(0, (int) (get_config('report_coursedash', 'completionthreshold') ?: 30));
    }

    // ---------------------------------------------------------------------------------------------
    // Metrics.
    // ---------------------------------------------------------------------------------------------

    /**
     * Computes the metrics of every student (once).
     *
     * @return array userid => stdClass
     */
    protected function get_metrics(): array {
        if ($this->metrics !== null) {
            return $this->metrics;
        }

        $students = $this->provider->get_students();
        $logs     = $this->provider->get_log_stats_per_user();
        $grades   = $this->provider->get_grade_percentages();
        $this->completion  = $this->provider->get_completion_data();
        $this->assign      = $this->provider->get_assignment_data();
        $this->nbresources = count($this->provider->get_resource_views());
        $nbassigns = count($this->assign['assigns']);

        $this->metrics = [];
        foreach ($students as $uid => $user) {
            $m = new \stdClass();
            $m->user       = $user;
            $m->fullname   = fullname($user);
            $m->lastaccess = (int) ($user->timeaccess ?? 0);
            $m->views      = isset($logs[$uid]) ? (int) $logs[$uid]->views : 0;
            $m->actions    = isset($logs[$uid]) ? (int) $logs[$uid]->actions : 0;
            $m->resources  = isset($logs[$uid]) ? (int) $logs[$uid]->resources : 0;

            $done = (int) ($this->completion['peruser'][$uid] ?? 0);
            $m->completionpct = $this->completion['total'] ? (int) round($done / $this->completion['total'] * 100) : null;
            $m->coursecompleted = isset($this->completion['coursecompleted'][$uid]);

            $a = $this->assign['peruser'][$uid];
            $m->submitted = $a['submitted'];
            $m->late      = $a['late'];
            $m->missing   = $a['missing'];
            $m->nbassigns = $nbassigns;
            $m->grade     = $grades[$uid] ?? null;
            $m->gender    = null;

            // Status over the selected period.
            if (!$m->lastaccess) {
                $m->status = 'never';
            } else if ($this->provider->is_log_enabled()) {
                $m->status = ($m->views + $m->actions) > 0 ? 'active' : 'inactive';
            } else {
                $m->status = ($m->lastaccess >= $this->provider->get_period_start()) ? 'active' : 'inactive';
            }

            // Alerts are about today, whatever the period.
            $m->inactivenow = $m->lastaccess && ($this->now - $m->lastaccess > $this->inactivitydays * DAYSECS);
            $m->risks = [];
            if (!$m->lastaccess) {
                $m->risks[] = get_string('risk_never', 'report_coursedash');
            } else if ($m->inactivenow) {
                $m->risks[] = get_string('risk_inactive', 'report_coursedash', $this->inactivitydays);
            }
            if ($m->completionpct !== null && $m->completionpct < $this->threshold) {
                $m->risks[] = get_string('risk_lowcompletion', 'report_coursedash', $this->threshold);
            }
            if ($m->missing > 0) {
                $m->risks[] = get_string('risk_missing', 'report_coursedash', $m->missing);
            }
            $this->metrics[$uid] = $m;
        }

        $this->assign_genders($this->metrics);
        return $this->metrics;
    }

    /**
     * Girl / boy for every student: profile field first, then first-name estimate.
     * Used for aggregated statistics only, never displayed per student.
     *
     * @param array $metrics
     */
    protected function assign_genders(array $metrics): void {
        $shortname = (string) get_config('report_coursedash', 'genderfield');
        $guess = (bool) get_config('report_coursedash', 'genderguess');
        $this->genderenabled = $shortname !== '' || $guess;
        if (!$this->genderenabled) {
            return;
        }
        $values = [];
        if ($shortname !== '' && $this->provider->get_profile_field_name($shortname) !== null) {
            $values = $this->provider->get_profile_values($shortname);
        }
        $guesser = $guess ? new gender_guesser(
            (string) get_config('report_coursedash', 'girlnames'),
            (string) get_config('report_coursedash', 'boynames')) : null;

        $fromprofile = 0;
        $fromguess = 0;
        foreach ($metrics as $uid => $m) {
            $g = isset($values[$uid]) ? gender_guesser::from_profile_value((string) $values[$uid]) : null;
            if ($g) {
                $fromprofile++;
            } else if ($guesser) {
                $g = $guesser->guess((string) $m->user->firstname);
                $fromguess += $g ? 1 : 0;
            }
            $m->gender = $g;
        }
        $this->gendersource = ($fromprofile && $fromguess) ? 'mixed'
            : ($fromprofile ? 'profile' : ($fromguess ? 'guess' : ''));
    }

    // ---------------------------------------------------------------------------------------------
    // Template.
    // ---------------------------------------------------------------------------------------------

    /**
     * Greeting of the logged-in user with today's date, shown in the header banner.
     *
     * Works for any number of teachers: it always uses the first name of the user viewing the report.
     *
     * @return string
     */
    protected function greeting(): string {
        global $USER;
        $today = new \DateTime('now', \core_date::get_user_timezone_object());
        return get_string('hero_greeting', 'report_coursedash', (object) [
            'name' => \core_text::strtotitle(trim($USER->firstname)),
            'date' => $today->format('j/n/Y'),
        ]);
    }

    /**
     * Names of the course teachers, shown above the banner title.
     *
     * Uses the course contacts (Site administration > Appearance > Courses > Course contacts,
     * "Teacher" role by default), so it follows the platform setting and Moodle's own cache.
     *
     * @return string Empty string when the course has no contact.
     */
    protected function teachers_label(): string {
        $names = [];
        try {
            $element = new \core_course_list_element($this->course);
            foreach ($element->get_course_contacts() as $contact) {
                $name = trim($contact['username'] ?? '');
                if ($name !== '' && !in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        } catch (\Throwable $e) {
            debugging('report_coursedash: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        if (!$names) {
            return '';
        }
        return get_string(count($names) > 1 ? 'hero_teachers' : 'hero_teacher', 'report_coursedash',
            implode(', ', $names));
    }

    /**
     * Data for the mustache template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $metrics = $this->get_metrics();
        $greeting = $this->greeting();

        $data = [
            'groupmenu'      => groups_print_course_menu($this->course, $this->url(), true),
            'filters'        => $this->filters(),
            'downloadform'   => [
                'action'  => (new \moodle_url('/report/coursedash/index.php'))->out(false),
                'params'  => array_map(fn($k, $v) => ['name' => $k, 'value' => $v],
                                 array_keys($this->params() + ['group' => $this->groupid]),
                                 $this->params() + ['group' => $this->groupid]),
                'formats' => $this->download_formats(),
            ],
            'hero'           => [
                'title'       => get_string('hero_title', 'report_coursedash'),
                'teachers'    => $this->teachers_label(),
                'course'      => format_string($this->course->fullname, true,
                                     ['context' => \context_course::instance($this->course->id)]),
                'period'      => $this->period_label(),
                'greeting'    => $greeting,
                'hasstudents' => !empty($metrics),
                'students'    => get_string('hero_students', 'report_coursedash', count($metrics)),
                'group'       => $this->groupid ? format_string(groups_get_group_name($this->groupid)) : '',
            ],
            'print'          => [
                'course'  => format_string($this->course->fullname, true, ['context' => \context_course::instance($this->course->id)]),
                'period'  => $this->period_label(),
                'printed' => get_string('print_printed', 'report_coursedash',
                                 userdate($this->now, get_string('strftimedatetime', 'langconfig'))),
            ],
            'warnings'       => [],
            'hasstudents'    => !empty($metrics),
        ];
        if (!$this->provider->is_log_enabled()) {
            $data['warnings'][] = ['message' => get_string('nologstore', 'report_coursedash')];
        }
        if (!$metrics) {
            return $data;
        }

        $data['overview']   = $this->section_overview($output, $metrics);
        $data['engagement'] = $this->section_engagement($output, $metrics);
        if ($s = $this->section_progress($metrics)) {
            $data['progress'] = $s;
        }
        if ($s = $this->section_assignments()) {
            $data['assignments'] = $s;
        }
        if ($s = $this->section_results($metrics)) {
            $data['results'] = $s;
        }
        $data['rankings']  = $this->section_rankings($output, $metrics);
        if ($s = $this->section_grading($metrics)) {
            $data['grading'] = $s;
            $data['hero']['tograde'] = $s['total'] ? get_string('hero_tograde', 'report_coursedash', $s['total']) : '';
        }
        $data['attention'] = $this->section_attention($output, $metrics);
        $data['details']   = $this->section_details($output, $metrics);

        // Number the sections in display order, as in a printed report.
        $data['nav'] = [];
        $number = 0;
        foreach (['overview', 'engagement', 'progress', 'assignments', 'results', 'rankings', 'grading',
                  'attention', 'details'] as $key) {
            if (empty($data[$key])) {
                continue;
            }
            $data[$key]['number'] = ++$number;
            $data['nav'][] = [
                'id' => $data[$key]['id'], 'title' => $data[$key]['title'], 'icon' => $data[$key]['icon'],
                'color' => $data[$key]['color'], 'badge' => $data[$key]['badge'] ?? '', 'number' => $number,
            ];
        }

        if (!$this->completion['enabled']) {
            $data['warnings'][] = ['message' => get_string('nocompletion', 'report_coursedash')];
        }
        return $data;
    }

    /**
     * Common section header.
     *
     * @param string $id
     * @param string $icon FontAwesome name without "fa-"
     * @param string $color
     * @param string $desc
     * @return array
     */
    protected function section(string $id, string $icon, string $color, string $desc = ''): array {
        return [
            'id'    => 'cd-' . $id,
            'title' => get_string('section_' . $id, 'report_coursedash'),
            'desc'  => $desc !== '' ? $desc : get_string('section_' . $id . '_desc', 'report_coursedash'),
            'icon'  => $icon,
            'color' => $color,
        ];
    }

    /**
     * 1. Overview: who are the students?
     *
     * @param \renderer_base $output
     * @param array $metrics
     * @return array
     */
    protected function section_overview(\renderer_base $output, array $metrics): array {
        $nb = count($metrics);
        $s = $this->section('overview', 'users', self::C_OVERVIEW);
        $s['kpis'] = [
            $this->kpi('kpi_students', $nb, self::C_OVERVIEW, 'users'),
            $this->kpi('kpi_resources', $this->nbresources, self::C_ENGAGE, 'book', '', 0, $this->types_breakdown()),
        ];
        if ($this->completion['enabled']) {
            $s['kpis'][] = $this->kpi('kpi_trackedactivities', $this->completion['total'], self::C_PROGRESS, 'check-square',
                '', 0, get_string('kpi_trackedactivities_help', 'report_coursedash'));
        }

        if ($this->genderenabled) {
            $girls = array_filter($metrics, fn($m) => $m->gender === gender_guesser::GIRL);
            $boys  = array_filter($metrics, fn($m) => $m->gender === gender_guesser::BOY);
            $unknown = $nb - count($girls) - count($boys);
            $s['gender'] = [
                'hasdata'    => count($girls) + count($boys) > 0,
                'girls'      => count($girls),
                'girlspct'   => round(count($girls) / $nb * 100),
                'boys'       => count($boys),
                'boyspct'    => round(count($boys) / $nb * 100),
                'unknown'    => $unknown,
                'unknownpct' => round($unknown / $nb * 100),
                'hasunknown' => $unknown > 0,
                'source'     => $this->gendersource ? get_string('gendersource_' . $this->gendersource, 'report_coursedash') : '',
                'girlcolor'  => self::C_GIRL,
                'boycolor'   => self::C_BOY,
                'rows'       => array_values(array_filter([
                    $girls ? $this->compare_row(get_string('girls', 'report_coursedash'), self::C_GIRL, $girls) : null,
                    $boys ? $this->compare_row(get_string('boys', 'report_coursedash'), self::C_BOY, $boys) : null,
                ])),
            ];
        }
        return $s;
    }

    /**
     * "Including 3 files, 2 quizzes, 1 forum".
     *
     * @return string
     */
    protected function types_breakdown(): string {
        $counts = [];
        foreach ($this->provider->get_resource_views() as $r) {
            $counts[$r['modname']] = ($counts[$r['modname']] ?? 0) + 1;
        }
        if (!$counts) {
            return '';
        }
        arsort($counts);
        $parts = [];
        foreach ($counts as $modname => $n) {
            $key = $n > 1 ? 'modulenameplural' : 'modulename';
            $name = get_string_manager()->string_exists($key, $modname) ? get_string($key, $modname) : $modname;
            $parts[] = $n . ' ' . \core_text::strtolower($name);
        }
        return get_string('kpi_resources_help', 'report_coursedash', implode(', ', $parts));
    }

    /**
     * Comparison line for one population.
     *
     * @param string $label
     * @param string $color
     * @param array $list metrics
     * @return array
     */
    protected function compare_row(string $label, string $color, array $list): array {
        $n = count($list);
        $active = count(array_filter($list, fn($m) => $m->status === 'active'));
        $completions = $this->values($list, 'completionpct');
        $grades = $this->values($list, 'grade');
        $submitted = array_sum(array_column(array_map(fn($m) => (array) $m, $list), 'submitted'));
        $missing = array_sum(array_column(array_map(fn($m) => (array) $m, $list), 'missing'));
        return [
            'label'      => $label,
            'color'      => $color,
            'count'      => $n,
            'active'     => round($active / $n * 100) . ' %',
            'completion' => $completions ? round(self::mean($completions)) . ' %' : '–',
            'submission' => ($submitted + $missing) ? round($submitted / ($submitted + $missing) * 100) . ' %' : '–',
            'grade'      => $grades ? format_float(self::mean($grades), 1) . ' %' : '–',
        ];
    }

    /**
     * 2. Engagement: are they coming, what do they open, when?
     *
     * @param \renderer_base $output
     * @param array $metrics
     * @return array
     */
    protected function section_engagement(\renderer_base $output, array $metrics): array {
        $nb = count($metrics);
        $s = $this->section('engagement', 'bolt', self::C_ENGAGE,
            get_string('section_engagement_desc', 'report_coursedash', $this->period_label()));

        $counts = ['active' => 0, 'inactive' => 0, 'never' => 0];
        foreach ($metrics as $m) {
            $counts[$m->status]++;
        }
        $colors = ['active' => self::C_OK, 'inactive' => self::C_LATE, 'never' => self::C_MISSING];
        $s['segments'] = [];
        foreach ($counts as $key => $count) {
            $s['segments'][] = [
                'label' => get_string('status_' . $key, 'report_coursedash'),
                'count' => $count,
                'pct'   => round($count / $nb * 100, 1),
                'pctround' => round($count / $nb * 100),
                'color' => $colors[$key],
                'show'  => $count > 0,
            ];
        }

        $s['timeline'] = $this->chart_active_students($nb);

        $resources = $this->values($metrics, 'resources');
        $s['kpis'] = [
            $this->kpi('kpi_avgviews', self::mean($this->values($metrics, 'views')), self::C_ENGAGE, 'eye', '', 1),
            $this->kpi('kpi_medianresources', self::median($resources), self::C_ENGAGE, 'book-open', '', 0,
                get_string('kpi_medianresources_help', 'report_coursedash', $this->nbresources),
                $this->nbresources ? self::median($resources) / $this->nbresources * 100 : null),
            $this->kpi('kpi_avgactions', self::mean($this->values($metrics, 'actions')), self::C_PROGRESS, 'pen', '', 1),
        ];

        $s['heatmap'] = $this->build_heatmap();

        $all = $this->provider->get_resource_views();
        $top = array_slice(array_filter($all, fn($r) => $r['viewers'] > 0), 0, 10);
        $s['resources'] = $this->chart(get_string('chart_resources', 'report_coursedash'),
            array_map(fn($r) => shorten_text($r['name'], 45), $top),
            [['label' => get_string('series_viewers', 'report_coursedash'), 'data' => array_column($top, 'pct'),
              'color' => self::C_ENGAGE]],
            ['horizontal' => true, 'percent' => true], !empty($top));
        $unviewed = array_values(array_filter($all, fn($r) => $r['viewers'] === 0));
        $s['unviewed'] = [
            'hasitems' => !empty($unviewed),
            'count'    => count($unviewed),
            'items'    => array_slice($unviewed, 0, 10),
            'more'     => max(0, count($unviewed) - 10),
        ];
        return $s;
    }

    /**
     * Number of different students active per day, week or month.
     *
     * @param int $nb number of students
     * @return array
     */
    protected function chart_active_students(int $nb): array {
        $tz = \core_date::get_user_timezone_object();
        $formats = ['day' => ['Y-m-d', 'd/m'], 'week' => ['o-W', 'd/m'], 'month' => ['Y-m', 'm/Y']];
        [$keyformat, $labelformat] = $formats[$this->bucket];

        $cursor = clone $this->fromdate;
        if ($this->bucket === 'week') {
            $cursor->modify('monday this week');
        } else if ($this->bucket === 'month') {
            $cursor->modify('first day of this month');
        }
        $labels = [];
        $users = [];
        while ($cursor <= $this->todate) {
            $key = $cursor->format($keyformat);
            $labels[$key] = $cursor->format($labelformat);
            $users[$key] = [];
            $cursor->modify(['day' => '+1 day', 'week' => '+1 week', 'month' => '+1 month'][$this->bucket]);
        }
        foreach ($this->provider->get_hourly_activity() as [$time, $userid]) {
            $date = new \DateTime('@' . $time);
            $date->setTimezone($tz);
            $key = $date->format($keyformat);
            if (isset($users[$key])) {
                $users[$key][$userid] = true;
            }
        }
        $counts = array_map('count', $users);
        return $this->chart(get_string('chart_active_' . $this->bucket, 'report_coursedash'),
            array_values($labels),
            [['label' => get_string('series_activestudents', 'report_coursedash'), 'data' => array_values($counts),
              'color' => self::C_ENGAGE]],
            ['integer' => true, 'max' => $nb], array_sum($counts) > 0);
    }

    /**
     * 3. Progress: activity completion.
     *
     * @param array $metrics
     * @return array|null
     */
    protected function section_progress(array $metrics): ?array {
        if (!$this->completion['enabled'] || !$this->completion['total']) {
            return null;
        }
        $nb = count($metrics);
        $values = $this->values($metrics, 'completionpct');
        $done = count(array_filter($metrics, fn($m) => $m->coursecompleted));
        $below = count(array_filter($values, fn($v) => $v < $this->threshold));

        $s = $this->section('progress', 'tasks', self::C_PROGRESS);
        $s['kpis'] = [
            $this->kpi('kpi_completion', self::mean($values), self::C_PROGRESS, 'chart-pie', '%', 0, '', self::mean($values)),
            $this->kpi('kpi_mediancompletion', self::median($values), self::C_PROGRESS, 'balance-scale', '%', 0,
                get_string('kpi_median_help', 'report_coursedash'), self::median($values)),
            $this->kpi('kpi_coursecompleted', $done, self::C_OK, 'flag-checkered', '', 0,
                get_string('kpi_ofstudents', 'report_coursedash', round($done / $nb * 100)), $done / $nb * 100),
            $this->kpi('kpi_lowcompletion', $below, self::C_MISSING, 'arrow-down', '', 0,
                get_string('kpi_lowcompletion_help', 'report_coursedash', $this->threshold), $below / $nb * 100),
        ];

        $buckets = array_fill(0, 5, 0);
        foreach ($values as $v) {
            $buckets[min(4, intdiv((int) $v, 20))]++;
        }
        $s['chart'] = $this->chart(get_string('chart_completion', 'report_coursedash'),
            ['0–19 %', '20–39 %', '40–59 %', '60–79 %', '80–100 %'],
            [['label' => get_string('series_students', 'report_coursedash'), 'data' => $buckets,
              'colors' => [self::C_MISSING, self::C_LATE, '#eab308', '#4ade80', self::C_OK]]],
            ['integer' => true], true);
        return $s;
    }

    /**
     * 4. Assignments.
     *
     * @return array|null
     */
    protected function section_assignments(): ?array {
        $assigns = $this->assign['assigns'];
        if (!$assigns) {
            return null;
        }
        $ontime  = array_sum(array_column($assigns, 'ontime'));
        $late    = array_sum(array_column($assigns, 'late'));
        $missing = array_sum(array_column($assigns, 'missing'));
        $submitted = $ontime + $late;

        $s = $this->section('assignments', 'file-upload', self::C_ASSIGN);
        $s['badge'] = $missing ?: '';
        $rate = ($submitted + $missing) ? $submitted / ($submitted + $missing) * 100 : 0;
        $s['kpis'] = [
            $this->kpi('kpi_submissionrate', $rate, self::C_ASSIGN, 'inbox', '%', 0,
                get_string('kpi_submissionrate_help', 'report_coursedash'), $rate),
            $this->kpi('kpi_ontime', $submitted ? $ontime / $submitted * 100 : 0, self::C_OK, 'clock', '%', 0,
                get_string('kpi_ontime_help', 'report_coursedash'), $submitted ? $ontime / $submitted * 100 : 0),
            $this->kpi('kpi_late', $late, self::C_LATE, 'hourglass-half'),
            $this->kpi('kpi_missing', $missing, self::C_MISSING, 'times-circle'),
        ];
        $series = [];
        foreach (['ontime' => self::C_OK, 'late' => self::C_LATE, 'missing' => self::C_MISSING,
                  'pending' => self::C_PENDING] as $key => $color) {
            $series[] = ['label' => get_string('series_' . $key, 'report_coursedash'),
                         'data' => array_column($assigns, $key), 'color' => $color];
        }
        $s['chart'] = $this->chart(get_string('chart_assign', 'report_coursedash'),
            array_map(fn($a) => shorten_text($a['name'], 40), $assigns), $series,
            ['horizontal' => true, 'stacked' => true, 'integer' => true], true);
        $s['links'] = array_map(fn($a) => ['name' => $a['name'], 'url' => $a['url']->out(false),
            'missing' => $a['missing']], $assigns);
        return $s;
    }

    /**
     * 5. Results: course total.
     *
     * @param array $metrics
     * @return array|null
     */
    protected function section_results(array $metrics): ?array {
        $grades = $this->values($metrics, 'grade');
        if (!$grades) {
            return null;
        }
        $pass = $this->provider->get_course_pass_percentage();
        $passed = count(array_filter($grades, fn($g) => $g >= $pass));

        $s = $this->section('results', 'graduation-cap', self::C_RESULTS,
            get_string('section_results_desc', 'report_coursedash', format_float($pass, 0)));
        $s['kpis'] = [
            $this->kpi('kpi_avggrade', self::mean($grades), self::C_RESULTS, 'star-half-alt', '%', 1, '', self::mean($grades)),
            $this->kpi('kpi_mediangrade', self::median($grades), self::C_RESULTS, 'balance-scale', '%', 1,
                get_string('kpi_median_help', 'report_coursedash'), self::median($grades)),
            $this->kpi('kpi_stddev', self::stddev($grades), self::C_DETAIL, 'arrows-alt-h', '', 1,
                get_string('kpi_stddev_help', 'report_coursedash')),
            $this->kpi('kpi_passrate', $passed / count($grades) * 100, self::C_OK, 'check-circle', '%', 0,
                get_string('kpi_passrate_help', 'report_coursedash',
                    (object) ['n' => $passed, 'total' => count($grades)]), $passed / count($grades) * 100),
        ];

        $buckets = array_fill(0, 10, 0);
        $colors = [];
        $labels = [];
        foreach ($grades as $g) {
            $buckets[min(9, (int) floor($g / 10))]++;
        }
        for ($i = 0; $i < 10; $i++) {
            $labels[] = ($i * 10) . '–' . ($i === 9 ? 100 : $i * 10 + 9);
            $colors[] = ($i * 10 + 10 <= $pass) ? self::C_MISSING : self::C_RESULTS;
        }
        $s['chart'] = $this->chart(get_string('chart_grades', 'report_coursedash'), $labels,
            [['label' => get_string('series_students', 'report_coursedash'), 'data' => $buckets, 'colors' => $colors]],
            ['integer' => true], true);
        return $s;
    }

    /**
     * 6. Rankings, with rewards.
     *
     * @param \renderer_base $output
     * @param array $metrics
     * @return array
     */
    protected function section_rankings(\renderer_base $output, array $metrics): array {
        $s = $this->section('rankings', 'trophy', self::C_RANKING);

        $active = array_filter($metrics, fn($m) => $m->resources > 0 || $m->actions > 0 || $m->views > 0);
        usort($active, fn($a, $b) => [$b->resources, $b->actions, $b->views] <=> [$a->resources, $a->actions, $a->views]);
        $active = array_slice($active, 0, 5);

        $graded = array_filter($metrics, fn($m) => $m->grade !== null);
        usort($graded, fn($a, $b) => $b->grade <=> $a->grade);
        $graded = array_slice($graded, 0, 5);

        $userids = array_unique(array_merge(
            array_map(fn($m) => (int) $m->user->id, $active),
            array_map(fn($m) => (int) $m->user->id, $graded)));
        $this->rewards = rewards::get_for_users($this->course->id, $userids);
        $this->canreward = has_capability('report/coursedash:reward', \context_course::instance($this->course->id));
        $this->rewardtitle = get_string('reward_title_active', 'report_coursedash');

        $s['topactive'] = ['items' => []];
        foreach ($active as $i => $m) {
            $s['topactive']['items'][] = $this->rank_item($output, $m, $i + 1,
                get_string('top_resources', 'report_coursedash', (object) ['count' => $m->resources, 'total' => $this->nbresources]),
                get_string('top_detail', 'report_coursedash', (object) ['views' => $m->views, 'actions' => $m->actions]),
                $this->nbresources ? $m->resources / $this->nbresources * 100 : 0);
        }
        $this->rewardtitle = get_string('reward_title_grade', 'report_coursedash');
        $s['topgrades'] = ['items' => []];
        foreach ($graded as $i => $m) {
            $s['topgrades']['items'][] = $this->rank_item($output, $m, $i + 1,
                format_float($m->grade, 1) . ' %',
                $m->completionpct !== null ? get_string('top_completion', 'report_coursedash', $m->completionpct) : '',
                $m->grade);
        }
        $s['hastopactive'] = !empty($s['topactive']['items']);
        $s['hastopgrades'] = !empty($s['topgrades']['items']);

        $s['canreward'] = $this->canreward;
        $s['studentrankingurl'] = (new \moodle_url('/report/coursedash/ranking.php', ['id' => $this->course->id]))->out(false);
        $s['rewardsurl'] = (new \moodle_url('/report/coursedash/rewards.php', ['id' => $this->course->id]))->out(false);
        if ($this->canreward) {
            $s['autorewardsurl'] = (new \moodle_url('/report/coursedash/autorewards.php', ['id' => $this->course->id]))->out(false);
            $s['autorewardson'] = \report_coursedash\local\auto_rewards::is_active(
                \report_coursedash\local\auto_rewards::get_rules((int) $this->course->id));
        }
        $s['rewardform'] = [
            'action'       => (new \moodle_url('/report/coursedash/reward.php'))->out(false),
            'sesskey'      => sesskey(),
            'params'       => array_map(fn($k, $v) => ['name' => $k, 'value' => $v],
                                  array_keys($this->params()), $this->params()),
            'defaultimage' => rewards::default_image(),
            'maxsize'      => display_size(rewards::MAXBYTES),
        ];
        return $s;
    }

    /**
     * One ranked student, with the rewards already received.
     *
     * @param \renderer_base $output
     * @param \stdClass $m
     * @param int $rank
     * @param string $main
     * @param string $detail
     * @param float $bar
     * @return array
     */
    protected function rank_item(\renderer_base $output, \stdClass $m, int $rank, string $main, string $detail, float $bar): array {
        $uid = (int) $m->user->id;
        $earned = array_slice($this->rewards[$uid] ?? [], 0, 6);
        return [
            'rank'        => $rank,
            'podium'      => $rank <= 3,
            'userid'      => $uid,
            'fullname'    => $m->fullname,
            'picture'     => $output->user_picture($m->user, ['courseid' => $this->course->id, 'size' => 35]),
            'main'        => $main,
            'detail'      => $detail,
            'bar'         => (int) round(min(100, $bar)),
            'earned'      => $earned,
            'hasearned'   => !empty($earned),
            'canreward'   => $this->canreward,
            'rewardtitle' => $this->rewardtitle,
        ];
    }

    /**
     * "To grade": work waiting for the teacher, oldest first.
     *
     * @param array $metrics
     * @return array|null null when the course has no assignment, quiz or forum
     */
    protected function section_grading(array $metrics): ?array {
        $modinfo = get_fast_modinfo($this->course);
        $cms = [];
        foreach (['assign', 'quiz', 'forum'] as $modname) {
            foreach ($modinfo->get_instances_of($modname) as $cm) {
                $cms[$modname][$cm->instance] = $cm;
            }
        }
        if (!$cms) {
            return null;
        }
        $queue = $this->provider->get_grading_queue();
        $names = fn(array $userids) => $this->student_names($metrics, $userids);

        $items = [];
        $counts = ['assign' => 0, 'quiz' => 0, 'forum' => 0];
        foreach (['assign' => ['grade_assign', 'action_grade'], 'quiz' => ['grade_quiz', 'action_gradequiz']] as $type => $keys) {
            foreach ($queue[$type] as $instance => $users) {
                $cm = $cms[$type][$instance] ?? null;
                if (!$cm) {
                    continue;
                }
                $counts[$type] += count($users);
                $url = $type === 'assign'
                    ? new \moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading'])
                    : new \moodle_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'grading']);
                $items[] = $this->queue_item(get_string($keys[0], 'report_coursedash'), $cm->get_formatted_name(),
                    $cm->get_icon_url()->out(false), '', count($users), min($users), $names(array_keys($users)),
                    $url->out(false), get_string($keys[1], 'report_coursedash'));
            }
        }
        foreach ($queue['forum'] as $d) {
            $cm = $cms['forum'][$d->forum] ?? null;
            if (!$cm) {
                continue;
            }
            $counts['forum']++;
            $items[] = $this->queue_item(get_string('grade_forum', 'report_coursedash'), format_string($d->name),
                $cm->get_icon_url()->out(false), $cm->get_formatted_name(), 1, (int) $d->created,
                $names([(int) $d->userid]),
                (new \moodle_url('/mod/forum/discuss.php', ['d' => $d->id]))->out(false),
                get_string('action_reply', 'report_coursedash'));
        }
        usort($items, fn($a, $b) => $a['oldest'] <=> $b['oldest']);

        $total = array_sum($counts);
        $s = $this->section('grading', 'clipboard-check', self::C_GRADING);
        $s['total'] = $total;
        $s['badge'] = $total ?: '';
        $oldest = $items ? (int) floor(($this->now - $items[0]['oldest']) / DAYSECS) : 0;
        $s['kpis'] = [];
        if (isset($cms['assign'])) {
            $s['kpis'][] = $this->kpi('kpi_tograde_assign', $counts['assign'], self::C_ASSIGN, 'file-upload');
        }
        if (isset($cms['quiz'])) {
            $s['kpis'][] = $this->kpi('kpi_tograde_quiz', $counts['quiz'], self::C_PROGRESS, 'question-circle');
        }
        if (isset($cms['forum'])) {
            $s['kpis'][] = $this->kpi('kpi_tograde_forum', $counts['forum'], self::C_ENGAGE, 'comments');
        }
        if ($total) {
            $s['kpis'][] = $this->kpi('kpi_oldest', $oldest, $oldest >= 7 ? self::C_MISSING : ($oldest >= 3 ? self::C_LATE : self::C_OK),
                'hourglass-half', '', 0, get_string('kpi_oldest_help', 'report_coursedash'));
        }
        $s['items'] = $items;
        $s['hasitems'] = !empty($items);
        return $s;
    }

    /**
     * One element waiting for the teacher.
     *
     * @param string $type
     * @param string $name
     * @param string $icon
     * @param string $context
     * @param int $count
     * @param int $oldest time of the oldest pending element
     * @param string $students
     * @param string $url
     * @param string $action
     * @return array
     */
    protected function queue_item(string $type, string $name, string $icon, string $context, int $count, int $oldest,
            string $students, string $url, string $action): array {
        $seconds = max(0, $this->now - $oldest);
        $days = (int) floor($seconds / DAYSECS);
        $since = $days >= 1
            ? get_string('waiting_days', 'report_coursedash', $days)
            : get_string('waiting_hours', 'report_coursedash', max(1, (int) floor($seconds / HOURSECS)));
        return [
            'type'     => $type,
            'name'     => $name,
            'icon'     => $icon,
            'context'  => $context,
            'count'    => $count,
            'oldest'   => $oldest,
            'since'    => $since,
            'urgency'  => $days >= 7 ? 'late' : ($days >= 3 ? 'warn' : 'ok'),
            'students' => $students,
            'url'      => $url,
            'action'   => $action,
        ];
    }

    /**
     * "Sara Mansouri, Youssef Amrani and 3 others".
     *
     * @param array $metrics
     * @param int[] $userids
     * @return string
     */
    protected function student_names(array $metrics, array $userids): string {
        $names = [];
        foreach ($userids as $uid) {
            if (isset($metrics[$uid])) {
                $names[] = $metrics[$uid]->fullname;
            }
        }
        if (count($names) <= 4) {
            return implode(', ', $names);
        }
        return get_string('namesandmore', 'report_coursedash',
            (object) ['names' => implode(', ', array_slice($names, 0, 3)), 'more' => count($names) - 3]);
    }

    /**
     * 7. Students to follow.
     *
     * @param \renderer_base $output
     * @param array $metrics
     * @return array
     */
    protected function section_attention(\renderer_base $output, array $metrics): array {
        $list = array_filter($metrics, fn($m) => !empty($m->risks));
        usort($list, fn($a, $b) => count($b->risks) <=> count($a->risks) ?: $a->lastaccess <=> $b->lastaccess);
        $s = $this->section('attention', 'exclamation-triangle', self::C_ATTENTION);
        $s['badge'] = count($list) ?: '';
        $s['count'] = count($list);
        $s['items'] = [];
        foreach (array_slice($list, 0, 12) as $m) {
            $s['items'][] = [
                'fullname'   => $m->fullname,
                'picture'    => $output->user_picture($m->user, ['courseid' => $this->course->id, 'size' => 35]),
                'risks'      => array_map(fn($r) => ['text' => $r], $m->risks),
                'critical'   => count($m->risks) >= 2,
                'userid'     => (int) $m->user->id,
                'messageurl' => (new \moodle_url('/message/index.php', ['id' => $m->user->id]))->out(false),
            ];
        }
        $s['hasitems'] = !empty($s['items']);
        $s['more'] = max(0, count($list) - 12);
        return $s;
    }

    /**
     * 8. Details per student.
     *
     * @param \renderer_base $output
     * @param array $metrics
     * @return array
     */
    protected function section_details(\renderer_base $output, array $metrics): array {
        $s = $this->section('details', 'table', self::C_DETAIL);
        $s['rows'] = [];
        $log = \report_coursedash\local\message_log::get_for_users($this->course->id, array_keys($metrics));
        $senders = [];
        foreach ($metrics as $m) {
            $level = count($m->risks) >= 2 ? 'alert' : (count($m->risks) === 1 ? 'watch' : 'ok');
            $s['rows'][] = [
                'fullname'        => $m->fullname,
                'picture'         => $output->user_picture($m->user, ['courseid' => $this->course->id, 'size' => 32]),
                'lastaccess'      => $m->lastaccess,
                'lastaccessstr'   => $m->lastaccess
                    ? get_string('timeago', 'report_coursedash', format_time($this->now - $m->lastaccess))
                    : get_string('never', 'report_coursedash'),
                'views'           => $m->views,
                'actions'         => $m->actions,
                'resources'       => $m->resources,
                'nbresources'     => $this->nbresources,
                'hascompletion'   => $m->completionpct !== null,
                'completionpct'   => (int) $m->completionpct,
                'coursecompleted' => $m->coursecompleted,
                'hasassigns'      => $m->nbassigns > 0,
                'submitted'       => $m->submitted,
                'nbassigns'       => $m->nbassigns,
                'late'            => $m->late,
                'missing'         => $m->missing,
                'hasgrade'        => $m->grade !== null,
                'grade'           => $m->grade !== null ? format_float($m->grade, 1) : '',
                'gradesort'       => $m->grade ?? -1,
                'status'          => $m->status,
                'risklevel'       => $level,
                'risksort'        => count($m->risks),
                'levellabel'      => get_string('level_' . $level, 'report_coursedash'),
                'risktitle'       => implode(' · ', $m->risks),
                'isinactive'      => $m->status !== 'active',
                'reporturl'       => (new \moodle_url('/report/outline/user.php',
                    ['id' => $m->user->id, 'course' => $this->course->id, 'mode' => 'complete']))->out(false),
                'messageurl'      => (new \moodle_url('/message/index.php', ['id' => $m->user->id]))->out(false),
                'studenturl'      => (new \moodle_url('/report/coursedash/student.php',
                    ['id' => $this->course->id, 'userid' => $m->user->id]))->out(false),
                'userid'          => (int) $m->user->id,
            ] + $this->message_cell($log[$m->user->id] ?? [], $senders);
        }
        $s['canmessage'] = $this->can_message();
        $s['messageform'] = [
            'action'  => (new \moodle_url('/report/coursedash/message.php'))->out(false),
            'sesskey' => sesskey(),
            'params'  => array_map(fn($k, $v) => ['name' => $k, 'value' => $v],
                             array_keys($this->params() + ['group' => $this->groupid]),
                             $this->params() + ['group' => $this->groupid]),
        ];
        return $s;
    }

    // ---------------------------------------------------------------------------------------------
    // Building blocks.
    // ---------------------------------------------------------------------------------------------

    /**
     * Download formats enabled on the site (CSV, Excel, HTML, PDF…).
     *
     * @return array
     */
    protected function download_formats(): array {
        $formats = [];
        foreach (\core_plugin_manager::instance()->get_plugins_of_type('dataformat') as $plugin) {
            if ($plugin->is_enabled()) {
                $formats[] = ['value' => $plugin->name, 'label' => get_string('dataformat', $plugin->component)];
            }
        }
        return $formats;
    }

    /**
     * "Messages" column: number of messages sent from the dashboard and their state,
     * plus the details shown in the window (as JSON, written with textContent by the script).
     *
     * @param array $messages records from message_log, most recent first
     * @param array $senders cache of sender names (userid => name)
     * @return array
     */
    protected function message_cell(array $messages, array &$senders): array {
        if (!$messages) {
            return ['hasmsg' => false, 'msgcount' => 0, 'msgstate' => '', 'msgjson' => '[]'];
        }
        $states = array_column(array_map(fn($m) => (array) $m, $messages), 'state');
        $state = in_array('failed', $states, true) ? 'failed' : (in_array('unread', $states, true) ? 'unread' : 'read');
        $items = [];
        foreach ($messages as $m) {
            if (!isset($senders[$m->senderid])) {
                $sender = $m->senderid ? \core_user::get_user($m->senderid) : null;
                $senders[$m->senderid] = $sender ? fullname($sender) : '';
            }
            $items[] = [
                'date'    => userdate($m->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                'sender'  => $senders[$m->senderid],
                'subject' => $m->subject,
                'message' => $m->message,
                'state'   => $m->state,
                'label'   => get_string('msgstate_' . $m->state, 'report_coursedash'),
            ];
        }
        return [
            'hasmsg'      => true,
            'msgcount'    => count($messages),
            'msgstate'    => $state,
            'msgstatestr' => get_string('msgstate_' . $state, 'report_coursedash'),
            'msgjson'     => json_encode($items, JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * Can the current user send messages from the dashboard?
     *
     * @return bool
     */
    protected function can_message(): bool {
        global $CFG;
        return !empty($CFG->messaging) && has_capability('moodle/site:sendmessage', \context_system::instance())
            && has_capability('report/coursedash:message', \context_course::instance($this->course->id));
    }

    /**
     * Current filter parameters.
     *
     * @return array
     */
    protected function params(): array {
        $params = ['id' => $this->course->id, 'period' => $this->period];
        if ($this->period === 'custom') {
            $params['from'] = $this->fromdate->format('Y-m-d');
            $params['to'] = $this->todate->format('Y-m-d');
        }
        return $params;
    }

    /**
     * Dashboard URL with the current filters.
     *
     * @param array $override
     * @return \moodle_url
     */
    protected function url(array $override = []): \moodle_url {
        return new \moodle_url('/report/coursedash/index.php', $override + $this->params());
    }

    /**
     * "From 20/01/2026 to 23/01/2026".
     *
     * @return string
     */
    protected function period_label(): string {
        $format = get_string('strftimedatefullshort', 'langconfig');
        return get_string('periodlabel', 'report_coursedash', (object) [
            'from' => userdate($this->fromdate->getTimestamp(), $format),
            'to'   => userdate($this->todate->getTimestamp(), $format),
        ]);
    }

    /**
     * Period menu, with custom dates shown only when chosen.
     *
     * @return array
     */
    protected function filters(): array {
        $tz = \core_date::get_user_timezone_object();
        $periods = [];
        foreach (['7' => 'period7', '30' => 'period30', '90' => 'period90', 'all' => 'periodall',
                  'custom' => 'periodcustom'] as $value => $key) {
            // PHP turns the keys '7', '30', '90' into integers: compare as strings.
            $periods[] = ['value' => (string) $value, 'label' => get_string($key, 'report_coursedash'),
                          'selected' => (string) $value === $this->period];
        }
        return [
            'action'   => (new \moodle_url('/report/coursedash/index.php'))->out(false),
            'courseid' => $this->course->id,
            'groupid'  => $this->groupid,
            'periods'  => $periods,
            'iscustom' => $this->period === 'custom',
            'from'     => $this->fromdate->format('Y-m-d'),
            'to'       => $this->todate->format('Y-m-d'),
            'today'    => (new \DateTime('today', $tz))->format('Y-m-d'),
            'label'    => $this->period_label(),
        ];
    }

    /**
     * One indicator tile (the value is animated by JavaScript).
     *
     * @param string $key
     * @param float|int $value
     * @param string $color
     * @param string $icon
     * @param string $suffix
     * @param int $decimals
     * @param string $help
     * @param float|null $bar percentage for the thin bar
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

    /**
     * Chart description, drawn by the JavaScript module with Chart.js.
     *
     * @param string $title
     * @param array $labels
     * @param array $datasets [{label, data, color | colors}]
     * @param array $options horizontal, stacked, percent, integer
     * @param bool $hasdata
     * @return array
     */
    protected function chart(string $title, array $labels, array $datasets, array $options, bool $hasdata): array {
        $height = !empty($options['horizontal']) ? max(180, count($labels) * 34 + 70) : 280;
        return [
            'title'   => $title,
            'hasdata' => $hasdata,
            'height'  => $height,
            'spec'    => json_encode(['labels' => array_values($labels), 'datasets' => $datasets] + $options),
        ];
    }

    /**
     * Day/hour heatmap.
     *
     * @return array
     */
    protected function build_heatmap(): array {
        $tz = \core_date::get_user_timezone_object();
        $matrix = array_fill(1, 7, array_fill(0, 24, 0));
        $max = 0;
        foreach ($this->provider->get_hourly_activity() as [$time, $userid, $count]) {
            $date = new \DateTime('@' . $time);
            $date->setTimezone($tz);
            $d = (int) $date->format('N');
            $h = (int) $date->format('G');
            $matrix[$d][$h] += $count;
            $max = max($max, $matrix[$d][$h]);
        }
        $daynames = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        $rows = [];
        foreach ($matrix as $d => $hours) {
            $dayname = get_string($daynames[$d - 1], 'calendar');
            $cells = [];
            foreach ($hours as $h => $count) {
                $cells[] = ['intensity' => $max ? round($count / $max, 2) : 0, 'title' => "$dayname {$h}h : $count"];
            }
            $rows[] = ['day' => \core_text::substr($dayname, 0, 3), 'cells' => $cells];
        }
        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[] = ['label' => ($h % 3 === 0) ? $h . 'h' : ''];
        }
        return ['hasdata' => $max > 0, 'rows' => $rows, 'hours' => $hours];
    }

    /**
     * Non-null values of one metric.
     *
     * @param array $metrics
     * @param string $field
     * @return float[]
     */
    protected function values(array $metrics, string $field): array {
        $values = [];
        foreach ($metrics as $m) {
            if ($m->$field !== null) {
                $values[] = (float) $m->$field;
            }
        }
        return $values;
    }

    /**
     * Mean.
     *
     * @param float[] $values
     * @return float
     */
    protected static function mean(array $values): float {
        return $values ? array_sum($values) / count($values) : 0.0;
    }

    /**
     * Median.
     *
     * @param float[] $values
     * @return float
     */
    protected static function median(array $values): float {
        if (!$values) {
            return 0.0;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);
        return $n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }

    /**
     * Population standard deviation.
     *
     * @param float[] $values
     * @return float
     */
    protected static function stddev(array $values): float {
        if (count($values) < 2) {
            return 0.0;
        }
        $mean = self::mean($values);
        return sqrt(array_sum(array_map(fn($v) => ($v - $mean) ** 2, $values)) / count($values));
    }

    // ---------------------------------------------------------------------------------------------
    // Export.
    // ---------------------------------------------------------------------------------------------

    /**
     * Sends the student table as CSV / Excel / ODS / PDF.
     *
     * @param string $format dataformat plugin name
     */
    public function download(string $format): void {
        $columns = [
            'fullname'        => get_string('col_student', 'report_coursedash'),
            'email'           => get_string('email'),
            'lastaccess'      => get_string('col_lastaccess', 'report_coursedash'),
            'views'           => get_string('col_views', 'report_coursedash'),
            'actions'         => get_string('col_actions', 'report_coursedash'),
            'resources'       => get_string('col_resources', 'report_coursedash'),
            'completion'      => get_string('col_completion', 'report_coursedash'),
            'coursecompleted' => get_string('col_coursecompleted', 'report_coursedash'),
            'submitted'       => get_string('col_submitted', 'report_coursedash'),
            'late'            => get_string('series_late', 'report_coursedash'),
            'missing'         => get_string('series_missing', 'report_coursedash'),
            'grade'           => get_string('col_grade', 'report_coursedash'),
            'risks'           => get_string('col_risks', 'report_coursedash'),
        ];
        $context = \context_course::instance($this->course->id);
        $showemail = \report_coursedash\local\security::can_see_email($context);
        if (!$showemail) {
            unset($columns['email']);
        }
        $clean = fn($value) => \report_coursedash\local\security::spreadsheet_safe($value);
        $rows = [];
        foreach ($this->get_metrics() as $m) {
            $row = [
                'fullname'        => $clean($m->fullname),
                'email'           => $clean($m->user->email),
                'lastaccess'      => $m->lastaccess ? userdate($m->lastaccess) : get_string('never', 'report_coursedash'),
                'views'           => $m->views,
                'actions'         => $m->actions,
                'resources'       => $m->resources . ' / ' . $this->nbresources,
                'completion'      => $m->completionpct !== null ? $m->completionpct . ' %' : '',
                'coursecompleted' => $m->coursecompleted ? get_string('yes') : get_string('no'),
                'submitted'       => $m->submitted . ' / ' . $m->nbassigns,
                'late'            => $m->late,
                'missing'         => $m->missing,
                'grade'           => $m->grade !== null ? $m->grade . ' %' : '',
                'risks'           => $clean(implode(' ; ', $m->risks)),
            ];
            if (!$showemail) {
                unset($row['email']);
            }
            $rows[] = $row;
        }
        $filename = clean_filename('tableau_de_bord_' . $this->course->shortname . '_' . date('Y-m-d'));
        \core\dataformat::download_data($filename, $format, $columns, new \ArrayIterator($rows));
    }
}
