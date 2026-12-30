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
 * Activity page: the teacher's twin, how it works, and the button to start a conversation.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'jumeau');
$jumeau = $DB->get_record('jumeau', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/jumeau:view', $context);

jumeau_view($jumeau, $course, $cm, $context);

$PAGE->set_url('/mod/jumeau/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($jumeau->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo $OUTPUT->header();

$twinname = format_string($jumeau->personaname ?: $jumeau->name);
$portrait = html_writer::empty_tag('img', [
    'src' => (new moodle_url('/mod/jumeau/media.php', ['id' => $cm->id]))->out(false),
    'alt' => '',
    'class' => 'rounded-circle border',
    'style' => 'width:120px;height:120px;object-fit:cover',
    'onerror' => "this.style.display='none'",
]);
$body = html_writer::tag('h3', $twinname, ['class' => 'h5 mb-2'])
    . html_writer::tag('p', get_string('view_intro', 'mod_jumeau'), ['class' => 'mb-2'])
    . html_writer::tag('p', get_string('view_ai', 'mod_jumeau'), ['class' => 'small text-muted mb-2']);
if ($jumeau->transcript) {
    $body .= $OUTPUT->notification(get_string('view_transcript', 'mod_jumeau'), 'info', false);
}

if (!\mod_jumeau\config::has_platform()) {
    $body .= $OUTPUT->notification(get_string('error_noplatform', 'mod_jumeau'), 'warning', false);
} else if (has_capability('mod/jumeau:talk', $context)) {
    $body .= html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url('/mod/jumeau/talk.php'))->out(false)])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
        . html_writer::tag('button', get_string('start', 'mod_jumeau'), ['type' => 'submit', 'class' => 'btn btn-primary btn-lg'])
        . html_writer::end_tag('form')
        . html_writer::tag('p', get_string('view_devices', 'mod_jumeau'), ['class' => 'small text-muted mt-2 mb-0']);
}

// Moodle assistant (agents using the Moodle MCP server), when the teacher turned it on for this activity.
if (
    !empty($jumeau->agents) && \mod_jumeau\agents::is_configured()
        && \mod_jumeau\agents::agent_id(\mod_jumeau\agents::role_for($context)) !== ''
) {
    $body .= html_writer::div(
        html_writer::link(
            new moodle_url('/mod/jumeau/agents.php', ['id' => $cm->id]),
            get_string('agents_open', 'mod_jumeau'),
            ['class' => 'btn btn-outline-primary']
        )
        . html_writer::tag('p', get_string('agents_open_desc', 'mod_jumeau'), ['class' => 'small text-muted mt-2 mb-0']),
        'mt-3'
    );
}

echo html_writer::div(
    html_writer::div($portrait, 'flex-shrink-0') . html_writer::div($body, 'flex-grow-1'),
    'd-flex flex-column flex-sm-row gap-4 align-items-start p-4 border rounded mb-4'
);

if (has_capability('mod/jumeau:viewreports', $context)) {
    $state = \mod_jumeau\rag\sources::state((int) $course->id);
    $lines = [];
    if (!$jumeau->usecourse) {
        $lines[] = get_string('state_nocourse', 'mod_jumeau');
    } else if (!\mod_jumeau\config::is_configured()) {
        $lines[] = get_string('error_notconfigured', 'mod_jumeau');
    } else {
        $lines[] = get_string('state_documents', 'mod_jumeau', (object) $state)
            . ($state['source'] === 'provider' ? ' ' . get_string('state_provider', 'mod_jumeau') : '');
    }
    $report = html_writer::link(
        new moodle_url('/mod/jumeau/report.php', ['id' => $cm->id]),
        get_string('report', 'mod_jumeau'),
        ['class' => 'btn btn-secondary']
    );
    echo html_writer::div(html_writer::tag('h3', get_string('teacherpanel', 'mod_jumeau'), ['class' => 'h6'])
        . html_writer::alist($lines, ['class' => 'mb-3']) . $report, 'p-3 bg-light border rounded');
}

echo $OUTPUT->footer();
