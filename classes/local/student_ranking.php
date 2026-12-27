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
 * Engagement ranking shown to the students of a course.
 *
 * Same criteria as the teacher's "most active" ranking (activities opened, then contributions,
 * then views), computed since the start of the course (one year at most). Notes are deliberately
 * not used: an engagement ranking is less stigmatising than a ranking of grades.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_coursedash\local;

/**
 * Student ranking.
 */
class student_ranking {

    /** User preference: comma-separated ids of the courses where the user hides their name. */
    const PREF = 'report_coursedash_hiddenin';
    /** Number of students listed by name. */
    const TOP = 5;

    /**
     * Is the ranking offered by the site (admin setting, on by default)?
     *
     * @return bool
     */
    public static function is_site_enabled(): bool {
        $value = get_config('report_coursedash', 'studentranking');
        return $value === false || $value === null || (bool) $value;
    }

    /**
     * Is the ranking shown to the students of this course (site setting and course switch)?
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_enabled(int $courseid): bool {
        if (!self::is_site_enabled()) {
            return false;
        }
        // A course where a teacher turned the ranking on or off keeps its choice; otherwise the site default applies.
        $value = get_config('report_coursedash', 'ranking_' . $courseid);
        if ($value === false || $value === null || $value === '') {
            return (bool) get_config('report_coursedash', 'rankingdefault');
        }
        return (bool) $value;
    }

    /**
     * Turns the ranking on or off for a course.
     *
     * @param int $courseid
     * @param bool $enabled
     */
    public static function set_enabled(int $courseid, bool $enabled): void {
        set_config('ranking_' . $courseid, $enabled ? 1 : 0, 'report_coursedash');
    }

    /**
     * Courses where the user hides their name.
     *
     * @param int $userid
     * @return int[]
     */
    protected static function hidden_courses(int $userid): array {
        $value = (string) get_user_preferences(self::PREF, '', $userid);
        return array_values(array_filter(array_map('intval', explode(',', $value))));
    }

    /**
     * Does the user hide their name from the other students in this course?
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    public static function is_hidden(int $userid, int $courseid): bool {
        return in_array($courseid, self::hidden_courses($userid), true);
    }

    /**
     * Hides or shows the name of the user in this course.
     *
     * @param int $userid
     * @param int $courseid
     * @param bool $hidden
     */
    public static function set_hidden(int $userid, int $courseid, bool $hidden): void {
        $courses = array_diff(self::hidden_courses($userid), [$courseid]);
        if ($hidden) {
            $courses[] = $courseid;
        }
        if ($courses) {
            set_user_preference(self::PREF, implode(',', array_unique($courses)), $userid);
        } else {
            unset_user_preference(self::PREF, $userid);
        }
    }

    /**
     * Period used by the ranking: since the start of the course, one year at most.
     *
     * @param \stdClass $course
     * @return int[] [from, to]
     */
    public static function period(\stdClass $course): array {
        $now = time();
        $since = ($course->startdate > 0 && $course->startdate < $now) ? (int) $course->startdate : 0;
        return [max($since, $now - 365 * DAYSECS), $now + DAYSECS];
    }

    /**
     * Ranks the students of a provider (equal scores share the same rank).
     *
     * @param data_provider $provider
     * @return \stdClass[] list of {user, uid, resources, actions, views, rank}, best first
     */
    public static function compute(data_provider $provider): array {
        $students = $provider->get_students();
        $logs = $provider->get_log_stats_per_user();

        $ranked = [];
        foreach ($students as $uid => $user) {
            $l = $logs[$uid] ?? null;
            if (!$l || ((int) $l->resources + (int) $l->actions + (int) $l->views) <= 0) {
                continue;
            }
            $ranked[] = (object) [
                'user' => $user, 'uid' => (int) $uid,
                'resources' => (int) $l->resources, 'actions' => (int) $l->actions, 'views' => (int) $l->views,
            ];
        }
        $key = fn($r) => [$r->resources, $r->actions, $r->views];
        usort($ranked, fn($a, $b) => $key($b) <=> $key($a));

        $previous = null;
        $rank = 0;
        foreach ($ranked as $i => $r) {
            if ($previous === null || $key($r) !== $previous) {
                $rank = $i + 1;
                $previous = $key($r);
            }
            $r->rank = $rank;
        }
        return $ranked;
    }

    /**
     * Builds the ranking.
     *
     * @param \stdClass $course
     * @param int $groupid 0 = all groups
     * @param int $viewerid the user who will see the ranking (or whose dashboard is shown)
     * @param bool $revealall true for teachers: real names even for students who hide theirs
     * @param \renderer_base $output
     * @param data_provider|null $provider already built provider (same group and period), to avoid reading the logs twice
     * @return array template context
     */
    public static function build(\stdClass $course, int $groupid, int $viewerid, bool $revealall,
            \renderer_base $output, ?data_provider $provider = null): array {
        if (!$provider) {
            [$from, $to] = self::period($course);
            $provider = new data_provider($course, $groupid, $from, $to);
        }
        $students = $provider->get_students();
        $nbresources = count($provider->get_resource_views());
        $ranked = self::compute($provider);

        $makeitem = function(\stdClass $r) use ($output, $course, $viewerid, $revealall, $nbresources): array {
            $isme = $r->uid === $viewerid;
            $hidden = self::is_hidden($r->uid, $course->id);
            $showname = $isme || $revealall || !$hidden;
            return [
                'rank'       => $r->rank,
                'podium'     => $r->rank <= 3,
                'userid'     => $r->uid,
                'fullname'   => $showname ? fullname($r->user) : get_string('ranking_anonymous', 'report_coursedash'),
                'picture'    => $showname ? $output->user_picture($r->user, ['courseid' => $course->id, 'size' => 35]) : '',
                'bigpicture' => $showname ? $output->user_picture($r->user,
                                    ['courseid' => $course->id, 'size' => 64, 'link' => false]) : '',
                'initial'    => $showname ? \core_text::strtoupper(\core_text::substr($r->user->firstname, 0, 1)) : '?',
                'main'       => get_string('top_resources', 'report_coursedash',
                                    (object) ['count' => $r->resources, 'total' => $nbresources]),
                'detail'     => $isme ? get_string('top_detail', 'report_coursedash',
                                    (object) ['views' => $r->views, 'actions' => $r->actions]) : '',
                'bar'        => $nbresources ? (int) round(min(100, $r->resources / $nbresources * 100)) : 0,
                'isme'       => $isme,
                'hiddenflag' => $hidden && ($isme || $revealall),
                'canreward'  => false,
            ];
        };

        $top = array_slice($ranked, 0, self::TOP);
        $items = array_map($makeitem, $top);

        $me = null;
        $inlist = false;
        foreach ($ranked as $r) {
            if ($r->uid === $viewerid) {
                $inlist = in_array($r, $top, true);
                $me = $r;
                break;
            }
        }

        $data = [
            'items'     => $items,
            'hasitems'  => !empty($items),
            'total'     => count($ranked),
            'isstudent' => isset($students[$viewerid]),
        ];
        if ($me) {
            $data['me'] = [
                'rank'  => $me->rank,
                'total' => count($ranked),
            ];
            $data['hasme'] = true;
            if (!$inlist) {
                $data['meitem'] = ['items' => [$makeitem($me)]];
                $data['hasmeitem'] = true;
            }
        } else {
            $data['hasme'] = false;
            $data['notranked'] = $data['isstudent'];
        }
        return $data;
    }
}
