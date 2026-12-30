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
 * Conversation with the teacher's twin, embedded in the activity page (one-time link to the platform).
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
require_sesskey();
$context = context_module::instance($cm->id);
require_capability('mod/jumeau:talk', $context);

$PAGE->set_url('/mod/jumeau/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($jumeau->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->activityheader->disable();

try {
    $link = \mod_jumeau\conversations::start($jumeau, $cm, $course, $USER);
} catch (\mod_jumeau\jumeaux_exception $e) {
    // Detail for those who can act on it; a plain message for students.
    $message = has_capability('mod/jumeau:viewreports', $context) ? $e->getMessage() : get_string('error_start', 'mod_jumeau');
    redirect(new moodle_url('/mod/jumeau/view.php', ['id' => $cm->id]), $message, null, \core\output\notification::NOTIFY_ERROR);
}

\mod_jumeau\event\conversation_started::create(['objectid' => $jumeau->id, 'context' => $context])->trigger();

echo $OUTPUT->header();
echo html_writer::tag('h2', format_string($jumeau->name), ['class' => 'h4 mb-3']);
// Microphone, camera and screen sharing are delegated to the embedded conversation; the link is single-use.
echo html_writer::tag('iframe', '', [
    'src' => $link,
    'title' => get_string('conversation', 'mod_jumeau'),
    'allow' => 'microphone; camera; display-capture; autoplay; fullscreen',
    'allowfullscreen' => 'allowfullscreen',
    'referrerpolicy' => 'no-referrer',
    'style' => 'width:100%;height:min(78vh,780px);border:0;border-radius:12px;background:#0b1220',
]);
if (\mod_jumeau\agents::voice_available($jumeau, $context)) {
    // Changes prepared by the assistant at the twin's request: the person decides here, never the twin.
    $zone = html_writer::tag('h3', get_string('voice_title', 'mod_jumeau'), ['class' => 'h6 mb-1']);
    $zone .= html_writer::tag('p', get_string('voice_intro', 'mod_jumeau'), ['class' => 'small text-muted mb-2']);
    $zone .= html_writer::div('', 'mod-jumeau-agents-actions', ['id' => 'mod-jumeau-agents-actions']);
    $zone .= html_writer::span('', 'small text-muted', ['id' => 'mod-jumeau-agents-status']);
    $zone .= html_writer::div('', 'mod-jumeau-agents-log d-flex flex-column gap-2', [
        'id' => 'mod-jumeau-agents-log', 'aria-live' => 'polite']);
    echo html_writer::div($zone, 'mt-3 p-3 border rounded');
    $PAGE->requires->js_call_amd('mod_jumeau/agents', 'voice', [$cm->id]);
    $PAGE->requires->strings_for_js(['agents_assistant', 'agents_thinking', 'agents_confirm', 'agents_cancel',
        'agents_pending', 'agents_pending_destructive', 'agents_cancelled', 'agents_error', 'agents_you'], 'mod_jumeau');
}
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/jumeau/view.php', ['id' => $cm->id]),
    get_string('back', 'mod_jumeau')
), 'mt-3');
echo $OUTPUT->footer();
