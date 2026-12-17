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
 * Regression tests for Video Checkpoint Pro reports.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_videocheckpointpro;

use local_videocheckpointpro\local\report;

/**
 * Exercises group scoping and first-attempt aggregation on real Moodle records.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
final class report_test extends \advanced_testcase {
    /**
     * Tests the group, participant and first-attempt boundaries.
     */
    public function test_report_limits_rows_and_answers_to_the_selected_group(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $videogenerator = new class ($gen) extends \testing_module_generator {
            /**
             * Returns the activity type for the generic Moodle fixture generator.
             */
            public function get_modulename(): string {
                return 'videocheckpoint';
            }
        };
        $activity = $videogenerator->create_instance(['course' => $course->id, 'videosource' => 'vimeo', 'grade' => 100]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $other = $gen->create_group(['courseid' => $course->id]);
        $teacher = $gen->create_user();
        $learner = $gen->create_user();
        $new = $gen->create_user();
        $outside = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $teacherrole = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability(
            'moodle/site:accessallgroups',
            CAP_PROHIBIT,
            $teacherrole,
            \context_course::instance($course->id)->id,
            true,
        );
        foreach ([$learner, $new, $outside] as $student) {
            $gen->enrol_user($student->id, $course->id, 'student');
        }
        foreach ([$teacher, $learner, $new] as $member) {
            $gen->create_group_member(['userid' => $member->id, 'groupid' => $group->id]);
        }
        $gen->create_group_member(['userid' => $outside->id, 'groupid' => $other->id]);
        $cue = [
            'videocheckpointid' => $activity->id,
            'questiontext' => 'Test checkpoint',
            'optionsjson' => '["Incorrect","Correct"]',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $cueid = $DB->insert_record('videocheckpoint_cues', $cue);
        $DB->insert_record('videocheckpoint_cues', $cue + ['status' => 'draft']);
        foreach ([[$learner->id, 0], [$learner->id, 1], [$outside->id, 1]] as [$userid, $answer]) {
            $DB->insert_record('videocheckpoint_answers', [
                'cueid' => $cueid,
                'userid' => $userid,
                'answer' => $answer,
                'correct' => $answer,
                'timecreated' => time(),
            ]);
        }
        $this->setUser($teacher);
        $cm = get_fast_modinfo($course)->get_cm($activity->cmid);
        $this->assertArrayHasKey($activity->id, report::activities($course->id));
        [$selected, $choices] = report::group_selection($cm, -1);
        $this->assertEquals($group->id, $selected);
        $this->assertSame([(int)$group->id], array_keys($choices));

        [$rows, $stats] = report::data($cm, $selected);
        $this->assertCount(2, $rows);
        $this->assertContains([fullname($new), 0, 'notstarted'], $rows);
        $this->assertCount(1, $stats);
        $this->assertSame(1, $stats[$cueid]['respondents']);
        $this->assertSame(0, $stats[$cueid]['firstcorrect']);
        $this->assertSame([0 => 1], $stats[$cueid]['wrong']);
        [$firstpage, $firststats, $total] = report::data($cm, $selected, 0, 1);
        [$secondpage, $secondstats] = report::data($cm, $selected, 1, 1);
        $this->assertSame(2, $total);
        $this->assertCount(1, $firstpage);
        $this->assertCount(1, $secondpage);
        $this->assertNotSame($firstpage, $secondpage);
        $this->assertEquals($stats, $firststats);
        $this->assertEquals($stats, $secondstats);
        [$export] = report::data($cm, $selected, 99, 0);
        $this->assertSame($rows, $export);
        $this->expectException(\moodle_exception::class);
        report::data($cm, $other->id);
    }
}
