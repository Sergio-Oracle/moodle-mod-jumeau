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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/jumeau/tests/classes/http_mock.php');

use mod_jumeau\tests\http_mock;

/**
 * Moodle assistant: web service, roles, sessions on the MCP server, questions to the RAGFlow agent, confirmations.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_jumeau\agents
 */
final class agents_test extends \advanced_testcase {
    /** @var string Fake MCP server. */
    private const MCP = 'https://203.0.113.30';

    /** @var http_mock HTTP mock. */
    private http_mock $mock;

    /** @var array Last body received by the fake MCP server's /session/open. */
    private array $opened = [];

    /** @var array Next answers of the fake agent, [status, body] or callables (then the default one). */
    private array $ragreplies = [];

    /** @var array[] Changes waiting on the fake MCP server (null: the default one). */
    private ?array $pending = null;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = new http_mock();
        $this->mock
            ->on('POST', '~203\.0\.113\.30/session/open$~', function ($request) {
                $this->opened = json_decode((string) $request->getBody(), true);
                return [200, ['session' => 'ref-' . $this->opened['role'], 'expires_at' => '2030-01-01T00:00:00+00:00',
                    'userid' => 2, 'fullname' => 'X', 'role' => $this->opened['role'], 'header' => 'X-Jumeau-Session']];
            })
            ->on('POST', '~203\.0\.113\.30/session/close$~', [200, ['closed' => true]])
            ->on('POST', '~203\.0\.113\.30/session/actions$~', fn() => [200, ['actions' => $this->pending ?? [
                ['id' => 'act_1-x', 'outil' => 'save_assignment_grade', 'resume' => 'Note 15 pour Awa (TP1)',
                    'destructif' => false, 'expire_at' => '2030-01-01T00:00:00+00:00'],
            ]]])
            ->on('POST', '~203\.0\.113\.30/session/actions/confirm$~', [200, ['statut' => 'faite',
                'resultat' => ['categoryid' => 77, 'name' => 'Banque', 'success' => true, 'warnings' => []]]])
            ->on('POST', '~203\.0\.113\.30/session/actions/cancel$~', [200, ['cancelled' => true]])
            ->on('POST', '~/api/v1/agents/chat/completions$~', fn() => $this->ragreplies ? $this->next_reply()
                : [200, ['code' => 0, 'data' => [
                    'event' => 'message_end', 'session_id' => 'rag-sess-1',
                    'data' => ['content' => '<think>raisonnement</think>Vous avez **2 devoirs**.', 'reference' => []],
                ]]]);
        $this->mock->install();
        set_config('mcpurl', self::MCP, 'mod_jumeau');
        config::set_secret('mcpkey', 'cle-plugin-de-test-0123456789abcdef');
        set_config('agent_etudiant', 'agentetu', 'mod_jumeau');
        set_config('agent_enseignant', 'agentens', 'mod_jumeau');
    }

    /**
     * Next queued answer of the fake agent (a callable is run when the request arrives).
     *
     * @return array [status, body]
     */
    private function next_reply(): array {
        $reply = array_shift($this->ragreplies);
        return is_callable($reply) ? $reply() : $reply;
    }

    /**
     * Course, activity with the assistant on, a student and a teacher.
     *
     * @return array [course, cm, context, student, teacher]
     */
    private function activity(): array {
        $course = $this->getDataGenerator()->create_course();
        $jumeau = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id, 'agents' => 1]);
        $cm = get_coursemodule_from_instance('jumeau', $jumeau->id);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        return [$course, $cm, \context_module::instance($cm->id), $student, $teacher];
    }

    /**
     * Requests received for a path.
     *
     * @param string $regex Address pattern.
     * @return array[]
     */
    private function requests(string $regex): array {
        return array_values(array_filter($this->mock->requests, fn($r) => preg_match($regex, $r['uri'])));
    }

    public function test_service_has_only_present_functions(): void {
        global $DB;
        $service = agents::ensure_service();
        $this->assertSame(agents::SERVICE_NAME, $service->name);
        $this->assertEquals(1, $service->enabled);
        $linked = $DB->get_fieldset_select(
            'external_services_functions',
            'functionname',
            'externalserviceid = ?',
            [$service->id]
        );
        $this->assertContains('core_webservice_get_site_info', $linked);
        $this->assertContains('mod_assign_get_assignments', $linked);
        $present = $DB->get_fieldset_select('external_functions', 'name', '1 = 1');
        $this->assertEmpty(array_diff($linked, $present));
        // Run again: nothing duplicated.
        agents::ensure_service();
        $this->assertCount(count($linked), $DB->get_records(
            'external_services_functions',
            ['externalserviceid' => $service->id]
        ));
    }

    public function test_roles(): void {
        [, , $context, $student, $teacher] = $this->activity();
        $this->assertSame('etudiant', agents::role_for($context, (int) $student->id));
        $this->assertSame('enseignant', agents::role_for($context, (int) $teacher->id));
        $this->assertSame('admin', agents::role_for($context, (int) get_admin()->id));
    }

    public function test_not_configured_without_settings(): void {
        $this->assertTrue(agents::is_configured());
        set_config('mcpurl', '', 'mod_jumeau');
        $this->assertFalse(agents::is_configured());
    }

    public function test_optional_without_mcp(): void {
        global $DB;
        // A site without any MCP setting: the twin works, nothing is created for the assistant.
        foreach (['mcpurl', 'mcpkey', 'mcpkeyhint', 'agent_etudiant', 'agent_enseignant'] as $name) {
            unset_config($name, 'mod_jumeau');
        }
        [, $cm, $context, $student] = $this->activity();
        $jumeau = $DB->get_record('jumeau', ['id' => $cm->instance]);
        $this->setUser($student);
        $this->assertFalse(agents::is_configured());
        $this->assertSame(['agents_missing_settings'], agents::missing());
        $this->assertFalse(agents::available($jumeau, $context));
        $this->assertSame('', agents::status_html());
        $this->assertSame(0, agents::cleanup());
        $this->assertFalse($DB->record_exists('external_services', ['shortname' => agents::SERVICE]));
        $this->assertEmpty($this->mock->requests);
    }

    public function test_hidden_when_webservices_off(): void {
        global $DB, $CFG;
        [, $cm, $context, $student] = $this->activity();
        $jumeau = $DB->get_record('jumeau', ['id' => $cm->instance]);
        $this->setUser($student);
        set_config('enablewebservices', 0);
        set_config('webserviceprotocols', '');
        $this->assertSame(['agents_missing_webservices', 'agents_missing_rest'], agents::missing());
        $this->assertFalse(agents::available($jumeau, $context));
        $this->assertStringContainsString('alert-warning', agents::status_html());
        set_config('enablewebservices', 1);
        set_config('webserviceprotocols', 'rest');
        $this->assertSame([], agents::missing());
        $this->assertTrue(agents::available($jumeau, $context));
        $jumeau->agents = 0; // Turned off in the activity.
        $this->assertFalse(agents::available($jumeau, $context));
    }

    public function test_student_question(): void {
        global $DB;
        [$course, $cm, $context, $student] = $this->activity();
        $this->setUser($student);
        // The change is prepared by the agent while it answers.
        $this->pending = [];
        $this->ragreplies[] = function () {
            $this->pending = null;
            return [200, ['code' => 0, 'data' => ['event' => 'message_end', 'session_id' => 'rag-sess-1',
                'data' => ['content' => '<think>raisonnement</think>Vous avez **2 devoirs**.', 'reference' => []]]]];
        };
        $result = agents::ask($cm, $context, $course, 'Quels devoirs ?');

        $this->assertSame('Vous avez **2 devoirs**.', $result['answer']);
        $this->assertSame(
            [['id' => 'act_1-x', 'summary' => 'Note 15 pour Awa (TP1)', 'destructive' => false]],
            $result['actions']
        );

        // Session opened with a one-hour token of the student, on the student endpoint.
        $this->assertSame('etudiant', $this->opened['role']);
        $this->assertSame(agents::TTL, $this->opened['ttl']);
        $token = $DB->get_record('external_tokens', ['token' => $this->opened['moodle_token']], '*', MUST_EXIST);
        $this->assertEquals($student->id, $token->userid);
        $this->assertEqualsWithDelta(time() + agents::TTL, $token->validuntil, 5);
        $open = $this->requests('~/session/open$~')[0];
        $this->assertSame('Bearer cle-plugin-de-test-0123456789abcdef', $open['auth']);

        // Question sent to the student agent, with the session reference as a header and the course as inputs.
        $rag = json_decode($this->requests('~/agents/chat/completions$~')[0]['body'], true);
        $this->assertSame('agentetu', $rag['agent_id']);
        $this->assertSame(['X-Jumeau-Session' => 'ref-etudiant'], $rag['custom_header']);
        $this->assertSame((string) $course->id, $rag['inputs']['courseid']['value']);
        $this->assertFalse($rag['stream']);
        $this->assertArrayNotHasKey('session_id', $rag);

        // Next question: same MCP session, same RAGFlow conversation.
        agents::ask($cm, $context, $course, 'Et les notes ?');
        $this->assertCount(1, $this->requests('~/session/open$~'));
        $rag2 = json_decode($this->requests('~/agents/chat/completions$~')[1]['body'], true);
        $this->assertSame('rag-sess-1', $rag2['session_id']);
        // The reference is stored encrypted.
        $row = $DB->get_record('jumeau_agent', ['userid' => $student->id, 'cmid' => $cm->id], '*', MUST_EXIST);
        $this->assertStringNotContainsString('ref-etudiant', $row->refenc);

        // The conversation is given back to the agent by the plugin, encrypted at rest.
        $this->assertSame('', $rag['inputs']['historique']['value']);
        $this->assertSame(
            "Personne : Quels devoirs ?\nAssistant : Vous avez **2 devoirs**.\n"
                . "(Préparé dans cette réponse, en attente du bouton « Confirmer » : Note 15 pour Awa (TP1))",
            $rag2['inputs']['historique']['value']
        );
        // A change already waiting is not reported again as prepared by the next answer.
        agents::ask($cm, $context, $course, 'Merci');
        $rag3 = json_decode($this->requests('~/agents/chat/completions$~')[2]['body'], true);
        $this->assertStringEndsWith("Assistant : Vous avez **2 devoirs**.\n(Aucune modification n'a été préparée dans cette "
            . "réponse.)", $rag3['inputs']['historique']['value']);
        $this->assertStringNotContainsString('devoirs', $row->history);
        $this->assertCount(2, agents::history($row));
    }

    public function test_history_is_bounded(): void {
        $history = [];
        for ($i = 1; $i <= 10; $i++) {
            $history[] = ["Question $i", str_repeat('a', 2000)];
        }
        $text = agents::history_text($history);
        $this->assertStringNotContainsString('Question 4', $text);
        $this->assertStringContainsString('Question 5', $text);
        $this->assertSame(agents::HISTORY_TURNS, substr_count($text, 'Personne : '));
        $this->assertStringContainsString('Assistant : ' . str_repeat('a', agents::HISTORY_CHARS) . "\n", $text);
        $none = "\n(Aucune modification n'a été préparée dans cette réponse.)";
        $long = agents::history_text([['Q', str_repeat('b', 3000) . $none]]);
        $this->assertStringEndsWith(str_repeat('b', 10) . $none, $long);
        $this->assertSame('Personne : (note)', agents::history_text([['(note)', '']]));
    }

    public function test_clean_answer(): void {
        $this->assertSame('Bonjour.', agents::clean_answer('<think>je réfléchis</think>Bonjour.'));
        $this->assertSame('Aucune note.', agents::clean_answer('Running the get_grades_table_16 tool...Aucune note.'));
        $this->assertSame('Voici.', agents::clean_answer("<think>Running the get_my_courses_17 tool...</think>\n\nVoici."));
        $this->assertSame('Fin.', agents::clean_answer('raisonnement perdu</think>Fin.'));
        $this->assertSame('', agents::clean_answer('Running the search_my_dateset_0 tool...'));
        $this->assertSame('Je cherche.', agents::clean_answer("Je cherche.\n\n**ERROR**: GENERIC_ERROR - Object of type X"));
    }

    public function test_teacher_confirms_and_cancels(): void {
        [$course, $cm, $context, , $teacher] = $this->activity();
        $this->setUser($teacher);
        agents::ask($cm, $context, $course, 'Mets 15 à Awa');
        $this->assertSame('enseignant', $this->opened['role']);
        $rag = json_decode($this->requests('~/agents/chat/completions$~')[0]['body'], true);
        $this->assertSame('agentens', $rag['agent_id']);

        $done = agents::confirm($cm, $context, 'act_1-x');
        $this->assertTrue($done['done']);
        $body = json_decode($this->requests('~/session/actions/confirm$~')[0]['body'], true);
        $this->assertSame(['session' => 'ref-enseignant', 'action_id' => 'act_1-x'], $body);
        $this->assertTrue(agents::cancel($cm, $context, 'act_1-x'));

        // The agent is told what the person decided.
        agents::ask($cm, $context, $course, 'Et ensuite ?');
        $rag = json_decode($this->requests('~/agents/chat/completions$~')[1]['body'], true);
        $history = $rag['inputs']['historique']['value'];
        $this->assertStringContainsString('a confirmé la modification proposée : elle est faite', $history);
        // The agent learns the number of what was created, instead of guessing it.
        $this->assertStringContainsString('Réponse de Moodle : categoryid : 77 · name : Banque · success : oui', $history);
        $this->assertStringContainsString('a annulé la modification proposée', $history);
    }

    public function test_retry_after_agent_error(): void {
        global $DB;
        [$course, $cm, $context, $student] = $this->activity();
        $this->setUser($student);
        agents::ask($cm, $context, $course, 'Bonjour');
        // The agent prepares a change, then RAGFlow fails: the change is cancelled and the question asked again.
        $this->pending = [];
        $this->ragreplies[] = function () {
            $this->pending = [['id' => 'act_2-y', 'outil' => 'add_forum_discussion', 'resume' => 'Discussion',
                'destructif' => false, 'expire_at' => '2030-01-01T00:00:00+00:00']];
            return [200, ['code' => 0, 'data' => ['session_id' => 'rag-sess-1', 'data' => [
                'content' => "Je cherche.\n\n**ERROR**: GENERIC_ERROR - Object of type AssertionError is not JSON serializable"]]]];
        };
        $result = agents::ask($cm, $context, $course, 'Publie un message');
        $this->assertSame('Vous avez **2 devoirs**.', $result['answer']);
        $calls = $this->requests('~/agents/chat/completions$~');
        $this->assertCount(3, $calls);
        $this->assertSame('rag-sess-1', json_decode($calls[1]['body'], true)['session_id']);
        $this->assertArrayNotHasKey('session_id', json_decode($calls[2]['body'], true), 'nouvelle conversation');
        $cancel = $this->requests('~/session/actions/cancel$~');
        $this->assertCount(1, $cancel);
        $this->assertSame('act_2-y', json_decode($cancel[0]['body'], true)['action_id']);
        $row = $DB->get_record('jumeau_agent', ['cmid' => $cm->id]);
        $this->assertCount(2, agents::history($row));
    }

    public function test_agent_error_twice(): void {
        global $DB;
        [$course, $cm, $context, $student] = $this->activity();
        $this->setUser($student);
        $error = [200, ['code' => 0, 'data' => ['data' => ['content' => '', 'error' => '**ERROR**: GENERIC_ERROR']]]];
        $this->ragreplies = [$error, $error];
        try {
            agents::ask($cm, $context, $course, 'Bonjour');
            $this->fail('exception attendue');
        } catch (jumeaux_exception $e) {
            $this->assertSame(get_string('agents_failed', 'mod_jumeau'), $e->getMessage());
        }
        $this->assertCount(agents::ATTEMPTS, $this->requests('~/agents/chat/completions$~'));
        $this->assertCount(0, agents::history($DB->get_record('jumeau_agent', ['cmid' => $cm->id])));
    }

    public function test_promise_without_change_is_asked_again(): void {
        global $DB;
        [$course, $cm, $context, , $teacher] = $this->activity();
        $this->setUser($teacher);
        $this->pending = [];
        $reply = fn($text) => [200, ['code' => 0, 'data' => ['session_id' => 'rag-sess-1', 'data' => ['content' => $text]]]];
        $this->ragreplies = [
            $reply("**Action préparée** : la question. Un bouton « Confirmer » s'affiche."),
            function () use ($reply) {
                $this->pending = null; // This time the tool was called.
                return $reply('La question est prête : cliquez sur « Confirmer ».');
            },
        ];
        $result = agents::ask($cm, $context, $course, 'Ajoute la question');
        $this->assertSame('La question est prête : cliquez sur « Confirmer ».', $result['answer']);
        $calls = $this->requests('~/agents/chat/completions$~');
        $this->assertCount(2, $calls);
        $this->assertStringContainsString(agents::REMINDER, json_decode($calls[1]['body'], true)['question']);
        $row = $DB->get_record('jumeau_agent', ['cmid' => $cm->id]);
        $this->assertStringContainsString('(Préparé dans cette réponse', agents::history_text(agents::history($row)));

        // Still nothing prepared after the reminder: the promise is not shown.
        $this->pending = [];
        $this->ragreplies = [$reply('Un bouton « Confirmer » s\'affiche.'), $reply('Un bouton « Confirmer » s\'affiche.')];
        $result = agents::ask($cm, $context, $course, 'Encore');
        $this->assertSame(get_string('agents_notprepared', 'mod_jumeau'), $result['answer']);
    }

    public function test_follow_up_after_confirmation(): void {
        [$course, $cm, $context, , $teacher] = $this->activity();
        $this->setUser($teacher);
        agents::ask($cm, $context, $course, 'Crée un quiz avec une question');
        // Another change still waits: nothing is asked yet.
        $this->assertNull(agents::follow_up($cm, $context, $course));
        $this->pending = [];
        $this->assertTrue(agents::confirm($cm, $context, 'act_1-x')['done']);
        $next = agents::follow_up($cm, $context, $course);
        $this->assertSame('Vous avez **2 devoirs**.', $next['answer']);
        $calls = $this->requests('~/agents/chat/completions$~');
        $question = json_decode(end($calls)['body'], true)['question'];
        $this->assertSame(sprintf(agents::FOLLOWUP, 'Crée un quiz avec une question'), $question);
        // The automatic message is not taken for the person's request the next time.
        agents::follow_up($cm, $context, $course);
        $calls = $this->requests('~/agents/chat/completions$~');
        $this->assertStringContainsString('« Crée un quiz avec une question »', json_decode(end($calls)['body'], true)['question']);
    }

    public function test_announces_change(): void {
        $yes = ["Un bouton « Confirmer » s'affiche.", 'Cliquez sur le bouton **Confirmer**.', '**Action préparée :**',
            'Veuillez confirmer cette action via le bouton.', 'Cliquez sur « Confirmer » pour valider.'];
        foreach ($yes as $text) {
            $this->assertTrue(agents::announces_change($text), $text);
        }
        $no = ['Cliquez sur le bouton « Remettre le devoir » dans Moodle.', 'Oui, c\'est confirmé : le message est publié.',
            'Vous avez 2 devoirs.'];
        foreach ($no as $text) {
            $this->assertFalse(agents::announces_change($text), $text);
        }
    }

    public function test_result_text(): void {
        $this->assertSame('quizid : 9 · cmid : 40', agents::result_text(['quizid' => 9, 'cmid' => 40, 'warnings' => []]));
        $this->assertSame('ids : 3 · ids : 4', agents::result_text(['ids' => [3, 4]]));
        $this->assertSame('', agents::result_text(null));
        $this->assertSame(400, \core_text::strlen(agents::result_text(['x' => str_repeat('a', 900)])));
    }

    public function test_role_without_agent(): void {
        [$course, $cm, $context] = $this->activity();
        $this->setAdminUser(); // No administrator agent set.
        $this->expectException(jumeaux_exception::class);
        agents::ask($cm, $context, $course, 'Combien de cours ?');
    }

    public function test_end_and_cleanup(): void {
        global $DB;
        [$course, $cm, $context, $student] = $this->activity();
        $this->setUser($student);
        agents::ask($cm, $context, $course, 'Bonjour');
        $tokens = fn() => $DB->count_records('external_tokens', ['userid' => $student->id]);
        $this->assertSame(1, $tokens());

        agents::close($cm);
        $this->assertSame(0, $tokens());
        $this->assertFalse($DB->record_exists('jumeau_agent', ['cmid' => $cm->id]));
        $this->assertCount(1, $this->requests('~/session/close$~'));

        // An expired session is ended by the task.
        agents::ask($cm, $context, $course, 'Bonjour');
        $DB->set_field('jumeau_agent', 'expires', time() - 10, ['cmid' => $cm->id]);
        $DB->set_field('external_tokens', 'validuntil', time() - 10, ['userid' => $student->id]);
        (new task\cleanup_agents())->execute();
        $this->assertSame(0, $tokens());
        $this->assertFalse($DB->record_exists('jumeau_agent', ['cmid' => $cm->id]));
    }

    public function test_voice_key(): void {
        global $DB;
        [$course, $cm, $context, $student] = $this->activity();
        $jumeau = $DB->get_record('jumeau', ['id' => $cm->instance]);
        $this->setUser($student);
        $this->assertFalse(agents::voice_available($jumeau, $context), 'option désactivée par défaut');
        $DB->set_field('jumeau', 'voiceagents', 1, ['id' => $jumeau->id]);
        $jumeau->voiceagents = 1;
        $this->assertTrue(agents::voice_available($jumeau, $context));

        $this->assertSame(-1, agents::voice_seq($cm));
        $key = agents::voice_key($cm);
        $this->assertMatchesRegularExpression('~^[0-9a-f]{64}$~', $key);
        $this->assertFalse($DB->record_exists('jumeau_voice', ['keyhash' => $key]), 'seule l\'empreinte est gardée');
        $row = agents::voice_row($key);
        $this->assertEquals($student->id, $row->userid);
        $this->assertEquals($cm->id, $row->cmid);
        $this->assertNull(agents::voice_row('autre'));
        $this->assertNull(agents::voice_row(str_repeat('a', 64)));
        $this->assertSame(0, agents::voice_seq($cm));
        $this->assertSame(1, agents::voice_bump($row));
        $this->assertSame(1, agents::voice_seq($cm));

        // A new conversation replaces the key; an expired key stops working and is cleaned up.
        $second = agents::voice_key($cm);
        $this->assertNull(agents::voice_row($key));
        $this->assertNotNull(agents::voice_row($second));
        $DB->set_field('jumeau_voice', 'expires', time() - 1, ['userid' => $student->id]);
        $this->assertNull(agents::voice_row($second));
        $this->assertSame(-1, agents::voice_seq($cm));
        (new task\cleanup_agents())->execute();
        $this->assertFalse($DB->record_exists('jumeau_voice', ['userid' => $student->id]));
    }

    public function test_voice_access_sent_to_the_twin(): void {
        global $DB;
        [$course, $cm, $context, $student] = $this->activity();
        $this->mock->on('POST', '~/api/v1/integration/sessions$~', [201, ['session_id' => 's1', 'join_url' => 'u',
            'expires_at' => '2030-01-01T00:00:00Z']]);
        $jumeau = $DB->get_record('jumeau', ['id' => $cm->instance]);
        $sent = function () {
            $calls = $this->requests('~/integration/sessions$~');
            return json_decode(end($calls)['body'], true);
        };
        conversations::start($jumeau, $cm, $course, $student);
        $this->assertArrayNotHasKey('assistant', $sent(), 'rien sans l\'option');

        $DB->set_field('jumeau', 'voiceagents', 1, ['id' => $jumeau->id]);
        $jumeau->voiceagents = 1;
        $this->setUser($student);
        $DB->delete_records('jumeau_conv'); // The fake platform gives the same session id again.
        conversations::start($jumeau, $cm, $course, $student);
        $assistant = $sent()['assistant'];
        $this->assertStringEndsWith('/mod/jumeau/agents_voice.php', $assistant['url']);
        $this->assertNotNull(agents::voice_row($assistant['key']));
    }

    public function test_spoken(): void {
        $text = agents::spoken("## Notes\n\n| Devoir | Note |\n|---|---|\n| TP1 | **15** |\n\n- Moyenne : \x6015\x60");
        $this->assertStringNotContainsString('*', $text);
        $this->assertStringNotContainsString('|', $text);
        $this->assertStringNotContainsString('#', $text);
        $this->assertStringContainsString('TP1 ; 15', $text);
        $this->assertStringContainsString('Moyenne : 15', $text);
    }

    public function test_mcp_down(): void {
        [$course, $cm, $context, $student] = $this->activity();
        $this->setUser($student);
        set_config('mcpurl', 'https://203.0.113.99', 'mod_jumeau'); // No route: 404.
        try {
            agents::ask($cm, $context, $course, 'Bonjour');
            $this->fail('exception attendue');
        } catch (jumeaux_exception $e) {
            $this->assertSame(get_string('agents_unavailable', 'mod_jumeau'), $e->getMessage());
        }
        global $DB;
        $this->assertSame(0, $DB->count_records('external_tokens', ['userid' => $student->id]), 'jeton retiré');
    }
}
