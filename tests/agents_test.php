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
            ->on('POST', '~203\.0\.113\.30/session/actions$~', [200, ['actions' => [
                ['id' => 'act_1-x', 'outil' => 'save_assignment_grade', 'resume' => 'Note 15 pour Awa (TP1)',
                    'destructif' => false, 'expire_at' => '2030-01-01T00:00:00+00:00'],
            ]]])
            ->on('POST', '~203\.0\.113\.30/session/actions/confirm$~', [200, ['statut' => 'faite', 'resultat' => []]])
            ->on('POST', '~203\.0\.113\.30/session/actions/cancel$~', [200, ['cancelled' => true]])
            ->on('POST', '~/api/v1/agents/chat/completions$~', [200, ['code' => 0, 'data' => [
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
            "Personne : Quels devoirs ?\nAssistant : Vous avez **2 devoirs**.",
            $rag2['inputs']['historique']['value']
        );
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
        $this->assertSame('Personne : (note)', agents::history_text([['(note)', '']]));
    }

    public function test_clean_answer(): void {
        $this->assertSame('Bonjour.', agents::clean_answer('<think>je réfléchis</think>Bonjour.'));
        $this->assertSame('Aucune note.', agents::clean_answer('Running the get_grades_table_16 tool...Aucune note.'));
        $this->assertSame('Voici.', agents::clean_answer("<think>Running the get_my_courses_17 tool...</think>\n\nVoici."));
        $this->assertSame('Fin.', agents::clean_answer('raisonnement perdu</think>Fin.'));
        $this->assertSame('', agents::clean_answer('Running the search_my_dateset_0 tool...'));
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
        $this->assertStringContainsString('a annulé la modification proposée', $history);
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
