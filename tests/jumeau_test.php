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
require_once($CFG->dirroot . '/mod/jumeau/lib.php');

use mod_jumeau\tests\http_mock;

/**
 * Teacher's twin: platform client, conversations, completion, course documents, deletion.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_jumeau\jumeaux_client
 * @covers     \mod_jumeau\conversations
 * @covers     \mod_jumeau\rag\sources
 * @covers     \mod_jumeau\completion\custom_completion
 */
final class jumeau_test extends \advanced_testcase {
    /** @var http_mock HTTP double for the platform and RAGFlow. */
    private http_mock $mock;

    /** @var array[] Sessions the fake platform returns. */
    private array $sessions = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = new http_mock();
        $this->mock
            ->on('POST', '~/api/v1/integration/sessions$~', [201, ['session_id' => 'sess1',
                'join_url' => 'https://203.0.113.20/embed/sess1?t=jeton', 'expires_at' => '2030-01-01T00:00:00Z']])
            ->on('GET', '~/api/v1/integration/sessions\?~', function () {
                return [200, $this->sessions];
            })
            ->on('DELETE', '~/api/v1/integration/sessions\?~', [200, ['deleted' => 2]])
            ->on('GET', '~/api/v1/integration/personas\?owner_email=~', [200, [['id' => 'p9', 'name' => 'Prof',
                'description' => '', 'owner_name' => 'Prof X', 'owner_email' => 'prof@example.edu', 'ready' => true,
                'greeting' => 'Bonjour']]])
            ->on('GET', '~/api/v1/integration/personas/nophoto/portrait$~', [404, ['detail' => 'Pas de photo']])
            ->on('POST', '~/api/v1/integration/login-link$~', [200, ['url' => 'https://203.0.113.20/api/v1/integration/login?t=x',
                'expires_at' => '2030-01-01T00:00:00Z']]);
        $this->mock->install();
    }

    /**
     * The client sends the site key in X-API-Key and maps the platform's errors.
     */
    public function test_client(): void {
        $client = config::platform();
        $twins = $client->twins('prof@example.edu');
        $this->assertSame('p9', $twins[0]['id']);
        $call = $this->mock->calls('GET', '~/integration/personas~')[0];
        $this->assertSame(['jn_testkey_platform_1234'], $call['headers']['X-API-Key']);
        $this->assertNull($client->portrait('nophoto'));
        $this->assertStringContainsString('/integration/login?t=', $client->login_link('prof@example.edu', 'Prof X'));
        $this->assertSame('https://twins.example.edu', jumeaux_client::normalize_url('https://twins.example.edu/api/v1/'));

        $refused = new http_mock();
        $refused->on('GET', '~/integration/personas~', [401, ['detail' => 'Cle invalide']])->install(false);
        try {
            config::platform()->twins();
            $this->fail('error expected');
        } catch (jumeaux_exception $e) {
            $this->assertSame(401, $e->status);
            $this->assertSame(get_string('error_platformkey', 'mod_jumeau'), $e->a);
        }
    }

    /**
     * Opening a conversation: opaque student reference, first name, course knowledge base, transcript setting.
     */
    public function test_start_conversation(): void {
        global $DB, $SITE;
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Introduction au droit']);
        $jumeau = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id, 'transcript' => 1,
            'contact' => "  prof.diallo@example.edu \n 77 000 00 00 "]);
        $cm = get_coursemodule_from_instance('jumeau', $jumeau->id);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Aminata', 'email' => 'aminata@example.edu']);
        // Course already indexed by this plugin.
        $DB->insert_record('jumeau_dataset', (object) ['courseid' => $course->id, 'datasetid' => 'ds42', 'timecreated' => time()]);
        $DB->insert_record('jumeau_doc', (object) ['courseid' => $course->id, 'itemkey' => 'k', 'filename' => 'cours.pdf',
            'contenthash' => 'h', 'filesize' => 1, 'datasetid' => 'ds42', 'documentid' => 'd1', 'status' => 'ready']);

        $link = conversations::start($jumeau, $cm, $course, $user);
        $this->assertSame('https://203.0.113.20/embed/sess1?t=jeton', $link);
        $sent = json_decode($this->mock->calls('POST', '~/integration/sessions$~')[0]['body'], true);
        $this->assertSame('persona1', $sent['persona_id']);
        $this->assertSame('Aminata', $sent['learner_name']);
        $this->assertSame(conversations::learner_ref((int) $user->id), $sent['learner_ref']);
        $this->assertStringNotContainsString('aminata', json_encode($sent)); // No e-mail address sent.
        $this->assertDoesNotMatchRegularExpression('/^' . $user->id . '$/', $sent['learner_ref']);
        $this->assertSame((string) $cm->id, $sent['activity_ref']);
        $this->assertSame('Introduction au droit', $sent['course_name']);
        $this->assertSame(format_string($SITE->fullname), $sent['institution']);
        $this->assertTrue($sent['transcript']);
        // Teacher's contact details (given by the twin only on request), on one line.
        $this->assertSame('prof.diallo@example.edu 77 000 00 00', $sent['contact']);
        $this->assertSame(['ds42'], $sent['rag']['dataset_ids']);
        $this->assertSame('ragflow-testkey-1234', $sent['rag']['api_key']);
        $this->assertTrue($DB->record_exists('jumeau_conv', ['sessionid' => 'sess1', 'userid' => $user->id]));

        // Nothing indexed yet, or an activity that does not use the course: no knowledge base sent.
        $other = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id, 'usecourse' => 0]);
        $this->mock->on('POST', '~/api/v1/integration/sessions$~', [201, ['session_id' => 'sess2', 'join_url' => 'u',
            'expires_at' => 'x']]);
        $DB->delete_records('jumeau_conv');
        conversations::start($other, get_coursemodule_from_instance('jumeau', $other->id), $course, $user);
        $calls = $this->mock->calls('POST', '~/integration/sessions$~');
        $this->assertNull(json_decode(end($calls)['body'], true)['rag']);
    }

    /**
     * Figures read back from the platform drive completion (minutes of conversation).
     */
    public function test_refresh_and_completion(): void {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $CFG->enablecompletion = 1;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $jumeau = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id, 'completion' => 2,
            'completionminutes' => 5]);
        $cm = get_coursemodule_from_instance('jumeau', $jumeau->id);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        conversations::start($jumeau, $cm, $course, $user);
        $cminfo = get_fast_modinfo($course)->get_cm($cm->id);
        $rule = new completion\custom_completion($cminfo, (int) $user->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $rule->get_state('completionminutes'));

        $this->sessions = [['id' => 'sess1', 'duration_s' => 360, 'turns' => 4, 'unanswered' => 1, 'mode' => 'voice',
            'ended_at' => '2026-11-08T10:00:00Z', 'transcript' => false, 'exchanges' => []]];
        conversations::refresh((int) $jumeau->id);
        $row = $DB->get_record('jumeau_conv', ['sessionid' => 'sess1']);
        $this->assertSame(360, (int) $row->duration);
        $this->assertSame('voice', $row->mode);
        $this->assertSame(1, (int) $row->ended);
        $this->assertSame(6, conversations::minutes((int) $jumeau->id, (int) $user->id));
        $this->assertSame(COMPLETION_COMPLETE, $rule->get_state('completionminutes'));
        $state = (new \completion_info($course))->get_data($cminfo, false, $user->id)->completionstate;
        $this->assertSame(COMPLETION_COMPLETE, (int) $state);
    }

    /**
     * Retention period and deleted activity: conversations are deleted on the platform.
     */
    public function test_expire_and_delete(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $jumeau = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id, 'retentiondays' => 30]);
        $cm = get_coursemodule_from_instance('jumeau', $jumeau->id);
        $this->assertSame(2, conversations::expire($DB->get_record('jumeau', ['id' => $jumeau->id])));
        $uri = urldecode($this->mock->calls('DELETE', '~/integration/sessions~')[0]['uri']);
        $this->assertStringContainsString('activity_ref=' . $cm->id, $uri);
        $this->assertMatchesRegularExpression('~before=\d{4}-\d\d-\d\dT~', $uri);

        $this->assertSame(0, conversations::expire((object) ['id' => $jumeau->id, 'course' => $course->id, 'retentiondays' => 0]));

        $DB->insert_record('jumeau_conv', (object) ['jumeauid' => $jumeau->id, 'userid' => 2, 'sessionid' => 'x']);
        jumeau_delete_instance($jumeau->id);
        $this->assertFalse($DB->record_exists('jumeau_conv', ['jumeauid' => $jumeau->id]));
        $this->assertCount(2, $this->mock->calls('DELETE', '~/integration/sessions~'));
    }

    /**
     * The knowledge base of the RAGFlow AI provider is reused when it covers the course on the same engine.
     */
    public function test_reuse_provider_knowledge_base(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id]);
        $this->assertSame([(int) $course->id], rag\sources::courses_to_index());
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('aiprovider_ragflow_dataset')) {
            $this->markTestSkipped('aiprovider_ragflow is not installed on this site.');
        }
        $DB->insert_record('aiprovider_ragflow_dataset', (object) ['courseid' => $course->id, 'datasetid' => 'theirs',
            'timecreated' => time()]);
        $DB->insert_record('aiprovider_ragflow_doc', (object) ['courseid' => $course->id, 'itemkey' => 'k', 'filename' => 'f',
            'contenthash' => 'h', 'filesize' => 1, 'datasetid' => 'theirs', 'documentid' => 'd', 'status' => 'ready']);
        set_config('ragflowurl', http_mock::URL . '/', 'aiprovider_ragflow');
        $this->assertSame(['theirs'], rag\sources::datasets((int) $course->id));
        $this->assertSame([], rag\sources::courses_to_index()); // Not sent twice.
        $this->assertSame('provider', rag\sources::state((int) $course->id)['source']);

        set_config('ragflowurl', 'https://another-engine.example.edu', 'aiprovider_ragflow');
        $this->assertSame([], rag\sources::datasets((int) $course->id)); // Another engine: not reusable.
        set_config('ragflowurl', http_mock::URL, 'aiprovider_ragflow');
        set_config('reuseprovider', 0, 'mod_jumeau');
        $this->assertSame([], rag\sources::datasets((int) $course->id)); // Option off.
    }

    /**
     * Creating an activity that uses the course queues its indexing.
     */
    public function test_add_instance_queues_indexing(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id]);
        $tasks = \core\task\manager::get_adhoc_tasks(task\sync_course::class);
        $this->assertCount(1, $tasks);
        $this->assertSame((int) $course->id, (int) reset($tasks)->get_custom_data()->courseid);
    }

    /**
     * The teacher answers a question the course did not answer: every student who asked it gets the answer in
     * their conversation (platform) and a notification; the teacher never learns who asked.
     */
    public function test_teacher_answers_unanswered_question(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $jumeau = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('jumeau', $jumeau->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $students = [];
        foreach (['sessA', 'sessB', 'sessC'] as $sid) {
            $students[$sid] = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $DB->insert_record('jumeau_conv', (object) ['jumeauid' => $jumeau->id, 'userid' => $students[$sid]->id,
                'sessionid' => $sid, 'duration' => 0, 'turns' => 0, 'unanswered' => 0, 'ended' => 0,
                'timecreated' => time(), 'timemodified' => time()]);
        }
        $ex = fn($i, $q, $covered, $extra = []) => ['index' => $i, 'question' => $q, 'covered' => $covered] + $extra;
        $sessions = [
            ['id' => 'sessA', 'exchanges' => [
                $ex(0, 'Quand a lieu l\'examen ?', false),
                $ex(1, 'Qu\'est-ce qu\'un routeur ?', true),
            ]],
            ['id' => 'sessB', 'exchanges' => [$ex(0, 'Bonjour', true), $ex(1, '  quand a lieu   l\'examen ? ', false)]],
            ['id' => 'sessC', 'exchanges' => [$ex(0, 'Faut-il un TP noté ?', false, ['reply' => 'Oui, un seul.',
                'reply_at' => '2026-12-09T10:00:00+00:00', 'reply_seen_at' => '2026-12-09T10:05:00+00:00'])]],
        ];
        $groups = conversations::unanswered($sessions);
        $this->assertCount(2, $groups);
        [$exam, $tp] = array_values($groups);
        // Same question (spaces and case aside), asked by two students.
        $this->assertSame([['sessA', 0], ['sessB', 1]], $exam['targets']);
        $this->assertSame(2, $exam['total']);
        $this->assertNull($exam['reply']);
        $this->assertSame('Oui, un seul.', $tp['reply']);
        $this->assertSame(1, $tp['seen']);

        $this->mock->on('POST', '~/exchanges/\d+/reply$~', [200, ['index' => 0, 'question' => 'q', 'covered' => false]]);
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        $count = conversations::reply(
            $jumeau,
            $cm,
            $exam['targets'],
            'Le 15 janvier, salle 3.',
            $teacher,
            $exam['question']
        );
        $this->assertSame(2, $count);
        $calls = $this->mock->calls('POST', '~/reply$~');
        $this->assertCount(2, $calls);
        $this->assertStringContainsString('/integration/sessions/sessA/exchanges/0/reply', $calls[0]['uri']);
        $this->assertStringContainsString('/integration/sessions/sessB/exchanges/1/reply', $calls[1]['uri']);
        $body = json_decode($calls[0]['body'], true);
        $this->assertSame('Le 15 janvier, salle 3.', $body['text']);
        $this->assertSame(fullname($teacher), $body['teacher']);
        $messages = $sink->get_messages();
        $this->assertEqualsCanonicalizing(
            [$students['sessA']->id, $students['sessB']->id],
            array_map(fn($m) => $m->useridto, $messages)
        );
        $this->assertSame('teacherreply', $messages[0]->eventtype);
        $this->assertStringContainsString('Le 15 janvier, salle 3.', $messages[0]->fullmessage);
        // Real line breaks, never a written "\n" (seen on a site: "...:\n\n« question »\n\n...").
        $this->assertStringNotContainsString('\\n', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('\\n', $messages[0]->fullmessagehtml);
        $this->assertStringContainsString("\n\n", $messages[0]->fullmessage);
        $this->assertStringContainsString('<strong>', $messages[0]->fullmessagehtml);
        $this->assertStringContainsString('Le 15 janvier, salle 3.', $messages[0]->fullmessagehtml);
        $sink->close();
    }
}
