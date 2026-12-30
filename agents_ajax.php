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
 * Moodle assistant: question to the agent, confirmation or cancellation of a change, end of the session.
 * Called by amd/src/agents.js; answers JSON (the answer is cleaned HTML, every other text is shown as plain text).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$op = required_param('op', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'jumeau');
$jumeau = $DB->get_record('jumeau', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
require_sesskey();
$context = context_module::instance($cm->id);
require_capability('mod/jumeau:view', $context);

$agents = '\mod_jumeau\agents';
if (!$agents::available($jumeau, $context)) {
    echo json_encode(['error' => get_string('agents_notconfigured', 'mod_jumeau')]);
    exit;
}

try {
    switch ($op) {
        case 'ask':
            $question = trim(required_param('question', PARAM_RAW));
            if ($question === '' || core_text::strlen($question) > 4000) {
                throw new \mod_jumeau\jumeaux_exception(get_string('agents_badquestion', 'mod_jumeau'));
            }
            $result = $agents::ask($cm, $context, $course, $question);
            $answer = $result['answer'] !== '' ? $result['answer'] : get_string('agents_noanswer', 'mod_jumeau');
            $result['answer'] = format_text($answer, FORMAT_MARKDOWN, ['context' => $context]);
            break;
        case 'confirm':
            $result = $agents::confirm($cm, $context, required_param('action', PARAM_ALPHANUMEXT));
            if ($result['done']) {
                // The assistant goes on with the request by itself (next step, or "all done").
                try {
                    $next = $agents::follow_up($cm, $context, $course);
                } catch (\mod_jumeau\jumeaux_exception $e) {
                    $next = null; // The change is done: a failed follow-up must not hide it.
                }
                if ($next) {
                    $answer = $next['answer'] !== '' ? $next['answer'] : get_string('agents_noanswer', 'mod_jumeau');
                    $next['answer'] = format_text($answer, FORMAT_MARKDOWN, ['context' => $context]);
                    $result['followup'] = $next;
                }
            }
            break;
        case 'cancel':
            $result = ['cancelled' => $agents::cancel($cm, $context, required_param('action', PARAM_ALPHANUMEXT))];
            break;
        case 'voice':
            // Activity page polling while the twin talks: a counter read in the database, the changes only when the
            // twin handed a new request to the assistant.
            $seq = $agents::voice_seq($cm);
            $result = ['seq' => $seq];
            if ($seq > optional_param('seq', 0, PARAM_INT)) {
                $result['actions'] = $agents::actions($cm, $context);
            }
            break;
        case 'end':
            $agents::close($cm);
            $result = ['ended' => true];
            break;
        default:
            throw new moodle_exception('invalidparameter');
    }
} catch (\mod_jumeau\jumeaux_exception $e) {
    $result = ['error' => $e->getMessage()]; // Shown as plain text.
}

echo json_encode($result);
