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
 * Creates a course of realistic size for tests by hand. Never use it on a real site: it creates accounts.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

use mod_hotspot\local\activity;

[$options] = cli_get_params(['learners' => 60, 'password' => '', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln('Options: --learners=N (default 60), --password=TEXT for all new accounts (default: random).');
    exit(0);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script creates accounts and works only on a site with developer debugging.');
}

$count = max(12, min(2000, (int) $options['learners']));
$password = $options['password'] !== '' ? $options['password'] : generate_password(20);
$start = microtime(true);
raise_memory_limit(MEMORY_HUGE); // The picture of 6000 x 4000 pixels alone needs 100 MB.
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$hotspot = $generator->get_plugin_generator('mod_hotspot');

$run = 1;
while ($DB->record_exists('course', ['shortname' => "SPOT{$run}"])) {
    $run++;
}
$course = $generator->create_course([
    'shortname' => "SPOT{$run}",
    'fullname' => 'Plant engineering A & B',
    'numsections' => 1,
    'enablecompletion' => 1,
]);
$groups = [];
for ($i = 1; $i <= 6; $i++) {
    $groups[$i] = $generator->create_group(['courseid' => $course->id, 'name' => "Group {$i}"])->id;
}

// People.
$create = function (
    string $name,
    string $first,
    string $last,
    string $role,
    int $group
) use (
    $generator,
    $course,
    $groups,
    $password,
    $run
): \stdClass {
    $user = $generator->create_user([
        'username' => "spot{$run}{$name}",
        'firstname' => $first,
        'lastname' => $last,
        'email' => "spot{$run}{$name}@example.com",
        'password' => $password,
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    if ($group) {
        $generator->create_group_member(['groupid' => $groups[$group], 'userid' => $user->id]);
    }
    return $user;
};
$create('teacher', 'Tara', 'Teacher', 'editingteacher', 0);
$create('tutor', 'Tom', 'Tutor', 'teacher', 1);
$create('nogroup', 'Nora', 'Tutor', 'teacher', 0);
$learners = [];
for ($i = 1; $i <= $count; $i++) {
    $last = $i % 50 ? sprintf('Learner %03d', $i) : "O'Neil & Sons";
    $learners[$i] = $create((string) $i, "Pia{$i}", $last, 'student', ($i - 1) % 6 + 1);
}

// Files: a large picture, a long document and a long source file.
$folder = make_request_directory();
$image = imagecreatetruecolor(6000, 4000);
imagefill($image, 0, 0, imagecolorallocate($image, 246, 247, 249));
$ink = imagecolorallocate($image, 71, 85, 105);
imagesetthickness($image, 12);
for ($i = 0; $i < 40; $i++) {
    [$left, $top] = [300 + ($i % 8) * 700, 300 + intdiv($i, 8) * 720];
    imagerectangle($image, $left, $top, $left + 420, $top + 420, $ink);
    imageline($image, $left + 420, $top + 210, $left + 700, $top + 210, $ink);
}
imagejpeg($image, "$folder/plant.jpg", 85);
$pdf = new pdf();
$pdf->SetFont('freeserif', '', 11);
for ($page = 1; $page <= 120; $page++) {
    $pdf->AddPage();
    $pdf->Write(6, "Chapter {$page}: Steam and water\n\n");
    for ($line = 1; $line <= 30; $line++) {
        $pdf->Write(6, "Line {$line} of page {$page}. The efficiency \u{03B7} is work divided by heat, 0.42 in this plant.\n");
    }
}
$pdf->Output("$folder/notes.pdf", 'F');
$lines = array_map(fn(int $n): string => "value_{$n} = measure({$n})  # Step {$n}", range(1, 3000));
file_put_contents("$folder/control.py", implode("\n", $lines));

// Activities.
$make = fn(array $data): activity => activity::from_cmid((int) $hotspot->create_instance($data + [
    'course' => $course->id,
    'intro' => 'Created by a test script.',
    'introformat' => FORMAT_HTML,
])->cmid);
$check = fn(int $i): array => ($i % 5) ? [] : ['microcheck' => [
    'type' => 'numeric',
    'question' => "Efficiency for p<0.05 & part {$i}?",
    'answer' => 0.42,
    'tol' => 0.01,
    'hint' => 'Work by heat.',
]];
$text = fn(int $i): string => "<p>Part {$i}: water becomes <strong>steam</strong> at p&lt;0.05 &amp; 60 bar.</p>"
    . '<ul><li>First</li><li>Second</li></ul><p>' . str_repeat('A longer explanation of this part. ', 8) . '</p>';
$badges = ['', 'examkey', 'pitfall', 'prerequisite', 'definition', 'example'];

$plant = $make(['name' => 'Power plant', 'media' => "$folder/plant.jpg", 'completion' => COMPLETION_TRACKING_AUTOMATIC,
    'completionpins' => 60]);
foreach (['Machines', 'Pipes & valves', 'Sensors', "\u{0646}\u{0638}\u{0627}\u{0645}"] as $index => $name) {
    $hotspot->create_layer(['hotspotid' => $plant->id, 'name' => $name, 'color' => \mod_hotspot\local\layers::COLORS[$index + 1]]);
}
$layers = array_keys(\mod_hotspot\local\layers::all($plant->id));
$pins = [];
for ($i = 0; $i < 40; $i++) {
    $place = [($i % 8) * 700 + 300, intdiv($i, 8) * 720 + 300];
    $pins[$plant->id][] = $hotspot->create_pin([
        'hotspotid' => $plant->id,
        'title' => $i === 7 ? '<b>Valve</b> A & "B" ' . str_repeat('long name ', 12) : 'Part ' . ($i + 1),
        'place' => sprintf('%.4F %.4F 0.07 0.105', $place[0] / 6000, $place[1] / 4000),
        'layerid' => $layers[$i % count($layers)],
        'badge' => $badges[$i % 6],
        'hint' => 'Row ' . (intdiv($i, 8) + 1),
        'content' => $text($i + 1),
    ] + $check($i));
}
$notes = $make(['name' => 'Lecture notes', 'media' => "$folder/notes.pdf"]);
for ($i = 0; $i < 240; $i++) {
    $pins[$notes->id][] = $hotspot->create_pin([
        'hotspotid' => $notes->id,
        'title' => 'Remark ' . ($i + 1),
        'place' => $i % 2 ? '0.05 0.12 0.7 0.02' : '0.6 0.5',
        'pagenum' => intdiv($i, 2) + 1,
        'content' => $text($i + 1),
    ] + $check($i));
}
$code = $make(['name' => 'Control program', 'media' => "$folder/control.py"]);
for ($i = 0; $i < 30; $i++) {
    $first = $i * 100 + 1;
    $place = "lines {$first} " . ($first + 4);
    $pins[$code->id][] = $hotspot->create_pin(['hotspotid' => $code->id, 'title' => 'Step ' . ($i + 1), 'place' => $place]);
}
$full = $make(['name' => 'At the limit']);
for ($i = 0; $i < \mod_hotspot\local\pins::MAX; $i++) {
    $place = sprintf('%.3F %.3F', 0.02 + ($i % 25) * 0.04, 0.03 + intdiv($i, 25) * 0.05);
    $hotspot->create_pin(['hotspotid' => $full->id, 'title' => 'Pin ' . ($i + 1), 'place' => $place, 'intour' => 0]);
}
$seminar = $make([
    'name' => 'Seminar question',
    'defaultmode' => 'seminar',
    'seminarprompt' => 'Where is energy lost? p<0.05 & more',
    'groupmode' => SEPARATEGROUPS,
]);
$hotspot->create_pin(['hotspotid' => $seminar->id, 'title' => 'Solution', 'place' => '0.75 0.42']);

// What learners did. Everybody opens another share of the pins, and every seventh person nothing.
foreach ($learners as $i => $learner) {
    if ($i % 7 === 0) {
        continue;
    }
    \core\session\manager::set_user($learner);
    (new \mod_hotspot\local\seminar($seminar))->submit((int) $learner->id, [
        'shape' => 'point',
        'geometry' => ['x' => 0.7 + ($i % 9) / 90, 'y' => 0.35 + ($i % 11) / 80],
    ]);
    $hotspot->create_note(['hotspotid' => $plant->id, 'userid' => $learner->id, 'title' => 'Ask about <this> & that']);
    $rows = [];
    foreach ($pins as $id => $list) {
        foreach ($list as $index => $pin) {
            if (($index * 7 + $i) % 10 >= 6) {
                continue;
            }
            $row = ['hotspotid' => $id, 'pinid' => $pin->id, 'userid' => $learner->id, 'timemodified' => time() - $i * 60];
            $rows[] = $row + ['status' => 'viewed', 'attempts' => 1 + $i % 3];
            $rows[] = $row + ['status' => $index % 4 ? 'selftest_hit' : 'selftest_miss', 'attempts' => 1];
            if ($pin->microcheck) {
                $rows[] = $row + ['status' => 'check_failed', 'attempts' => 1 + $i % 2];
                $rows[] = $row + ['status' => 'check_passed', 'attempts' => 1];
            }
        }
    }
    $DB->insert_records('hotspot_telemetry', $rows);
}
\core\session\manager::set_user(get_admin());

cli_writeln("Course SPOT{$run}: {$CFG->wwwroot}/course/view.php?id={$course->id}");
foreach ([$plant, $notes, $code, $full, $seminar] as $activity) {
    cli_writeln("{$activity->record->name}: " . $activity->url()->out(false));
}
cli_writeln("Accounts: spot{$run}teacher, spot{$run}tutor, spot{$run}nogroup, spot{$run}1 to spot{$run}{$count}");
cli_writeln($options['password'] === '' ? "Password: {$password}" : 'Password: as chosen');
$records = $DB->count_records('hotspot_telemetry');
cli_writeln(sprintf('%d learners, %d records of progress, %.0f seconds', $count, $records, microtime(true) - $start));
