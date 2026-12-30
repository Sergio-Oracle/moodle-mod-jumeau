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

namespace mod_jumeau;

use core\http_client;
use GuzzleHttp\RequestOptions;

/**
 * Moodle agents (student, teacher, administrator): a RAGFlow agent that uses the Moodle MCP server's tools with the
 * rights of the person who asks.
 *
 * How it works:
 * - the person gets their own Moodle token (service "Agents Jumeaux", valid one hour), so Moodle itself decides what
 *   they may see or change;
 * - the plugin opens a session on the MCP server with that token (server to server) and receives an opaque reference;
 * - the question goes to the RAGFlow agent of the person's role; the reference travels as an HTTP header that RAGFlow
 *   forwards to the MCP server (never shown to the language model);
 * - a change in Moodle is never made by the agent: the MCP server prepares it and the person confirms or cancels it
 *   here.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class agents {
    /** @var string Short name of the Moodle web service used by the agents. */
    public const SERVICE = 'mod_jumeau_agents';

    /** @var int Exchanges of the conversation given back to the agent with each question. */
    public const HISTORY_TURNS = 6;

    /** @var int Characters kept from each earlier answer. */
    public const HISTORY_CHARS = 1500;

    /** @var int Tries of a question when the agent fails on the way (first try included). */
    public const ATTEMPTS = 2;

    /** @var string Message sent to the agent after a confirmed change (%s: the person's request). */
    public const FOLLOWUP = "(Suite automatique : la modification confirmée est faite. Poursuivez la demande de la personne : "
        . "« %s ». S'il reste une étape, préparez-la maintenant en appelant l'outil qui convient ; si tout est fait, dites-le "
        . "en une ou deux phrases.)";

    /** @var string Reminder sent once when an answer promises a change that no tool prepared. */
    public const REMINDER = "(Rappel du système : votre réponse précédente annonçait une modification à confirmer, mais "
        . "aucun outil n'a été appelé et rien n'est préparé. Appelez maintenant l'outil qui prépare cette modification, "
        . "puis répondez.)";

    /** @var string Name of the Moodle web service. */
    public const SERVICE_NAME = 'Agents Jumeaux';

    /** @var int Life of a session and of its Moodle token, seconds (one hour). */
    public const TTL = 3600;

    /** @var string[] Roles, as named on the MCP server. */
    public const ROLES = ['etudiant', 'enseignant', 'admin'];

    /** @var string Header carrying the session reference to the MCP server. */
    public const HEADER = 'X-Jumeau-Session';

    /** @var int Timeout of a call to the MCP server, seconds. */
    private const TIMEOUT = 20;

    /** @var int Timeout of a question to a RAGFlow agent, seconds (it may call several tools). */
    private const AGENT_TIMEOUT = 180;

    /**
     * @var string[] Web service functions used by the MCP server's tools, and to name what a change will touch in its
     * summary. Only those present on this site are added to the service (some come from other plugins).
     */
    public const FUNCTIONS = [
        'block_recentlyaccesseditems_get_recent_items',
        'catégorie_de_question_créer_quiz_local_mcp',
        'core_auth_confirm_user',
        'core_auth_request_password_reset',
        'core_calendar_get_action_events_by_course',
        'core_calendar_get_calendar_events',
        'core_competency_complete_plan',
        'core_competency_count_templates',
        'core_competency_create_competency',
        'core_competency_create_plan',
        'core_competency_create_template',
        'core_competency_list_user_plans',
        'core_competency_read_plan',
        'core_completion_get_course_completion_status',
        'core_contentbank_copy_content',
        'core_course_create_categories',
        'core_course_create_courses',
        'core_course_delete_categories',
        'core_course_edit_module',
        'core_course_get_categories',
        'core_course_get_contents',
        'core_course_get_course_module',
        'core_course_get_courses',
        'core_course_get_enrolled_users_by_cmid',
        'core_course_get_recent_courses',
        'core_course_search_courses',
        'core_course_update_categories',
        'core_course_update_courses',
        'core_customfield_create_category',
        'core_enrol_get_course_enrolment_methods',
        'core_enrol_get_enrolled_users',
        'core_enrol_get_enrolled_users_with_capability',
        'core_enrol_get_users_courses',
        'core_files_get_files',
        'core_grades_get_grade_tree',
        'core_grades_update_grades',
        'core_group_add_group_members',
        'core_group_create_groups',
        'core_group_get_course_groups',
        'core_group_get_groups',
        'core_message_get_blocked_users',
        'core_notes_create_notes',
        'core_notes_get_course_notes',
        'core_question_get_random_question_summaries',
        'core_user_create_users',
        'core_user_delete_users',
        'core_user_get_course_user_profiles',
        'core_user_get_users',
        'core_user_get_users_by_field',
        'core_user_update_users',
        'core_webservice_get_site_info',
        'core_xapi_delete_state',
        'enrol_manual_enrol_users',
        'enrol_manual_unenrol_users',
        'gradereport_grader_get_users_in_report',
        'gradereport_overview_get_course_grades',
        'gradereport_user_get_access_information',
        'gradereport_user_get_grade_items',
        'gradereport_user_get_grades_table',
        'local_mcp_quiz_ajouter_question_au_quiz',
        'local_mcp_quiz_create_multichoice_question',
        'local_mcp_quiz_create_shortanswer_question',
        'local_mcp_quiz_create_truefalse_question',
        'local_mcp_quiz_créer_quiz',
        'mod_assign_get_assignments',
        'mod_assign_get_grades',
        'mod_assign_get_submission_status',
        'mod_assign_get_submissions',
        'mod_assign_list_participants',
        'mod_assign_save_grade',
        'mod_forum_add_discussion',
        'mod_forum_add_discussion_post',
        'mod_forum_get_forum_discussions',
        'mod_forum_get_forums_by_courses',
        'mod_quiz_add_random_questions',
        'mod_quiz_create_grade_item_per_section',
        'mod_quiz_create_grade_items',
        'mod_quiz_delete_grade_items',
        'mod_quiz_delete_overrides',
        'mod_quiz_get_attempt_access_information',
        'mod_quiz_get_attempt_review',
        'mod_quiz_get_combined_review_options',
        'mod_quiz_get_edit_grading_page_data',
        'mod_quiz_get_overrides',
        'mod_quiz_get_quiz_access_information',
        'mod_quiz_get_quiz_feedback_for_grade',
        'mod_quiz_get_quiz_required_qtypes',
        'mod_quiz_get_quizzes_by_courses',
        'mod_quiz_get_reopen_attempt_confirmation',
        'mod_quiz_get_user_attempts',
        'mod_quiz_get_user_best_grade',
        'mod_quiz_reopen_attempt',
        'mod_quiz_save_overrides',
        'mod_quiz_set_question_version',
        'mod_quiz_update_filter_condition',
        'mod_quiz_update_grade_items',
        'mod_quiz_update_slots',
        'mod_resource_get_resources_by_courses',
    ];

    /**
     * Are the agents set up on this site (MCP server and at least one RAGFlow agent)?
     *
     * @return bool
     */
    public static function is_configured(): bool {
        if (config::get('mcpurl') === null || config::secret('mcpkey') === '' || !config::is_configured()) {
            return false;
        }
        foreach (self::ROLES as $role) {
            if (self::agent_id($role) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * What this site still lacks for the assistant ('' entries never returned). Empty when everything is ready.
     * The assistant is optional: nothing else in the plugin depends on it.
     *
     * @return string[] Identifiers of language strings describing what is missing.
     */
    public static function missing(): array {
        global $CFG;
        if (!self::is_configured()) {
            return ['agents_missing_settings'];
        }
        $missing = [];
        if (empty($CFG->enablewebservices)) {
            $missing[] = 'agents_missing_webservices';
        }
        if (!in_array('rest', explode(',', (string) ($CFG->webserviceprotocols ?? '')), true)) {
            $missing[] = 'agents_missing_rest';
        }
        return $missing;
    }

    /**
     * State of the assistant for the settings page: nothing when unused, otherwise ready or what is missing.
     *
     * @return string HTML.
     */
    public static function status_html(): string {
        if (config::get('mcpurl') === null && config::secret('mcpkey') === '') {
            return ''; // Optional feature not used on this site: nothing to report.
        }
        $missing = self::missing();
        if (!$missing) {
            return \html_writer::div(get_string('agents_status_ready', 'mod_jumeau'), 'alert alert-success mt-2 mb-0');
        }
        $items = array_map(fn($id) => get_string($id, 'mod_jumeau'), $missing);
        return \html_writer::div(
            get_string('agents_status_missing', 'mod_jumeau') . \html_writer::alist($items, ['class' => 'mb-0']),
            'alert alert-warning mt-2 mb-0'
        );
    }

    /**
     * Can this person use the assistant in this activity? Never throws: false means the button stays hidden.
     *
     * @param \stdClass $jumeau Activity record.
     * @param \context_module $context Activity context.
     * @return bool
     */
    public static function available(\stdClass $jumeau, \context_module $context): bool {
        if (empty($jumeau->agents)) {
            return false;
        }
        try {
            return !self::missing()
                && self::agent_id(self::role_for($context)) !== ''
                && has_capability('webservice/rest:use', \context_system::instance());
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * RAGFlow agent of a role, '' when none.
     *
     * @param string $role etudiant, enseignant or admin.
     * @return string
     */
    public static function agent_id(string $role): string {
        return trim((string) config::get('agent_' . $role, ''));
    }

    /**
     * Role of a person in a course: site administrator, teacher (can manage the course's activities) or student.
     *
     * @param \context $context Course or activity context.
     * @param int|null $userid Person, null for the current user.
     * @return string
     */
    public static function role_for(\context $context, ?int $userid = null): string {
        if (is_siteadmin($userid)) {
            return 'admin';
        }
        $coursecontext = $context->get_course_context(false) ?: $context;
        if (has_capability('moodle/course:manageactivities', $coursecontext, $userid)) {
            return 'enseignant';
        }
        return 'etudiant';
    }

    /**
     * Create the "Agents Jumeaux" web service if needed and give it the functions present on this site.
     * Never removes anything an administrator added.
     *
     * @return \stdClass The service record.
     */
    public static function ensure_service(): \stdClass {
        global $DB;
        $service = $DB->get_record('external_services', ['shortname' => self::SERVICE]);
        if (!$service) {
            $service = (object) [
                'name' => self::SERVICE_NAME,
                'shortname' => self::SERVICE,
                'enabled' => 1,
                'requiredcapability' => '',
                'restrictedusers' => 0,
                'component' => null,
                'timecreated' => time(),
                'timemodified' => time(),
                'downloadfiles' => 0,
                'uploadfiles' => 0,
            ];
            $service->id = $DB->insert_record('external_services', $service);
        }
        $present = $DB->get_fieldset_select('external_functions', 'name', '1 = 1');
        $linked = $DB->get_fieldset_select(
            'external_services_functions',
            'functionname',
            'externalserviceid = ?',
            [$service->id]
        );
        foreach (array_diff(array_intersect(self::FUNCTIONS, $present), $linked) as $name) {
            $DB->insert_record(
                'external_services_functions',
                (object) ['externalserviceid' => $service->id, 'functionname' => $name]
            );
        }
        return $service;
    }

    /**
     * Current session of the person for this activity, opened when missing or about to expire.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @param \context_module $context Activity context.
     * @return \stdClass Row of jumeau_agent, with the clear reference in ->ref.
     * @throws jumeaux_exception
     */
    public static function session($cm, \context_module $context): \stdClass {
        global $DB, $USER;
        $role = self::role_for($context);
        $row = $DB->get_record('jumeau_agent', ['userid' => $USER->id, 'cmid' => $cm->id]);
        if ($row && $row->expires > time() + 120 && $row->role === $role) {
            $row->ref = self::decrypt($row->refenc);
            if ($row->ref !== '') {
                return $row;
            }
        }
        if ($row) {
            self::close_row($row);
        }
        return self::open((int) $cm->id, $role);
    }

    /**
     * Open a session on the MCP server with a new one-hour token of the current user.
     *
     * @param int $cmid Activity.
     * @param string $role Role.
     * @return \stdClass
     * @throws jumeaux_exception
     */
    private static function open(int $cmid, string $role): \stdClass {
        global $USER, $DB, $SESSION;
        if (self::agent_id($role) === '') {
            throw new jumeaux_exception(get_string('agents_norole', 'mod_jumeau'));
        }
        $service = self::ensure_service();
        $validuntil = time() + self::TTL;
        $token = \core_external\util::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $service,
            (int) $USER->id,
            \context_system::instance(),
            $validuntil,
            trim((string) config::get('mcpiprestriction', '')),
            self::SERVICE_NAME
        );
        $tokenid = (int) $DB->get_field('external_tokens', 'id', ['token' => $token]);
        // Moodle would show this token once on the person's "Security keys" page: it is not meant for them.
        unset($SESSION->webservicenewlycreatedtoken);
        try {
            $data = self::mcp('/session/open', ['role' => $role, 'moodle_token' => $token, 'ttl' => self::TTL]);
        } catch (\Throwable $e) {
            $DB->delete_records('external_tokens', ['id' => $tokenid]);
            throw $e;
        }
        if (empty($data['session'])) {
            $DB->delete_records('external_tokens', ['id' => $tokenid]);
            throw new jumeaux_exception(get_string('agents_unavailable', 'mod_jumeau'));
        }
        $row = (object) ['userid' => (int) $USER->id, 'cmid' => $cmid, 'role' => $role,
            'refenc' => \core\encryption::encrypt((string) $data['session']), 'ragsession' => '', 'history' => null,
            'tokenid' => $tokenid,
            'expires' => $validuntil, 'timecreated' => time()];
        $row->id = $DB->insert_record('jumeau_agent', $row);
        $row->ref = (string) $data['session'];
        return $row;
    }

    /**
     * End the person's session for this activity: closed on the MCP server, token deleted.
     *
     * @param \cm_info|\stdClass $cm Activity.
     */
    public static function close($cm): void {
        global $DB, $USER;
        $row = $DB->get_record('jumeau_agent', ['userid' => $USER->id, 'cmid' => $cm->id]);
        if ($row) {
            self::close_row($row);
        }
    }

    /**
     * Close a stored session (MCP server, token, row).
     *
     * @param \stdClass $row Row of jumeau_agent.
     */
    private static function close_row(\stdClass $row): void {
        global $DB;
        $ref = self::decrypt($row->refenc);
        if ($ref !== '' && $row->expires > time()) {
            try {
                self::mcp('/session/close', ['session' => $ref]);
            } catch (\Throwable $e) {
                debugging('mod_jumeau: session close failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $DB->delete_records('external_tokens', ['id' => $row->tokenid]);
        $DB->delete_records('jumeau_agent', ['id' => $row->id]);
    }

    /**
     * Close the expired sessions and delete the expired tokens of the service.
     *
     * @return int Number of tokens deleted.
     */
    public static function cleanup(): int {
        global $DB;
        $DB->delete_records_select('jumeau_voice', 'expires < ?', [time()]); // Keys of the twin's voice agent.
        if (!$DB->record_exists('jumeau_agent', []) && !$DB->record_exists('external_services', ['shortname' => self::SERVICE])) {
            return 0; // Assistant never used on this site.
        }
        foreach ($DB->get_records_select('jumeau_agent', 'expires < ?', [time()]) as $row) {
            self::close_row($row);
        }
        $serviceid = $DB->get_field('external_services', 'id', ['shortname' => self::SERVICE]);
        if (!$serviceid) {
            return 0;
        }
        $where = 'externalserviceid = ? AND validuntil > 0 AND validuntil < ?';
        $params = [$serviceid, time()];
        $count = $DB->count_records_select('external_tokens', $where, $params);
        $DB->delete_records_select('external_tokens', $where, $params);
        return $count;
    }

    /**
     * Decrypt a stored reference, '' when impossible.
     *
     * @param string $value Encrypted value.
     * @return string
     */
    private static function decrypt(string $value): string {
        try {
            return (string) \core\encryption::decrypt($value);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Ask the agent of the person's role.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @param \context_module $context Activity context.
     * @param \stdClass $course Course.
     * @param string $question Question typed by the person.
     * @return array {answer, actions}
     * @throws jumeaux_exception
     */
    public static function ask($cm, \context_module $context, \stdClass $course, string $question): array {
        global $USER, $DB;
        $session = self::session($cm, $context);
        $datasetid = (string) ($DB->get_field('jumeau_dataset', 'datasetid', ['courseid' => $course->id]) ?: '');
        $inputs = [
            'courseid' => (string) $course->id,
            'cours' => format_string($course->fullname, true, ['context' => $context]),
            'base' => $datasetid,
            'prenom' => (string) $USER->firstname,
            'role' => $session->role,
            // The conversation so far, kept here without the agent's progress notes (which would mislead the model).
            'historique' => self::history_text(self::history($session)),
        ];
        $body = [
            'agent_id' => self::agent_id($session->role),
            'question' => $question,
            'stream' => false,
            'inputs' => array_map(fn($v) => ['type' => 'line', 'value' => $v], $inputs),
            'custom_header' => [self::HEADER => $session->ref],
        ];
        if ((string) $session->ragsession !== '') {
            $body['session_id'] = $session->ragsession;
        }
        // Changes already waiting before this question: a failed attempt must not leave duplicates of the others.
        $before = array_column(self::actions($cm, $context), 'id');
        // The agent may take a while (several tools): do not keep the person's other Moodle pages waiting.
        \core\session\manager::write_close();
        for ($attempt = 1;; $attempt++) {
            $data = self::ragflow($body);
            $result = is_array($data['data'] ?? null) ? $data['data'] : [];
            $content = (string) ($result['data']['content'] ?? '');
            $failed = is_string($data['data'] ?? null) || strpos($content, '**ERROR**') !== false
                || ($content === '' && !empty($result['data']['error']));
            if (!$failed) {
                break;
            }
            // The agent failed on the way (RAGFlow error): once, cancel what it prepared and ask again, in a new
            // conversation since a failed run can leave it unusable.
            if ($attempt >= self::ATTEMPTS) {
                throw new jumeaux_exception(get_string('agents_failed', 'mod_jumeau'));
            }
            foreach (self::actions($cm, $context) as $action) {
                if (!in_array($action['id'], $before, true)) {
                    self::mcp('/session/actions/cancel', ['session' => $session->ref, 'action_id' => $action['id']]);
                }
            }
            unset($body['session_id']);
        }
        if (!empty($result['session_id']) && $result['session_id'] !== $session->ragsession) {
            $DB->set_field('jumeau_agent', 'ragsession', (string) $result['session_id'], ['id' => $session->id]);
        }
        $answer = self::clean_answer($content);
        $actions = self::actions($cm, $context);
        // What was really prepared, so that the agent never takes its own words ("a button is shown") for a fact.
        $new = array_filter($actions, fn($a) => !in_array($a['id'], $before, true));
        if (!$new && self::announces_change($answer)) {
            // The answer promises a "Confirm" button but no tool prepared anything: ask once more, with a reminder,
            // instead of showing a promise that nothing backs.
            $retry = $body;
            unset($retry['session_id']);
            $retry['question'] = $question . "\n\n" . self::REMINDER;
            $data = self::ragflow($retry);
            $result2 = is_array($data['data'] ?? null) ? $data['data'] : [];
            $content2 = (string) ($result2['data']['content'] ?? '');
            if (!is_string($data['data'] ?? null) && strpos($content2, '**ERROR**') === false && $content2 !== '') {
                $answer = self::clean_answer($content2);
                $actions = self::actions($cm, $context);
                $new = array_filter($actions, fn($a) => !in_array($a['id'], $before, true));
            }
            if (!$new && self::announces_change($answer)) {
                $answer = get_string('agents_notprepared', 'mod_jumeau');
            }
        }
        $note = $new ? "\n(Préparé dans cette réponse, en attente du bouton « Confirmer » : "
            . implode(' ; ', array_map(fn($a) => strtok($a['summary'], "\n"), $new)) . ')'
            : "\n(Aucune modification n'a été préparée dans cette réponse.)";
        self::remember($session, $question, $answer . $note);
        return ['answer' => $answer, 'actions' => $actions];
    }

    /**
     * After a confirmed change, let the agent go on with the person's request (next step, or "all done").
     *
     * Nothing is asked while other changes still wait for the person's decision, or when there is no request to go on
     * with. The person never has to type "go on": the request is quoted to the agent, which is far more reliable.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @param \context_module $context Activity context.
     * @param \stdClass $course Course.
     * @return array|null {answer, actions} or null when nothing was asked
     */
    public static function follow_up($cm, \context_module $context, \stdClass $course): ?array {
        if (self::actions($cm, $context)) {
            return null;
        }
        $request = '';
        foreach (array_reverse(self::history(self::session($cm, $context))) as [$question]) {
            if (strpos((string) $question, '(') !== 0) {
                $request = (string) $question;
                break;
            }
        }
        if ($request === '') {
            return null;
        }
        return self::ask($cm, $context, $course, sprintf(self::FOLLOWUP, $request));
    }

    /**
     * Whether an answer tells the person that a change waits for the "Confirm" button.
     *
     * @param string $answer Cleaned answer.
     * @return bool
     */
    public static function announces_change(string $answer): bool {
        return (bool) preg_match('~bouton\W{0,6}(?:\w+\W{1,6}){0,2}confirmer|«\s*\**\s*confirmer\s*\**\s*»|\*\*confirmer\*\*'
            . '|actions? préparées?|confirmer (?:cette|ces) (?:action|modification|création|suppression)~iu', $answer);
    }

    /**
     * Moodle's answer to a change, as short text for the agent ("categoryid : 77 · name : Banque").
     *
     * @param mixed $value Decoded answer.
     * @param string $prefix Key of the enclosing value.
     * @return string
     */
    public static function result_text($value, string $prefix = ''): string {
        $parts = [];
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if ($key === 'warnings' && empty($item)) {
                    continue;
                }
                $name = is_int($key) ? $prefix : ($prefix !== '' ? $prefix . '.' . $key : (string) $key);
                $text = self::result_text($item, $name);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
            $text = implode(' · ', $parts);
        } else if ($value === null || $value === '') {
            return '';
        } else {
            $text = ($prefix !== '' ? $prefix . ' : ' : '') . (is_bool($value) ? ($value ? 'oui' : 'non') : (string) $value);
        }
        return \core_text::substr($text, 0, 400);
    }

    /**
     * Earlier exchanges of the session.
     *
     * @param \stdClass $session Row of jumeau_agent.
     * @return array[] [question, answer] pairs, oldest first.
     */
    public static function history(\stdClass $session): array {
        if (empty($session->history)) {
            return [];
        }
        $list = json_decode(self::decrypt((string) $session->history), true);
        return is_array($list) ? $list : [];
    }

    /**
     * The earlier exchanges as text for the agent ('' at the start of a conversation).
     *
     * @param array[] $history [question, answer] pairs.
     * @return string
     */
    public static function history_text(array $history): string {
        $lines = [];
        foreach (array_slice($history, -self::HISTORY_TURNS) as [$question, $answer]) {
            $lines[] = 'Personne : ' . $question;
            if ((string) $answer !== '') {
                // The note on what was prepared ends the answer: keep it even when the answer is cut.
                $note = '';
                if (preg_match('~\n(\((?:Préparé|Aucune modification)[^\n]*\))$~u', (string) $answer, $m)) {
                    $note = "\n" . $m[1];
                    $answer = \core_text::substr((string) $answer, 0, \core_text::strlen($answer) - \core_text::strlen($note));
                }
                $lines[] = 'Assistant : ' . \core_text::substr((string) $answer, 0, self::HISTORY_CHARS) . $note;
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Add an exchange to the session's history.
     *
     * @param \stdClass $session Row of jumeau_agent.
     * @param string $question What the person said (or a note on what they did).
     * @param string $answer The assistant's answer.
     */
    private static function remember(\stdClass $session, string $question, string $answer): void {
        global $DB;
        $history = array_slice(array_merge(self::history($session), [[$question, $answer]]), -self::HISTORY_TURNS);
        $session->history = \core\encryption::encrypt(json_encode($history, JSON_UNESCAPED_UNICODE));
        $DB->set_field('jumeau_agent', 'history', $session->history, ['id' => $session->id]);
    }

    /**
     * Removes the agent's reasoning and progress notes, keeping only what is meant for the person.
     *
     * @param string $answer Raw content returned by the agent.
     * @return string
     */
    public static function clean_answer(string $answer): string {
        $answer = preg_replace('~<think>.*?</think>~s', '', $answer);
        // A closing tag whose opening was lost: everything before it is reasoning.
        $end = strrpos($answer, '</think>');
        if ($end !== false) {
            $answer = substr($answer, $end + strlen('</think>'));
        }
        $answer = str_replace('<think>', '', $answer);
        // Progress notes such as "Running the get_grades_table_16 tool...".
        $answer = preg_replace('~[ \t]*Running the [\w.\-]+ tool\.\.\.\s*~', "\n", $answer);
        // Never show a technical error to the person.
        $answer = preg_replace('~\*\*ERROR\*\*.*$~m', '', $answer);
        return trim($answer);
    }

    /**
     * Changes waiting for the person's decision.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @param \context_module $context Activity context.
     * @return array[] {id, summary, destructive}
     */
    public static function actions($cm, \context_module $context): array {
        $session = self::session($cm, $context);
        $data = self::mcp('/session/actions', ['session' => $session->ref]);
        $list = [];
        foreach ($data['actions'] ?? [] as $action) {
            $list[] = ['id' => (string) $action['id'], 'summary' => (string) ($action['resume'] ?? ''),
                'destructive' => !empty($action['destructif'])];
        }
        return $list;
    }

    /**
     * Confirm a change: the MCP server makes it in Moodle with the person's token.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @param \context_module $context Activity context.
     * @param string $actionid Change.
     * @return array {done, message}
     */
    public static function confirm($cm, \context_module $context, string $actionid): array {
        $session = self::session($cm, $context);
        try {
            $data = self::mcp('/session/actions/confirm', ['session' => $session->ref, 'action_id' => $actionid]);
        } catch (jumeaux_exception $e) {
            self::remember($session, '(La personne a confirmé la modification proposée, mais Moodle l\'a refusée : '
                . $e->getMessage() . ')', '');
            return ['done' => false, 'message' => $e->getMessage()];
        }
        $done = ($data['statut'] ?? '') === 'faite';
        // Moodle's answer gives the numbers of what was created (category, quiz, question...) for the next step.
        $answer = self::result_text($data['resultat'] ?? null);
        self::remember($session, $done ? '(La personne a confirmé la modification proposée : elle est faite dans Moodle.'
            . ($answer !== '' ? ' Réponse de Moodle : ' . $answer : '') . ')'
            : '(La personne a confirmé la modification proposée, mais Moodle ne l\'a pas faite.)', '');
        return ['done' => $done, 'message' => get_string('agents_done', 'mod_jumeau')];
    }

    /**
     * Cancel a change.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @param \context_module $context Activity context.
     * @param string $actionid Change.
     * @return bool
     */
    public static function cancel($cm, \context_module $context, string $actionid): bool {
        $session = self::session($cm, $context);
        $data = self::mcp('/session/actions/cancel', ['session' => $session->ref, 'action_id' => $actionid]);
        if (!empty($data['cancelled'])) {
            self::remember($session, '(La personne a annulé la modification proposée : rien n\'a été fait.)', '');
        }
        return !empty($data['cancelled']);
    }

    /**
     * Whether the twin of this activity may hand the person's Moodle requests to the assistant (voice option).
     *
     * @param \stdClass $jumeau Activity record.
     * @param \context_module $context Activity context.
     * @return bool
     */
    public static function voice_available(\stdClass $jumeau, \context_module $context): bool {
        return !empty($jumeau->voiceagents) && self::available($jumeau, $context);
    }

    /**
     * New key letting the twin's voice agent ask the assistant for the current user in this activity (one hour).
     * Only its fingerprint is kept; the earlier keys of the person for this activity stop working.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @return string The key, given once to the twin platform.
     */
    public static function voice_key($cm): string {
        global $DB, $USER;
        $key = bin2hex(random_bytes(32));
        $DB->delete_records('jumeau_voice', ['userid' => $USER->id, 'cmid' => $cm->id]);
        $DB->insert_record('jumeau_voice', (object) ['userid' => (int) $USER->id, 'cmid' => (int) $cm->id,
            'keyhash' => hash('sha256', $key), 'seq' => 0, 'expires' => time() + self::TTL, 'timecreated' => time()]);
        return $key;
    }

    /**
     * Valid voice key, null when unknown or expired.
     *
     * @param string $key Key sent by the twin's voice agent.
     * @return \stdClass|null Row of jumeau_voice.
     */
    public static function voice_row(string $key): ?\stdClass {
        global $DB;
        if (!preg_match('~^[0-9a-f]{64}$~', $key)) {
            return null;
        }
        $row = $DB->get_record('jumeau_voice', ['keyhash' => hash('sha256', $key)]);
        return $row && $row->expires > time() ? $row : null;
    }

    /**
     * Note that the twin asked the assistant (the activity page then shows the changes waiting for the person).
     *
     * @param \stdClass $row Row of jumeau_voice.
     * @return int New counter.
     */
    public static function voice_bump(\stdClass $row): int {
        global $DB;
        $seq = (int) $row->seq + 1;
        $DB->set_field('jumeau_voice', 'seq', $seq, ['id' => $row->id]);
        return $seq;
    }

    /**
     * Counter of the twin's requests for the current user in this activity, -1 without a valid voice key.
     *
     * @param \cm_info|\stdClass $cm Activity.
     * @return int
     */
    public static function voice_seq($cm): int {
        global $DB, $USER;
        $row = $DB->get_record('jumeau_voice', ['userid' => $USER->id, 'cmid' => $cm->id]);
        return $row && $row->expires > time() ? (int) $row->seq : -1;
    }

    /**
     * Answer of the assistant as plain text for the voice (no Markdown marks, no tables, bounded).
     *
     * @param string $answer Answer (Markdown).
     * @return string
     */
    public static function spoken(string $answer): string {
        $text = preg_replace('~^\s*\|?\s*:?-{3,}.*$~m', '', $answer); // Table separators.
        $text = preg_replace('~\s*\|\s*~', ' ; ', $text);
        $text = preg_replace("~[*_\x60#>]+~u", '', $text); // Emphasis, code (backquote), titles, quotes.
        $text = preg_replace('~^\s*[-•]\s+~mu', '', $text);
        $text = trim(preg_replace("~[ \t]+~", ' ', preg_replace("~\n{2,}~", "\n", $text)), " ;\n");
        return \core_text::substr($text, 0, 3000);
    }

    /**
     * Call the MCP server (plugin endpoints).
     *
     * @param string $path Endpoint.
     * @param array $payload JSON body.
     * @return array
     * @throws jumeaux_exception
     */
    private static function mcp(string $path, array $payload): array {
        $url = rtrim((string) config::get('mcpurl', ''), '/') . $path;
        [$status, $body] = self::post(
            $url,
            $payload,
            ['Authorization' => 'Bearer ' . config::secret('mcpkey')],
            self::TIMEOUT
        );
        if ($status === 200) {
            return $body;
        }
        $error = (string) ($body['error'] ?? '');
        if ($error === 'action_introuvable_ou_expiree') {
            throw new jumeaux_exception(get_string('agents_actiongone', 'mod_jumeau'));
        }
        if ($status === 502 && !empty($body['message'])) {
            throw new jumeaux_exception(get_string('agents_moodlerefused', 'mod_jumeau', s($body['message'])));
        }
        if ($error === 'pas_administrateur') {
            throw new jumeaux_exception(get_string('agents_notadmin', 'mod_jumeau'));
        }
        throw new jumeaux_exception(get_string('agents_unavailable', 'mod_jumeau'));
    }

    /**
     * Ask a RAGFlow agent.
     *
     * @param array $payload JSON body.
     * @return array
     * @throws jumeaux_exception
     */
    private static function ragflow(array $payload): array {
        $url = rtrim((string) config::get('ragflowurl', ''), '/');
        if (substr($url, -7) === '/api/v1') {
            $url = substr($url, 0, -7);
        }
        [$status, $body] = self::post(
            $url . '/api/v1/agents/chat/completions',
            $payload,
            ['Authorization' => 'Bearer ' . config::secret('ragflowkey')],
            self::AGENT_TIMEOUT
        );
        if ($status !== 200 || ($body['code'] ?? null) !== 0) {
            throw new jumeaux_exception(get_string('agents_failed', 'mod_jumeau'));
        }
        return $body;
    }

    /**
     * POST JSON and decode the answer.
     *
     * @param string $url Address.
     * @param array $payload Body.
     * @param array $headers Headers.
     * @param int $timeout Seconds.
     * @return array [status, decoded body]
     * @throws jumeaux_exception
     */
    private static function post(string $url, array $payload, array $headers, int $timeout): array {
        $client = \core\di::get(http_client::class);
        try {
            $response = $client->request('POST', $url, [
                RequestOptions::JSON => $payload,
                RequestOptions::HEADERS => $headers + ['Accept' => 'application/json'],
                RequestOptions::TIMEOUT => $timeout,
                RequestOptions::HTTP_ERRORS => false,
            ]);
        } catch (\Throwable $e) {
            debugging('mod_jumeau agents: ' . config::http_error_message($e, $url), DEBUG_DEVELOPER);
            throw new jumeaux_exception(get_string('agents_unavailable', 'mod_jumeau'));
        }
        $body = json_decode((string) $response->getBody(), true);
        return [$response->getStatusCode(), is_array($body) ? $body : []];
    }
}
