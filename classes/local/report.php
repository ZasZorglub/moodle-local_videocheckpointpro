<?php
// This file is part of Moodle - http://moodle.org/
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
 * Report scope and aggregation.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_videocheckpointpro\local;

/**
 * Reads data from Video Checkpoint for one activity and group.
 */
final class report {
    /**
     * Finds activities available to the current report viewer.
     *
     * @param int $courseid Course ID
     * @return array Visible activity modules keyed by activity instance ID
     */
    public static function activities(int $courseid): array {
        return array_filter(get_fast_modinfo($courseid)->get_instances_of('videocheckpoint'), static function ($cm): bool {
            return $cm->uservisible && has_capability('mod/videocheckpoint:viewreports', $cm->context);
        });
    }

    /**
     * Resolves the allowed groups and defaults to the first allowed group when all participants are restricted.
     *
     * @param \cm_info $cm Activity module
     * @param int $requested Requested group, zero for all or minus one for the default
     * @return array Selected group ID and selectable labels
     */
    public static function group_selection(\cm_info $cm, int $requested): array {
        global $USER;

        $mode = (int)groups_get_activity_groupmode($cm);
        // The base player does not advertise FEATURE_GROUPS. Apply the course
        // policy to the report even when Moodle disables groups for the player.
        if ($mode === NOGROUPS) {
            $mode = (int)$cm->get_course()->groupmode;
        }
        $all = $mode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $cm->context);
        $options = $all ? [0 => get_string('allparticipants')] : [];
        $member = $all ? 0 : (int)$USER->id;
        foreach (groups_get_all_groups($cm->course, $member, $cm->groupingid, 'g.*', false, true) as $group) {
            $options[$group->id] = format_string($group->name, true, ['context' => $cm->context]);
        }
        $selected = $requested === -1 ? array_key_first($options) : $requested;
        if ($selected === null || !array_key_exists($selected, $options)) {
            throw new \moodle_exception('groupunavailable', 'local_videocheckpointpro');
        }
        return [$selected, $options];
    }

    /**
     * Loads eligible course participants, progress and published checkpoint statistics.
     *
     * @param \cm_info $cm Activity module
     * @param int $groupid Validated group ID
     * @param int $page Zero-based participant page
     * @param int $perpage Page size, zero exports all participants
     * @return array Learner rows, checkpoint rows and eligible participant count
     */
    public static function data(\cm_info $cm, int $groupid, int $page = 0, int $perpage = 50): array {
        global $DB;

        require_capability('mod/videocheckpoint:viewreports', $cm->context);
        self::group_selection($cm, $groupid);
        $users = get_enrolled_users(
            $cm->context,
            'moodle/course:isincompletionreports',
            $groupid,
            'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename',
            'u.lastname, u.firstname, u.id',
            0,
            0,
            true
        );
        $users = (new \core_availability\info_module($cm))->filter_user_list($users);
        // Filter availability before counting or paging; checkpoint statistics use the whole cohort.
        $total = count($users);
        $page = $perpage > 0 ? min(max(0, $page), max(0, (int)ceil($total / $perpage) - 1)) : 0;
        $pageusers = $perpage > 0 ? array_slice($users, $page * $perpage, $perpage, true) : $users;
        $progress = [];
        $completions = [];
        $completion = new \completion_info($cm->get_course());
        $enabled = $completion->is_enabled($cm);
        $checks = [];
        foreach (
            $DB->get_records('videocheckpoint_cues', [
            'videocheckpointid' => $cm->instance,
            'status' => 'published',
            ], 'timeposition, id') as $cue
        ) {
            $checks[$cue->id] = [
                'cue' => $cue,
                'respondents' => 0,
                'firstcorrect' => 0,
                'wrong' => [],
            ];
        }
        // Batching keeps SQL parameter counts bounded on large sites.
        foreach (array_chunk(array_keys($users), 500) as $ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            if ($enabled) {
                $completions += $DB->get_records_select(
                    'course_modules_completion',
                    "coursemoduleid = :cmid AND userid $insql",
                    $params + ['cmid' => $cm->id],
                    '',
                    'userid, completionstate',
                );
            }
            $params['activity'] = $cm->instance;
            $progress += $DB->get_records_select(
                'videocheckpoint_progress',
                "videocheckpointid = :activity AND userid $insql",
                $params,
                '',
                'userid, percent',
            );
            $sql = "SELECT a.id, a.cueid, a.userid, a.answer, a.correct
                      FROM {videocheckpoint_answers} a
                      JOIN {videocheckpoint_cues} c ON c.id = a.cueid
                     WHERE c.videocheckpointid = :activity AND a.userid $insql AND c.status = :published
                  ORDER BY a.cueid, a.userid, a.timecreated, a.id";
            $params['published'] = 'published';
            $answers = $DB->get_recordset_sql($sql, $params);
            $last = null;
            try {
                foreach ($answers as $answer) {
                    $pair = [$answer->cueid, $answer->userid];
                    if ($pair === $last || !isset($checks[$answer->cueid])) {
                        continue;
                    }
                    $last = $pair;
                    $check = &$checks[$answer->cueid];
                    $check['respondents']++;
                    $check['firstcorrect'] += (int)$answer->correct;
                    if (!$answer->correct) {
                        $check['wrong'][$answer->answer] = 1 + ($check['wrong'][$answer->answer] ?? 0);
                    }
                    unset($check);
                }
            } finally {
                $answers->close();
            }
        }

        $learners = [];
        foreach ($pageusers as $user) {
            $state = $completions[$user->id]->completionstate ?? COMPLETION_INCOMPLETE;
            $status = match ((int)$state) {
                COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS => 'complete',
                COMPLETION_COMPLETE_FAIL => 'completefail',
                default => isset($progress[$user->id]) ? 'inprogress' : 'notstarted',
            };
            $learners[] = [fullname($user), (int)($progress[$user->id]->percent ?? 0), $status];
        }
        return [$learners, $checks, $total];
    }
}
