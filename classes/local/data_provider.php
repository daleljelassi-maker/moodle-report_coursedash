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
 * Data access layer for the course dashboard.
 *
 * All queries are filtered by course, by the selected group and by the
 * selected period, so the log table is never scanned in full.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Collects raw data about students of one course.
 */
class data_provider {

    /** @var \stdClass */
    protected $course;
    /** @var \context_course */
    protected $context;
    /** @var int */
    protected $groupid;
    /** @var int */
    protected $now;
    /** @var int start of the period (included) */
    protected $since;
    /** @var int end of the period (excluded) */
    protected $until;
    /** @var array|null cached students */
    protected $students = null;
    /** @var array|null cached hourly activity */
    protected $hourly = null;
    /** @var array|null cached resource views */
    protected $resources = null;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param int $groupid 0 = all groups
     * @param int $from start of the period (timestamp, included)
     * @param int $to end of the period (timestamp, excluded)
     */
    public function __construct(\stdClass $course, int $groupid, int $from, int $to) {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/gradelib.php');

        $this->course  = $course;
        $this->context = \context_course::instance($course->id);
        $this->groupid = $groupid;
        $this->now     = time();
        $this->since   = $from;
        $this->until   = $to;
    }

    /**
     * Start of the period used for the charts.
     *
     * @return int timestamp
     */
    public function get_period_start(): int {
        return $this->since;
    }

    /**
     * End of the period (excluded).
     *
     * @return int timestamp
     */
    public function get_period_end(): int {
        return $this->until;
    }

    /**
     * Is the standard log store enabled (needed for views and activity)?
     *
     * @return bool
     */
    public function is_log_enabled(): bool {
        $readers = get_log_manager()->get_readers('\core\log\sql_reader');
        return isset($readers['logstore_standard']);
    }

    /**
     * Active students of the course (users enrolled with a "graded" role,
     * as defined in the site setting gradebookroles).
     *
     * @return array userid => user record (with timeaccess)
     */
    public function get_students(): array {
        global $DB, $CFG;

        if ($this->students !== null) {
            return $this->students;
        }

        [$esql, $params] = get_enrolled_sql($this->context, '', $this->groupid, true);

        $rolefilter = '';
        $roles = array_filter(array_map('intval', explode(',', (string) ($CFG->gradebookroles ?? ''))));
        if ($roles) {
            [$rsql, $rparams] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'cdrole');
            [$csql, $cparams] = $DB->get_in_or_equal(
                $this->context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'cdctx');
            $rolefilter = "AND EXISTS (SELECT 1
                                         FROM {role_assignments} ra
                                        WHERE ra.userid = u.id
                                          AND ra.roleid $rsql
                                          AND ra.contextid $csql)";
            $params += $rparams + $cparams;
        }

        $sql = "SELECT u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename, u.picture, u.imagealt, u.email,
                       ula.timeaccess
                  FROM {user} u
                  JOIN ($esql) je ON je.id = u.id
             LEFT JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = :cdcourseid
                 WHERE u.deleted = 0 $rolefilter
              ORDER BY u.lastname, u.firstname";
        $params['cdcourseid'] = $this->course->id;

        $this->students = $DB->get_records_sql($sql, $params);
        return $this->students;
    }

    /**
     * SQL fragment "IN (student ids)".
     *
     * @param string $prefix param prefix
     * @return array [sql, params]
     */
    protected function user_in_sql(string $prefix): array {
        global $DB;
        return $DB->get_in_or_equal(array_keys($this->get_students()), SQL_PARAMS_NAMED, $prefix, true, 0);
    }

    /**
     * Number of views (read events) and contributions (create/update
     * events of participating level) per student over the period.
     *
     * @return array userid => {views, actions}
     */
    public function get_log_stats_per_user(): array {
        global $DB;
        if (!$this->is_log_enabled() || !$this->get_students()) {
            return [];
        }
        [$usql, $params] = $this->user_in_sql('cdu');
        $params += [
            'courseid' => $this->course->id,
            'since'    => $this->since,
            'until'    => $this->until,
            'lvl'      => \core\event\base::LEVEL_PARTICIPATING,
            'ctxmod'   => CONTEXT_MODULE,
        ];
        $sql = "SELECT l.userid,
                       SUM(CASE WHEN l.crud = 'r' THEN 1 ELSE 0 END) AS views,
                       SUM(CASE WHEN l.crud IN ('c', 'u') AND l.edulevel = :lvl THEN 1 ELSE 0 END) AS actions,
                       COUNT(DISTINCT CASE WHEN l.contextlevel = :ctxmod AND l.crud = 'r'
                                           THEN l.contextinstanceid END) AS resources
                  FROM {logstore_standard_log} l
                 WHERE l.courseid = :courseid
                   AND l.timecreated >= :since
                   AND l.timecreated < :until
                   AND l.userid $usql
              GROUP BY l.userid";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Student activity aggregated by hour and by student
     * (used for the "active students" chart and for the heatmap).
     *
     * @return array list of [hour timestamp, userid, number of events]
     */
    public function get_hourly_activity(): array {
        global $DB;
        if ($this->hourly !== null) {
            return $this->hourly;
        }
        $this->hourly = [];
        if (!$this->is_log_enabled() || !$this->get_students()) {
            return $this->hourly;
        }
        [$usql, $params] = $this->user_in_sql('cdu');
        $params += [
            'courseid' => $this->course->id,
            'since'    => $this->since,
            'until'    => $this->until,
        ];
        $sql = "SELECT FLOOR(l.timecreated / 3600) AS hourbucket, l.userid, COUNT(1) AS cnt
                  FROM {logstore_standard_log} l
                 WHERE l.courseid = :courseid
                   AND l.timecreated >= :since
                   AND l.timecreated < :until
                   AND l.userid $usql
              GROUP BY FLOOR(l.timecreated / 3600), l.userid";
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $this->hourly[] = [(int) $row->hourbucket * HOURSECS, (int) $row->userid, (int) $row->cnt];
        }
        $rs->close();
        return $this->hourly;
    }

    /**
     * Activity completion data.
     *
     * @return array ['enabled' => bool, 'total' => int, 'peruser' => [userid => n], 'coursecompleted' => [userid => time]]
     */
    public function get_completion_data(): array {
        global $DB;
        $result = ['enabled' => false, 'total' => 0, 'peruser' => [], 'coursecompleted' => []];

        $info = new \completion_info($this->course);
        if (!$info->is_enabled()) {
            return $result;
        }
        $result['enabled'] = true;

        $activities = $info->get_activities();
        $result['total'] = count($activities);

        if ($activities && $this->get_students()) {
            [$cmsql, $cmparams] = $DB->get_in_or_equal(array_keys($activities), SQL_PARAMS_NAMED, 'cdcm');
            [$stsql, $stparams] = $DB->get_in_or_equal(
                [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], SQL_PARAMS_NAMED, 'cdst');
            [$usql, $uparams] = $this->user_in_sql('cdu');
            $sql = "SELECT cmc.userid, COUNT(1) AS done
                      FROM {course_modules_completion} cmc
                     WHERE cmc.coursemoduleid $cmsql
                       AND cmc.completionstate $stsql
                       AND cmc.userid $usql
                  GROUP BY cmc.userid";
            $result['peruser'] = $DB->get_records_sql_menu($sql, $cmparams + $stparams + $uparams);
        }

        $result['coursecompleted'] = $DB->get_records_select_menu('course_completions',
            'course = :course AND timecompleted IS NOT NULL', ['course' => $this->course->id],
            '', 'userid, timecompleted');

        return $result;
    }

    /**
     * Assignment submissions: on time, late, missing, not yet due.
     * Individual extensions are taken into account.
     * Note: team submissions and user/group overrides are not handled in this version.
     *
     * @return array ['assigns' => [...], 'peruser' => [userid => [submitted, late, missing]]]
     */
    public function get_assignment_data(): array {
        global $DB;

        $students = $this->get_students();
        $peruser = [];
        foreach ($students as $uid => $unused) {
            $peruser[$uid] = ['submitted' => 0, 'late' => 0, 'missing' => 0];
        }

        $modinfo = get_fast_modinfo($this->course);
        $cms = [];
        foreach ($modinfo->get_instances_of('assign') as $cm) {
            $cms[$cm->instance] = $cm;
        }
        if (!$cms || !$students) {
            return ['assigns' => [], 'peruser' => $peruser];
        }

        $assigns = $DB->get_records_list('assign', 'id', array_keys($cms), '', 'id, name, duedate');

        [$asql, $aparams] = $DB->get_in_or_equal(array_keys($cms), SQL_PARAMS_NAMED, 'cda');
        [$usql, $uparams] = $this->user_in_sql('cdu');

        // Latest submitted attempt of every student.
        $submitted = [];
        $rs = $DB->get_recordset_sql("SELECT s.id, s.assignment, s.userid, s.timemodified
                                        FROM {assign_submission} s
                                       WHERE s.assignment $asql
                                         AND s.userid $usql
                                         AND s.latest = 1
                                         AND s.status = :status",
            $aparams + $uparams + ['status' => 'submitted']);
        foreach ($rs as $s) {
            $submitted[$s->assignment][$s->userid] = (int) $s->timemodified;
        }
        $rs->close();

        // Individual extensions.
        [$asql2, $aparams2] = $DB->get_in_or_equal(array_keys($cms), SQL_PARAMS_NAMED, 'cdb');
        $extensions = [];
        $rs = $DB->get_recordset_sql("SELECT f.id, f.assignment, f.userid, f.extensionduedate
                                        FROM {assign_user_flags} f
                                       WHERE f.assignment $asql2
                                         AND f.extensionduedate > 0", $aparams2);
        foreach ($rs as $f) {
            $extensions[$f->assignment][$f->userid] = (int) $f->extensionduedate;
        }
        $rs->close();

        $result = [];
        foreach ($cms as $instanceid => $cm) {
            if (!isset($assigns[$instanceid])) {
                continue;
            }
            $assign = $assigns[$instanceid];
            $row = [
                'name'    => $cm->get_formatted_name(),
                'url'     => new \moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading']),
                'duedate' => (int) $assign->duedate,
                'ontime'  => 0, 'late' => 0, 'missing' => 0, 'pending' => 0,
            ];
            foreach ($students as $uid => $unused) {
                $due = (int) $assign->duedate;
                if ($due && isset($extensions[$instanceid][$uid])) {
                    $due = max($due, $extensions[$instanceid][$uid]);
                }
                if (isset($submitted[$instanceid][$uid])) {
                    $peruser[$uid]['submitted']++;
                    if ($due && $submitted[$instanceid][$uid] > $due) {
                        $row['late']++;
                        $peruser[$uid]['late']++;
                    } else {
                        $row['ontime']++;
                    }
                } else if ($due && $due < $this->now) {
                    $row['missing']++;
                    $peruser[$uid]['missing']++;
                } else {
                    $row['pending']++;
                }
            }
            $result[] = $row;
        }

        return ['assigns' => $result, 'peruser' => $peruser];
    }

    /**
     * Work waiting for the teacher, whatever the selected period:
     * assignment submissions to grade, quiz attempts to grade manually,
     * forum discussions started by students without any reply from a teacher.
     *
     * @return array ['assign' => [instance => [userid => time]], 'quiz' => [...], 'forum' => [discussion records]]
     */
    public function get_grading_queue(): array {
        global $DB;
        $queue = ['assign' => [], 'quiz' => [], 'forum' => []];
        $students = $this->get_students();
        if (!$students) {
            return $queue;
        }
        $plugins = \core_component::get_plugin_list('mod');

        // Assignments: submitted, and not graded since the last change (as Moodle's "Needs grading").
        if (isset($plugins['assign'])) {
            [$usql, $params] = $this->user_in_sql('cdu');
            $params['courseid'] = $this->course->id;
            $params['status'] = 'submitted';
            $rs = $DB->get_recordset_sql("SELECT s.id, s.assignment, s.userid, s.timemodified
                                            FROM {assign_submission} s
                                            JOIN {assign} a ON a.id = s.assignment
                                       LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid
                                                 AND g.attemptnumber = s.attemptnumber
                                           WHERE a.course = :courseid
                                             AND s.latest = 1
                                             AND s.status = :status
                                             AND s.userid $usql
                                             AND (g.id IS NULL OR g.grade IS NULL OR g.grade < 0
                                                  OR g.timemodified < s.timemodified)", $params);
            foreach ($rs as $r) {
                $queue['assign'][$r->assignment][$r->userid] = (int) $r->timemodified;
            }
            $rs->close();
        }

        // Quizzes: finished attempts whose total is not computed yet (manual grading pending).
        if (isset($plugins['quiz'])) {
            [$usql, $params] = $this->user_in_sql('cdu');
            $params['courseid'] = $this->course->id;
            $params['state'] = 'finished';
            $rs = $DB->get_recordset_sql("SELECT qa.id, qa.quiz, qa.userid, qa.timefinish
                                            FROM {quiz_attempts} qa
                                            JOIN {quiz} q ON q.id = qa.quiz
                                           WHERE q.course = :courseid
                                             AND qa.state = :state
                                             AND qa.preview = 0
                                             AND qa.sumgrades IS NULL
                                             AND qa.userid $usql", $params);
            foreach ($rs as $r) {
                $time = (int) $r->timefinish;
                $current = $queue['quiz'][$r->quiz][$r->userid] ?? PHP_INT_MAX;
                $queue['quiz'][$r->quiz][$r->userid] = min($current, $time);
            }
            $rs->close();
        }

        // Forums: discussions started by a student in the last 90 days, where only students have posted.
        if (isset($plugins['forum'])) {
            [$usql, $params] = $this->user_in_sql('cdu');
            $params['courseid'] = $this->course->id;
            $params['news'] = 'news';
            $params['since'] = $this->now - 90 * DAYSECS;
            $discussions = $DB->get_records_sql("SELECT d.id, d.forum, d.name, d.userid, fp.created
                                                   FROM {forum_discussions} d
                                                   JOIN {forum} f ON f.id = d.forum
                                                   JOIN {forum_posts} fp ON fp.id = d.firstpost
                                                  WHERE f.course = :courseid
                                                    AND f.type <> :news
                                                    AND fp.created >= :since
                                                    AND d.userid $usql", $params);
            if ($discussions) {
                [$dsql, $dparams] = $DB->get_in_or_equal(array_keys($discussions), SQL_PARAMS_NAMED, 'cdd');
                $answered = [];
                $rs = $DB->get_recordset_sql("SELECT p.id, p.discussion, p.userid
                                                FROM {forum_posts} p
                                               WHERE p.discussion $dsql", $dparams);
                foreach ($rs as $p) {
                    if (!isset($students[$p->userid])) {
                        $answered[$p->discussion] = true;
                    }
                }
                $rs->close();
                $queue['forum'] = array_values(array_filter($discussions, fn($d) => !isset($answered[$d->id])));
            }
        }
        return $queue;
    }

    /**
     * Course total of every student, as a percentage.
     *
     * @return array userid => percentage
     */
    public function get_grade_percentages(): array {
        global $DB;
        if (!$this->get_students()) {
            return [];
        }
        $item = \grade_item::fetch_course_item($this->course->id);
        if (!$item) {
            return [];
        }
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range <= 0) {
            return [];
        }
        [$usql, $params] = $this->user_in_sql('cdu');
        $params['itemid'] = $item->id;
        $grades = $DB->get_records_select_menu('grade_grades',
            "itemid = :itemid AND finalgrade IS NOT NULL AND userid $usql", $params, '', 'userid, finalgrade');

        $result = [];
        foreach ($grades as $uid => $grade) {
            $result[$uid] = round(((float) $grade - (float) $item->grademin) / $range * 100, 1);
        }
        return $result;
    }

    /**
     * Pass threshold of the course total, as a percentage
     * ("Grade to pass" of the course total if set, otherwise 50 %).
     *
     * @return float
     */
    public function get_course_pass_percentage(): float {
        $item = \grade_item::fetch_course_item($this->course->id);
        if ($item) {
            $range = (float) $item->grademax - (float) $item->grademin;
            if ($range > 0 && (float) $item->gradepass > 0) {
                return round(((float) $item->gradepass - (float) $item->grademin) / $range * 100, 1);
            }
        }
        return 50.0;
    }

    /**
     * Views of every activity/resource by students over the period.
     *
     * @return array list of ['name', 'icon', 'url', 'views', 'viewers', 'pct'] sorted by pct desc
     */
    public function get_resource_views(): array {
        global $DB;
        if ($this->resources !== null) {
            return $this->resources;
        }

        $students = $this->get_students();
        $logs = [];
        if ($this->is_log_enabled() && $students) {
            [$usql, $params] = $this->user_in_sql('cdu');
            $params += [
                'courseid' => $this->course->id,
                'since'    => $this->since,
            'until'    => $this->until,
                'ctxlevel' => CONTEXT_MODULE,
            ];
            $sql = "SELECT l.contextinstanceid AS cmid, COUNT(1) AS views, COUNT(DISTINCT l.userid) AS viewers
                      FROM {logstore_standard_log} l
                     WHERE l.courseid = :courseid
                       AND l.contextlevel = :ctxlevel
                       AND l.crud = 'r'
                       AND l.timecreated >= :since
                   AND l.timecreated < :until
                       AND l.userid $usql
                  GROUP BY l.contextinstanceid";
            $logs = $DB->get_records_sql($sql, $params);
        }

        $total = count($students);
        $result = [];
        foreach (get_fast_modinfo($this->course)->get_cms() as $cm) {
            if (!$cm->has_view() || $cm->deletioninprogress) {
                continue;
            }
            $viewers = isset($logs[$cm->id]) ? (int) $logs[$cm->id]->viewers : 0;
            $result[] = [
                'name'    => $cm->get_formatted_name(),
                'modname' => $cm->modname,
                'icon'    => $cm->get_icon_url()->out(false),
                'url'     => $cm->url ? $cm->url->out(false) : '',
                'views'   => isset($logs[$cm->id]) ? (int) $logs[$cm->id]->views : 0,
                'viewers' => $viewers,
                'pct'     => $total ? round($viewers / $total * 100) : 0,
            ];
        }
        usort($result, fn($a, $b) => $b['pct'] <=> $a['pct']);
        return $this->resources = $result;
    }

    /**
     * Name of a custom profile field, or null if it does not exist.
     *
     * @param string $shortname
     * @return string|null
     */
    public function get_profile_field_name(string $shortname): ?string {
        global $DB;
        $name = $DB->get_field('user_info_field', 'name', ['shortname' => $shortname]);
        return $name === false ? null : format_string($name);
    }

    /**
     * Values of a custom profile field for every student.
     *
     * @param string $shortname
     * @return array userid => value (students without value are absent)
     */
    public function get_profile_values(string $shortname): array {
        global $DB;
        if (!$this->get_students()) {
            return [];
        }
        [$usql, $params] = $this->user_in_sql('cdu');
        $params['shortname'] = $shortname;
        $sql = "SELECT d.userid, d.data
                  FROM {user_info_data} d
                  JOIN {user_info_field} f ON f.id = d.fieldid
                 WHERE f.shortname = :shortname
                   AND d.userid $usql";
        return $DB->get_records_sql_menu($sql, $params);
    }
}
