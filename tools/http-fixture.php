<?php
// Synthetic fixtures for the disposable QA installation.

if (PHP_SAPI !== 'cli' || !str_starts_with(__DIR__, '/tmp/vcpro-moodle/')) {
    exit(1);
}

define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../../config.php');

\core\cron::setup_user();
$gen = \core\test\testing_util::get_data_generator();
$videos = new class ($gen) extends testing_module_generator {
    public function get_modulename(): string {
        return 'videocheckpoint';
    }
};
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
