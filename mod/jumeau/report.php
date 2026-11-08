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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Report for the teacher: figures always, questions the course did not answer, and transcripts when the activity
 * keeps them.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'jumeau');
$jumeau = $DB->get_record('jumeau', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/jumeau:viewreports', $context);

$PAGE->set_url('/mod/jumeau/report.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($jumeau->name) . ': ' . get_string('report', 'mod_jumeau'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->activityheader->disable();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_jumeau') . ' : ' . format_string($jumeau->name));

try {
    $sessions = \mod_jumeau\conversations::refresh((int) $jumeau->id);
} catch (\mod_jumeau\jumeaux_exception $e) {
    echo $OUTPUT->notification($e->getMessage(), 'warning');
    $sessions = [];
}
$local = $DB->get_records('jumeau_conv', ['jumeauid' => $jumeau->id], '', 'sessionid, userid');

// Figures (always).
$minutes = intdiv(array_sum(array_map(fn($s) => (int) ($s['duration_s'] ?? 0), $sessions)), 60);
$questions = array_sum(array_map(fn($s) => (int) ($s['turns'] ?? 0), $sessions));
$unanswered = array_sum(array_map(fn($s) => (int) ($s['unanswered'] ?? 0), $sessions));
$voice = count(array_filter($sessions, fn($s) => ($s['mode'] ?? '') === 'voice'));
$students = count(array_unique(array_map(fn($r) => $r->userid, $local)));
$cards = [
    [get_string('stat_conversations', 'mod_jumeau'), count($sessions)],
    [get_string('stat_students', 'mod_jumeau'), $students],
    [get_string('stat_minutes', 'mod_jumeau'), $minutes],
    [get_string('stat_questions', 'mod_jumeau'), $questions],
    [get_string('stat_unanswered', 'mod_jumeau'), $unanswered],
    [get_string('stat_voiceonly', 'mod_jumeau'), $voice],
];
echo html_writer::start_div('d-flex flex-wrap gap-3 mb-4');
foreach ($cards as [$label, $value]) {
    echo html_writer::div(
        html_writer::div($value, 'h3 mb-0') . html_writer::div($label, 'small text-muted'),
        'border rounded p-3',
        ['style' => 'min-width:150px']
    );
}
echo html_writer::end_div();

// Questions the course did not answer (anonymous): what to add to the course.
$missing = [];
foreach ($sessions as $s) {
    foreach ($s['exchanges'] ?? [] as $e) {
        if (empty($e['covered'])) {
            $missing[] = $e['question'];
        }
    }
}
echo $OUTPUT->heading(get_string('report_unanswered', 'mod_jumeau'), 3);
echo html_writer::tag('p', get_string('report_unanswered_help', 'mod_jumeau'), ['class' => 'text-muted']);
echo $missing ? html_writer::alist(array_map('s', array_slice(array_unique($missing), 0, 50)))
    : html_writer::tag('p', get_string('report_none', 'mod_jumeau'));

// Transcripts (only when the activity keeps them; the platform returns nothing otherwise).
echo $OUTPUT->heading(get_string('report_transcripts', 'mod_jumeau'), 3);
if (!$jumeau->transcript) {
    echo html_writer::tag('p', get_string('report_notranscript', 'mod_jumeau'), ['class' => 'text-muted']);
} else {
    $any = false;
    foreach ($sessions as $s) {
        if (empty($s['transcript']) || empty($s['exchanges'])) {
            continue;
        }
        $any = true;
        $userid = $local[$s['id']]->userid ?? null;
        $who = $userid && ($u = core_user::get_user($userid)) ? fullname($u) : get_string('unknownuser');
        $when = !empty($s['started_at']) ? userdate(strtotime($s['started_at'])) : '';
        $summary = s($who) . ' · ' . $when . ' · ' . get_string('report_duration', 'mod_jumeau', intdiv((int) $s['duration_s'], 60))
            . (($s['mode'] ?? '') === 'voice' ? ' · ' . get_string('voiceonly', 'mod_jumeau') : '');
        $rows = '';
        foreach ($s['exchanges'] as $e) {
            $sources = !empty($e['sources']) ? html_writer::div(
                get_string('report_sources', 'mod_jumeau', s(implode(', ', $e['sources']))),
                'small text-muted'
            ) : '';
            $flag = empty($e['covered'])
                ? html_writer::span(get_string('report_notcovered', 'mod_jumeau'), 'badge bg-warning text-dark ms-2') : '';
            $rows .= html_writer::div(html_writer::tag('strong', s($e['question'])) . $flag, 'mt-2')
                . html_writer::div(s($e['answer'] ?? ''), 'ms-3') . $sources;
        }
        echo html_writer::tag('details', html_writer::tag('summary', $summary) . $rows, ['class' => 'border rounded p-2 mb-2']);
    }
    if (!$any) {
        echo html_writer::tag('p', get_string('report_none', 'mod_jumeau'));
    }
}
echo $OUTPUT->footer();
