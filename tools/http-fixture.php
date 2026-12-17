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
 * Disposable Moodle integration test setup.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal -- Standalone tool guarded before Moodle bootstrap.
if (PHP_SAPI !== 'cli' || !str_starts_with(__DIR__, '/tmp/vcpro-moodle/')) {
    exit(1);
}

define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../../config.php');

\core\cron::setup_user();
$gen = \core\test\testing_util::get_data_generator();
/**
 * Activity fixture generator.
 */
class local_videocheckpointpro_fixture_generator extends testing_module_generator {
    /**
     * Return the tested activity name.
     */
    public function get_modulename(): string {
        return 'videocheckpoint';
    }
}
$videos = new local_videocheckpointpro_fixture_generator($gen);
$course = $gen->create_course(['fullname' => 'QA course']);
$videos->create_instance(['course' => $course->id, 'name' => 'QA video', 'videosource' => 'vimeo', 'grade' => 100]);
$learner = $gen->create_user([
    'username' => 'qa-learner',
    'firstname' => '=QA',
    'lastname' => 'Learner',
    'password' => 'Qa-Disposable-04!',
]);
$gen->enrol_user($learner->id, $course->id, 'student');
echo (int)$course->id . PHP_EOL;
