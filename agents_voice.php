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
 * Called by the twin's voice agent (server to server): a spoken request of the person, handed to their assistant.
 *
 * The key, given to the twin platform when the conversation opened, stands for one person in one activity for one
 * hour. The assistant only prepares changes: they wait for the person's "Confirm" button on the activity page.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

$CFG->debugdisplay = 0; // Notices go to the log: the answer must stay valid JSON.

/**
 * Send the answer and stop.
 *
 * @param int $status HTTP status.
 * @param array $body JSON body.
 */
function mod_jumeau_voice_reply(int $status, array $body): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

ob_start();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    mod_jumeau_voice_reply(405, ['error' => 'method']);
}
$input = json_decode((string) file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];
$row = \mod_jumeau\agents::voice_row((string) ($input['key'] ?? ''));
if (!$row) {
    mod_jumeau_voice_reply(401, ['error' => 'key']);
}
$question = trim((string) ($input['question'] ?? ''));
if ($question === '' || core_text::strlen($question) > 2000) {
    mod_jumeau_voice_reply(400, ['error' => 'question']);
}

$user = core_user::get_user($row->userid);
if (!$user || $user->deleted || $user->suspended || $user->auth === 'nologin') {
    mod_jumeau_voice_reply(403, ['error' => 'user']);
}
try {
    [$course, $cm] = get_course_and_cm_from_cmid($row->cmid, 'jumeau');
} catch (\Throwable $e) {
    mod_jumeau_voice_reply(403, ['error' => 'activity']);
}
\core\session\manager::set_user($user);
// Same checks as the activity page: the person must still see the activity and be allowed to talk with the twin.
$cm = get_fast_modinfo($course, $user->id)->get_cm($cm->id);
$context = context_module::instance($cm->id);
$jumeau = $DB->get_record('jumeau', ['id' => $cm->instance], '*', MUST_EXIST);
if (!$cm->uservisible || !has_capability('mod/jumeau:talk', $context) || !\mod_jumeau\agents::voice_available($jumeau, $context)) {
    mod_jumeau_voice_reply(403, ['error' => 'access']);
}

try {
    $result = \mod_jumeau\agents::ask($cm, $context, $course, $question);
} catch (\mod_jumeau\jumeaux_exception $e) {
    mod_jumeau_voice_reply(200, ['error' => $e->getMessage()]);
}
$pending = array_map(fn($a) => [
    'summary' => (string) strtok((string) $a['summary'], "\n"),
    'destructive' => !empty($a['destructive']),
], $result['actions']);
if ($pending) {
    \mod_jumeau\agents::voice_bump($row); // The activity page shows the changes waiting for the person.
}
mod_jumeau_voice_reply(200, [
    'answer' => \mod_jumeau\agents::spoken($result['answer']),
    'pending' => $pending,
]);
