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
 * Course report and CSV download.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->libdir . '/completionlib.php');

use local_videocheckpointpro\local\licence;
use local_videocheckpointpro\local\plans;
use local_videocheckpointpro\local\report;

$courseid = required_param('courseid', PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);
$groupid = optional_param('groupid', -1, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$course = get_course($courseid);
require_login($course);

$component = 'local_videocheckpointpro';
$activities = [];
foreach (report::activities($courseid) as $activity) {
    $activities[$activity->id] = $activity;
}
if (!$activities || ($cmid && !isset($activities[$cmid]))) {
    throw new moodle_exception('activityunavailable', $component);
}
$cm = $activities[$cmid ?: array_key_first($activities)];
require_login($course, false, $cm);
require_capability('mod/videocheckpoint:viewreports', $cm->context);

$base = new moodle_url('/local/videocheckpointpro/index.php', ['courseid' => $courseid]);
$PAGE->set_url($base);
$PAGE->set_context($cm->context);
$PAGE->set_pagelayout('report');
$title = get_string('pluginname', $component);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

$claims = licence::current_claims();
$state = licence::state($claims, time(), $claims ? plans::count_users() : 0);
if (!in_array($state, ['trial', 'paid'], true)) {
    if ($download !== '') {
        throw new moodle_exception($state, $component);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->notification(get_string($state, $component), 'warning');
    echo $OUTPUT->footer();
    exit;
}

[$groupid, $groups] = report::group_selection($cm, $groupid);
if (in_array($download, ['learners', 'checkpoints'], true)) {
    require_sesskey();
}
$perpage = 50;
[$learners, $checks, $learnercount] = report::data($cm, $groupid, max(0, $page), $download === 'learners' ? 0 : $perpage);
$page = min(max(0, $page), max(0, (int)ceil($learnercount / $perpage) - 1));

$columns = [
    'learners' => array_map(fn($key) => get_string($key, $component), ['learner', 'watched', 'status']),
    'checkpoints' => array_map(
        fn($key) => get_string($key, $component),
        ['checkpoint', 'respondents', 'firstcorrect', 'wrongchoices']
    ),
];
foreach ($learners as &$learner) {
    $learner[2] = get_string($learner[2], $component);
}
unset($learner);
$checkpoints = [];
foreach ($checks as $check) {
    $cue = $check['cue'];
    $options = json_decode($cue->optionsjson, true) ?: [];
    if (($cue->questiontype ?? 'single') === 'boolean') {
        $options = [get_string('true', 'quiz'), get_string('false', 'quiz')];
    }
    arsort($check['wrong'], SORT_NUMERIC);
    $wrong = [];
    foreach ($check['wrong'] as $choice => $count) {
        $labels = [];
        if (($cue->questiontype ?? 'single') === 'multiple') {
            foreach ($options as $optionid => $option) {
                if ($choice & (1 << $optionid)) {
                    $labels[] = $option;
                }
            }
        } else {
            $labels[] = $options[$choice] ?? ($choice + 1);
        }
        $wrong[] = trim(strip_tags(implode(' + ', $labels))) . ' (' . $count . ')';
    }
    $time = sprintf('%d:%02d', intdiv((int)$cue->timeposition, 60), $cue->timeposition % 60);
    $checkpoints[] = [
        $time . ' — ' . trim(strip_tags($cue->questiontext)),
        $check['respondents'],
        $check['respondents'] ? (int)round(100 * $check['firstcorrect'] / $check['respondents']) : '—',
        implode(', ', $wrong),
    ];
}
$rows = compact('learners', 'checkpoints');
if (isset($rows[$download])) {
    \core\dataformat::download_data(
        'video-checkpoint-' . $download . '-' . $cm->id,
        'csv',
        $columns[$download],
        $rows[$download],
        static function (array $row): array {
            return array_map(static function ($value) {
                // Protect spreadsheet users from formula interpretation of teacher or learner text.
                return is_string($value) && preg_match('/^(?:\s*[=+@-]|[\t\r\n])/u', $value) ? "'" . $value : $value;
            }, $row);
        }
    );
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$activityoptions = [];
foreach ($activities as $activity) {
    $activityoptions[$activity->id] = format_string($activity->name, true, ['context' => $activity->context]);
}
$activityselect = new single_select($base, 'cmid', $activityoptions, $cm->id, null);
$activityselect->set_label(get_string('modulename', 'videocheckpoint'));
echo $OUTPUT->render($activityselect);
$groupurl = new moodle_url($base, ['cmid' => $cm->id]);
if (count($groups) > 1) {
    $groupselect = new single_select($groupurl, 'groupid', $groups, $groupid, null);
    $groupselect->set_label(get_string('group'));
    echo $OUTPUT->render($groupselect);
}

$reports = [
    'learners' => ['learnerreport', 'exportcsv'],
    'checkpoints' => ['checkpointreport', 'exportcheckpoints'],
];
foreach ($reports as $key => $labels) {
    echo $OUTPUT->heading(get_string($labels[0], $component), 3);
    if ($key === 'checkpoints') {
        echo html_writer::tag('p', get_string('analysis_help', $component));
    }
    if (!$rows[$key]) {
        echo html_writer::tag('p', get_string('empty', $component));
        continue;
    }
    $csvurl = new moodle_url($groupurl, ['groupid' => $groupid, 'download' => $key, 'sesskey' => sesskey()]);
    echo $OUTPUT->single_button($csvurl, get_string($labels[1], $component), 'post');
    if ($key === 'learners') {
        $pagingurl = new moodle_url($groupurl, ['groupid' => $groupid]);
        echo $OUTPUT->paging_bar($learnercount, $page, $perpage, $pagingurl);
    }
    $table = new html_table();
    $table->head = $columns[$key];
    foreach ($rows[$key] as $row) {
        $table->data[] = array_map(static fn($value) => s((string)$value), $row);
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    if ($key === 'learners') {
        echo $OUTPUT->paging_bar($learnercount, $page, $perpage, $pagingurl);
    }
}
echo $OUTPUT->footer();
