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
 * Report for the teacher: figures always, questions the course did not answer (the teacher can answer them: the
 * answer shows in the asking student's conversation), and transcripts when the activity keeps them.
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

// Nothing is printed before the answer below is handled, so that it can redirect.
$platformerror = null;
try {
    $sessions = \mod_jumeau\conversations::refresh((int) $jumeau->id);
} catch (\mod_jumeau\jumeaux_exception $e) {
    $platformerror = $e->getMessage();
    $sessions = [];
}
$local = $DB->get_records('jumeau_conv', ['jumeauid' => $jumeau->id], '', 'sessionid, userid');
$groups = \mod_jumeau\conversations::unanswered($sessions);

// The teacher answers a question: it shows in the conversation of each student who asked it. From the list of
// questions the course did not answer (one answer for all who asked it), or from a transcript (any question).
$replyto = optional_param('replyto', '', PARAM_ALPHANUM);
$replysession = optional_param('replysession', '', PARAM_ALPHANUMEXT);
$target = null;
if ($replyto !== '' && isset($groups[$replyto])) {
    $target = [$groups[$replyto]['targets'], $groups[$replyto]['question'], 'q' . $replyto];
} else if ($replysession !== '') {
    $index = optional_param('replyindex', -1, PARAM_INT);
    foreach ($sessions as $s) {
        foreach (($s['id'] ?? '') === $replysession ? ($s['exchanges'] ?? []) : [] as $i => $e) {
            if ((int) ($e['index'] ?? $i) === $index) {
                $target = [[[$replysession, $index]], (string) $e['question'], 'x' . $replysession . '-' . $index];
            }
        }
    }
}
if (($replyto !== '' || $replysession !== '') && confirm_sesskey()) {
    $text = trim(optional_param('replytext', '', PARAM_RAW));
    if ($text === '' || $target === null) {
        redirect($PAGE->url, get_string('reply_empty', 'mod_jumeau'), null, \core\output\notification::NOTIFY_WARNING);
    }
    [$targets, $question, $anchor] = $target;
    try {
        $count = \mod_jumeau\conversations::reply(
            $jumeau,
            $cm,
            $targets,
            \core_text::substr($text, 0, 4000),
            $USER,
            $question,
            $mailfailed
        );
        redirect(
            new moodle_url($PAGE->url, [], $anchor),
            get_string($mailfailed ? 'reply_mailfailed' : 'reply_sent', 'mod_jumeau', $count),
            null,
            $mailfailed ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (\mod_jumeau\jumeaux_exception $e) {
        redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_jumeau') . ' : ' . format_string($jumeau->name));
if ($platformerror !== null) {
    echo $OUTPUT->notification($platformerror, 'warning');
}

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

// Questions the course did not answer (anonymous): what to add to the course, and the teacher can answer them.
echo $OUTPUT->heading(get_string('report_unanswered', 'mod_jumeau'), 3);
echo html_writer::tag('p', get_string('report_unanswered_help', 'mod_jumeau'), ['class' => 'text-muted']);
if (!$groups) {
    echo html_writer::tag('p', get_string('report_none', 'mod_jumeau'));
}
foreach (array_slice($groups, 0, 50, true) as $key => $g) {
    $asked = $g['total'] > 1 ? html_writer::span(
        get_string('reply_asked', 'mod_jumeau', $g['total']),
        'small text-muted ms-2'
    ) : '';
    $status = '';
    if ($g['reply'] !== null) {
        $status = html_writer::div(
            html_writer::tag('strong', get_string('reply_yours', 'mod_jumeau')) . ' ' . s($g['reply'])
            . html_writer::div(get_string('reply_status', 'mod_jumeau', (object) [
                'at' => userdate(strtotime($g['replyat'])), 'seen' => $g['seen'], 'total' => $g['total'],
            ]), 'small text-muted'),
            'ms-3 mt-1'
        );
    }
    $form = html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'ms-3 mt-2'])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'replyto', 'value' => $key])
        . html_writer::label(get_string('reply_label', 'mod_jumeau'), 'reply-' . $key, false, ['class' => 'visually-hidden'])
        . html_writer::tag('textarea', s($g['reply'] ?? ''), ['name' => 'replytext', 'id' => 'reply-' . $key,
            'rows' => 3, 'maxlength' => 4000, 'required' => 'required', 'class' => 'form-control mb-2',
            'placeholder' => get_string('reply_placeholder', 'mod_jumeau')])
        . html_writer::tag(
            'button',
            get_string($g['reply'] === null ? 'reply_send' : 'reply_update', 'mod_jumeau'),
            ['type' => 'submit', 'class' => 'btn btn-sm ' . ($g['reply'] === null ? 'btn-primary' : 'btn-outline-secondary')]
        )
        . html_writer::end_tag('form');
    echo html_writer::div(
        html_writer::tag('strong', s($g['question'])) . $asked . $status . $form,
        'border rounded p-2 mb-2',
        ['id' => 'q' . $key]
    );
}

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
        foreach ($s['exchanges'] as $i => $e) {
            $sources = !empty($e['sources']) ? html_writer::div(
                get_string('report_sources', 'mod_jumeau', s(implode(', ', $e['sources']))),
                'small text-muted'
            ) : '';
            $flag = empty($e['covered'])
                ? html_writer::span(get_string('report_notcovered', 'mod_jumeau'), 'badge bg-warning text-dark ms-2') : '';
            $reply = !empty($e['reply']) ? html_writer::div(
                html_writer::tag('strong', get_string('reply_yours', 'mod_jumeau')) . ' ' . s($e['reply']),
                'ms-3 small'
            ) : '';
            $index = (int) ($e['index'] ?? $i);
            $form = html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'replysession', 'value' => $s['id']])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'replyindex', 'value' => $index])
                . html_writer::tag('textarea', s($e['reply'] ?? ''), ['name' => 'replytext', 'rows' => 3,
                    'maxlength' => 4000, 'required' => 'required', 'class' => 'form-control my-2',
                    'aria-label' => get_string('reply_label', 'mod_jumeau'),
                    'placeholder' => get_string('reply_placeholder', 'mod_jumeau')])
                . html_writer::tag(
                    'button',
                    get_string(empty($e['reply']) ? 'reply_send' : 'reply_update', 'mod_jumeau'),
                    ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-primary']
                )
                . html_writer::end_tag('form');
            $summarytext = get_string(empty($e['reply']) ? 'reply_toggle' : 'reply_update', 'mod_jumeau');
            $toggle = html_writer::tag(
                'details',
                html_writer::tag('summary', $summarytext, ['class' => 'small text-primary']) . $form,
                ['class' => 'ms-3 mt-1']
            );
            $anchor = ['id' => 'x' . $s['id'] . '-' . $index];
            $rows .= html_writer::div(html_writer::tag('strong', s($e['question'])) . $flag, 'mt-2', $anchor)
                . html_writer::div(s($e['answer'] ?? ''), 'ms-3') . $sources . $reply . $toggle;
        }
        echo html_writer::tag('details', html_writer::tag('summary', $summary) . $rows, ['class' => 'border rounded p-2 mb-2']);
    }
    if (!$any) {
        echo html_writer::tag('p', get_string('report_none', 'mod_jumeau'));
    }
}
echo $OUTPUT->footer();
