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
 * Moodle assistant page: a written conversation with the agent of the person's role, and the changes waiting for
 * their decision.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'jumeau');
$jumeau = $DB->get_record('jumeau', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/jumeau:view', $context);

$PAGE->set_url('/mod/jumeau/agents.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('agents_title', 'mod_jumeau') . ' : ' . format_string($jumeau->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$role = \mod_jumeau\agents::role_for($context);
$ready = !empty($jumeau->agents) && \mod_jumeau\agents::is_configured() && \mod_jumeau\agents::agent_id($role) !== '';

echo $OUTPUT->header();
echo html_writer::tag('h2', get_string('agents_title', 'mod_jumeau'), ['class' => 'h4']);

if (!$ready) {
    echo $OUTPUT->notification(
        get_string(empty($jumeau->agents) ? 'agents_off' : 'agents_notconfigured', 'mod_jumeau'),
        'info',
        false
    );
    echo html_writer::link(
        new moodle_url('/mod/jumeau/view.php', ['id' => $cm->id]),
        get_string('back'),
        ['class' => 'btn btn-secondary']
    );
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('agents_intro_' . $role, 'mod_jumeau'), ['class' => 'mb-1']);
echo html_writer::tag('p', get_string('agents_ai', 'mod_jumeau'), ['class' => 'small text-muted']);

$out = html_writer::div('', 'mod-jumeau-agents-log d-flex flex-column gap-2 mb-3', [
    'id' => 'mod-jumeau-agents-log', 'aria-live' => 'polite']);
$out .= html_writer::div('', 'mod-jumeau-agents-actions mb-3', ['id' => 'mod-jumeau-agents-actions']);
$out .= html_writer::start_tag('form', ['id' => 'mod-jumeau-agents-form', 'class' => 'd-flex flex-column gap-2']);
$out .= html_writer::label(
    get_string('agents_question', 'mod_jumeau'),
    'mod-jumeau-agents-question',
    true,
    ['class' => 'visually-hidden sr-only']
);
$out .= html_writer::tag('textarea', '', ['id' => 'mod-jumeau-agents-question', 'class' => 'form-control', 'rows' => 3,
    'maxlength' => 4000, 'placeholder' => get_string('agents_placeholder', 'mod_jumeau'), 'required' => 'required']);
$out .= html_writer::div(
    html_writer::tag('button', get_string('agents_send', 'mod_jumeau'), ['type' => 'submit', 'class' => 'btn btn-primary'])
    . html_writer::tag(
        'button',
        get_string('agents_end', 'mod_jumeau'),
        ['type' => 'button', 'class' => 'btn btn-secondary', 'id' => 'mod-jumeau-agents-end']
    )
    . html_writer::span('', 'small text-muted align-self-center', ['id' => 'mod-jumeau-agents-status']),
    'd-flex gap-2 flex-wrap'
);
$out .= html_writer::end_tag('form');
echo html_writer::div($out, 'p-3 border rounded');

$PAGE->requires->js_call_amd('mod_jumeau/agents', 'init', [$cm->id]);
$PAGE->requires->strings_for_js(['agents_you', 'agents_assistant', 'agents_thinking', 'agents_confirm', 'agents_cancel',
    'agents_pending', 'agents_pending_destructive', 'agents_cancelled', 'agents_ended', 'agents_error'], 'mod_jumeau');

echo $OUTPUT->footer();
