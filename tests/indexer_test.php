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

use mod_jumeau\rag\ragflow_exception;
use mod_jumeau\tests\http_mock;

/**
 * Tests of the synchronisation engine.
 *
 * @package    mod_jumeau
 * @category   test
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_jumeau\rag\indexer
 */
final class indexer_test extends \advanced_testcase {
    /** @var http_mock HTTP double. */
    private http_mock $mock;
    /** @var array Documents RAGFlow reports when a knowledge base is listed. */
    private array $remote = [];

    /**
     * Course with files and a configured fake RAGFlow.
     *
     * @param string[] $filenames Files to create (one File activity each).
     * @return \stdClass Course.
     */
    private function setup_course(array $filenames): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        foreach ($filenames as $filename) {
            $this->add_file($course, $filename);
        }
        $this->mock = (new http_mock())->healthy_ragflow($this->remote);
        $this->mock->install();
        return $course;
    }

    /**
     * Add a File activity.
     *
     * @param \stdClass $course Course.
     * @param string $filename File name.
     * @param string $content Content.
     * @return \stdClass Activity.
     */
    private function add_file(\stdClass $course, string $filename, string $content = 'data'): \stdClass {
        $cm = $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'name' => $filename]);
        $this->set_content($cm, $filename, $content);
        return $cm;
    }

    /**
     * Replace the file of a File activity.
     *
     * @param \stdClass $cm Activity.
     * @param string $filename File name.
     * @param string $content Content.
     */
    private function set_content(\stdClass $cm, string $filename, string $content): void {
        $context = \context_module::instance($cm->cmid);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_resource', 'content', 0);
        $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_resource', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => $filename], $content);
    }

    /**
     * A simulation reads Moodle and RAGFlow's side is never touched.
     */
    public function test_dry_run_writes_nothing(): void {
        global $DB;
        $course = $this->setup_course(['a.pdf', 'b.txt']);
        $report = rag\indexer::sync_course($course->id, true);
        $this->assertEqualsCanonicalizing(['a.pdf', 'b.txt'], $report['to_add']);
        $this->assertSame([], $this->mock->requests);
        $this->assertSame(0, $DB->count_records('jumeau_doc'));
        $this->assertSame(0, $DB->count_records('jumeau_dataset'));
    }

    /**
     * Documents are uploaded and parsed once; a second pass does nothing.
     */
    public function test_sync_uploads_then_is_idempotent(): void {
        global $DB;
        $course = $this->setup_course(['a.pdf', 'b.txt']);
        $report = rag\indexer::sync_course($course->id, false);
        $this->assertSame(2, $report['sent']);
        $this->assertSame([], $report['errors']);
        $this->assertCount(1, $this->mock->calls('POST', '~/api/v1/datasets$~'));
        $this->assertCount(2, $this->mock->calls('POST', '~/ds1/documents$~'));
        $this->assertCount(2, $this->mock->calls('POST', '~/parse$~'));
        $rows = $DB->get_records('jumeau_doc', ['courseid' => $course->id]);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame('indexing', $row->status);
            $this->assertSame('ds1', $row->datasetid);
        }
        $dataset = $DB->get_record('jumeau_dataset', ['courseid' => $course->id]);
        $this->assertSame('ds1', $dataset->datasetid);

        $before = count($this->mock->requests);
        $again = rag\indexer::sync_course($course->id, false);
        $this->assertSame(0, $again['sent']);
        $this->assertSame(2, $again['unchanged']);
        $this->assertCount($before, $this->mock->requests, 'no request when nothing changed');
    }

    /**
     * A replaced file is sent again and the old version is removed afterwards.
     */
    public function test_replaced_file_is_sent_again(): void {
        global $DB;
        $course = $this->setup_course([]);
        $cm = $this->add_file($course, 'cours.pdf', 'version 1');
        rag\indexer::sync_course($course->id, false);
        $first = $DB->get_record('jumeau_doc', ['courseid' => $course->id]);

        $this->set_content($cm, 'cours.pdf', 'version 2, longer');
        $plan = rag\indexer::plan($course->id);
        $this->assertCount(1, $plan['update']);
        $report = rag\indexer::sync_course($course->id, false);
        $this->assertSame(1, $report['sent']);
        $second = $DB->get_record('jumeau_doc', ['courseid' => $course->id]);
        $this->assertNotSame($first->documentid, $second->documentid);
        $this->assertSame('indexing', $second->status);
        $deleted = $this->mock->calls('DELETE', '~/documents$~');
        $this->assertCount(1, $deleted);
        $this->assertStringContainsString($first->documentid, $deleted[0]['body']);
        $this->assertSame(1, $DB->count_records('jumeau_doc'));
    }

    /**
     * An activity that becomes hidden or is deleted leaves RAGFlow.
     */
    public function test_hidden_activity_is_removed(): void {
        global $DB;
        $course = $this->setup_course([]);
        $keep = $this->add_file($course, 'garde.pdf');
        $hide = $this->add_file($course, 'cache.pdf');
        rag\indexer::sync_course($course->id, false);
        $this->assertSame(2, $DB->count_records('jumeau_doc'));

        set_coursemodule_visible($hide->cmid, 0);
        rebuild_course_cache($course->id, true);
        $report = rag\indexer::sync_course($course->id, false);
        $this->assertSame(1, $report['removed']);
        $this->assertSame(['garde.pdf'], array_column($DB->get_records('jumeau_doc'), 'filename'));
        $this->assertCount(1, $this->mock->calls('DELETE', '~/documents$~'));

        course_delete_module($keep->cmid);
        $this->assertSame(1, rag\indexer::sync_course($course->id, false)['removed']);
        $this->assertSame(0, $DB->count_records('jumeau_doc'));
    }

    /**
     * The per-call limit leaves the rest for the next call.
     */
    public function test_upload_limit(): void {
        $course = $this->setup_course(['a.pdf', 'b.pdf', 'c.pdf']);
        $report = rag\indexer::sync_course($course->id, false, 1);
        $this->assertSame(1, $report['sent']);
        $this->assertSame(2, $report['remaining']);
        $this->assertSame(2, rag\indexer::sync_course($course->id, false)['sent']);
    }

    /**
     * One file in error does not stop the others and leaves no trace in Moodle.
     */
    public function test_failing_file_is_isolated(): void {
        global $DB;
        $course = $this->setup_course(['bon.pdf', 'mauvais.pdf']);
        $remote = [];
        $this->mock = (new http_mock())
            ->on('POST', '~/ds1/documents$~', fn($request) => str_contains((string) $request->getBody(), 'mauvais.pdf')
                ? http_mock::fail('unsupported file') : http_mock::ok([['id' => 'docok']]));
        $this->mock->healthy_ragflow($remote);
        $this->mock->install(false);
        $report = rag\indexer::sync_course($course->id, false);
        $this->assertSame(1, $report['sent']);
        $this->assertCount(1, $report['errors']);
        $this->assertSame('mauvais.pdf', $report['errors'][0]['file']);
        $this->assertSame(['bon.pdf'], array_column($DB->get_records('jumeau_doc'), 'filename'));
    }

    /**
     * A knowledge base name already taken gets a unique name.
     */
    public function test_dataset_name_collision(): void {
        $course = $this->setup_course(['a.pdf']);
        $calls = 0;
        $remote = [];
        $this->mock = (new http_mock())->on('POST', '~/api/v1/datasets$~', function () use (&$calls) {
            return ++$calls === 1 ? http_mock::fail('Dataset name already exists') : http_mock::ok(['id' => 'ds1']);
        });
        $this->mock->healthy_ragflow($remote);
        $this->mock->install(false);
        $this->assertSame(1, rag\indexer::sync_course($course->id, false)['sent']);
        $this->assertSame(2, $calls);
    }

    /**
     * Indexing states reported by RAGFlow are followed: ready, OCR retry, transient retry, failure, vanished.
     */
    public function test_refresh_status(): void {
        global $DB;
        $course = $this->setup_course([]);
        $make = function (string $docid, string $layout = 'Plain Text', int $attempts = 0) use ($DB, $course) {
            return $DB->insert_record('jumeau_doc', (object) [
                'courseid' => $course->id, 'itemkey' => 'k' . $docid, 'filename' => "$docid.pdf", 'contenthash' => 'h',
                'filesize' => 1, 'datasetid' => 'ds1', 'documentid' => $docid, 'status' => 'indexing', 'layout' => $layout,
                'chunks' => 0, 'attempts' => $attempts, 'timecreated' => time(), 'timemodified' => time()]);
        };
        $ids = [
            'ready' => $make('d_ready'), 'ocr' => $make('d_ocr'), 'noocr' => $make('d_noocr', 'DeepDOC'),
            'transient' => $make('d_transient'), 'tired' => $make('d_tired', 'Plain Text', 3),
            'broken' => $make('d_broken'), 'gone' => $make('d_gone'), 'running' => $make('d_running'),
        ];
        $this->remote = [
            ['id' => 'd_ready', 'run' => 'DONE', 'chunk_count' => 5],
            ['id' => 'd_ocr', 'run' => 'DONE', 'chunk_count' => 0],
            ['id' => 'd_noocr', 'run' => 'DONE', 'chunk_count' => 0],
            ['id' => 'd_transient', 'run' => 'FAIL', 'progress_msg' => 'Connection timed out'],
            ['id' => 'd_tired', 'run' => 'FAIL', 'progress_msg' => 'Connection timed out'],
            ['id' => 'd_broken', 'run' => 'FAIL', 'progress_msg' => 'File is password protected'],
            ['id' => 'd_running', 'run' => 'RUNNING'],
        ];
        $counts = rag\indexer::refresh_status();
        $this->assertSame(8, $counts['checked']);

        $row = fn($key) => $DB->get_record('jumeau_doc', ['id' => $ids[$key]]);
        $this->assertSame('ready', $row('ready')->status);
        $this->assertSame(5, (int) $row('ready')->chunks);
        $this->assertSame('indexing', $row('ocr')->status);
        $this->assertSame('DeepDOC', $row('ocr')->layout, 'a scanned PDF is retried with OCR');
        $this->assertCount(1, $this->mock->calls('PATCH', '~/d_ocr$~'));
        $this->assertSame('failed', $row('noocr')->status);
        $this->assertSame('indexing', $row('transient')->status);
        $this->assertSame(1, (int) $row('transient')->attempts, 'transient errors are retried');
        $this->assertSame('failed', $row('tired')->status, 'after three retries the failure is shown');
        $this->assertStringContainsString('3', $row('tired')->error);
        $this->assertSame('failed', $row('broken')->status);
        $this->assertStringContainsString('password', $row('broken')->error);
        $this->assertFalse($DB->record_exists('jumeau_doc', ['id' => $ids['gone']]));
        $this->assertSame('indexing', $row('running')->status);
        $this->assertSame(3, rag\indexer::refresh_status()['checked'], 'documents still indexing are checked again');
    }

    /**
     * Failed documents are relaunched.
     */
    public function test_retry_failed(): void {
        global $DB;
        $course = $this->setup_course([]);
        $id = $DB->insert_record('jumeau_doc', (object) [
            'courseid' => $course->id, 'itemkey' => 'k', 'filename' => 'f.pdf', 'contenthash' => 'h', 'filesize' => 1,
            'datasetid' => 'ds1', 'documentid' => 'dx', 'status' => 'failed', 'layout' => 'Plain Text', 'chunks' => 0,
            'attempts' => 3, 'error' => 'x', 'timecreated' => time(), 'timemodified' => time()]);
        $this->assertSame(1, rag\indexer::retry_failed());
        $row = $DB->get_record('jumeau_doc', ['id' => $id]);
        $this->assertSame('indexing', $row->status);
        $this->assertSame(0, (int) $row->attempts);
    }

    /**
     * Forgetting a course deletes its knowledge base and traces.
     */
    public function test_remove_course(): void {
        global $DB;
        $course = $this->setup_course(['a.pdf']);
        rag\indexer::sync_course($course->id, false);
        rag\indexer::remove_course($course->id);
        $this->assertCount(1, $this->mock->calls('DELETE', '~/api/v1/datasets$~'));
        $this->assertSame(0, $DB->count_records('jumeau_doc'));
        $this->assertSame(0, $DB->count_records('jumeau_dataset'));
    }

    /**
     * Insert a tracked document.
     *
     * @param int $courseid Course id.
     * @param string $documentid RAGFlow document id.
     * @param int $age Age in seconds of its last change.
     */
    private function track(int $courseid, string $documentid, int $age = 7200): void {
        global $DB;
        $DB->insert_record('jumeau_doc', (object) [
            'courseid' => $courseid, 'itemkey' => 'k' . $documentid, 'filename' => "$documentid.pdf", 'contenthash' => 'h',
            'filesize' => 1, 'datasetid' => 'ds1', 'documentid' => $documentid, 'status' => 'ready', 'layout' => 'Plain Text',
            'chunks' => 2, 'attempts' => 0, 'timecreated' => time() - $age, 'timemodified' => time() - $age]);
    }

    /**
     * Documents deleted in RAGFlow are forgotten (so sent again); unknown ones are only counted; recent ones are spared.
     */
    public function test_reconcile_missing_and_orphans(): void {
        global $DB;
        $course = $this->setup_course([]);
        $DB->insert_record('jumeau_dataset', (object) [
            'courseid' => $course->id, 'datasetid' => 'ds1', 'timecreated' => time()]);
        $this->track($course->id, 'kept');
        $this->track($course->id, 'gone');
        $this->track($course->id, 'fresh', 10);
        $this->remote = [['id' => 'kept'], ['id' => 'stranger']];
        $report = rag\indexer::reconcile();
        $this->assertSame(1, $report['missing']);
        $this->assertSame(1, $report['orphans']);
        $this->assertSame(0, $report['lost_datasets']);
        $left = array_column($DB->get_records('jumeau_doc'), 'documentid');
        $this->assertEqualsCanonicalizing(['kept', 'fresh'], $left);
        $this->assertNotEmpty(get_config('mod_jumeau', 'lastreconcile'));
    }

    /**
     * A knowledge base deleted in RAGFlow is forgotten with its documents; the next pass recreates everything.
     */
    public function test_reconcile_lost_dataset_then_resync(): void {
        global $DB;
        $course = $this->setup_course(['a.pdf']);
        rag\indexer::sync_course($course->id, false);
        $this->assertSame(1, $DB->count_records('jumeau_doc'));
        $remote = [];
        $this->mock = (new http_mock())->on('GET', '~/api/v1/datasets\?~', http_mock::ok([]));
        $this->mock->healthy_ragflow($remote);
        $this->mock->install(false);
        $this->assertSame(1, rag\indexer::reconcile()['lost_datasets']);
        $this->assertSame(0, $DB->count_records('jumeau_doc'));
        $this->assertSame(0, $DB->count_records('jumeau_dataset'));
        $this->assertSame(1, count(rag\indexer::plan($course->id)['add']), 'everything is to be sent again');
    }

    /**
     * When RAGFlow cannot be queried nothing is forgotten.
     */
    public function test_reconcile_changes_nothing_when_ragflow_fails(): void {
        global $DB;
        $course = $this->setup_course([]);
        $DB->insert_record('jumeau_dataset', (object) [
            'courseid' => $course->id, 'datasetid' => 'ds1', 'timecreated' => time()]);
        $this->track($course->id, 'doc');
        $down = new http_mock();
        $down->on('GET', '~/api/v1/datasets\?~', http_mock::fail('Authentication error', 109));
        $down->install(false);
        try {
            rag\indexer::reconcile();
            $this->fail('error expected');
        } catch (ragflow_exception $e) {
            $this->assertSame(1, $DB->count_records('jumeau_doc'));
            $this->assertSame(1, $DB->count_records('jumeau_dataset'));
        }
    }

    /**
     * The front page and unknown courses are skipped, not failed.
     */
    public function test_invalid_courses_are_skipped(): void {
        $this->setup_course([]);
        $this->assertArrayHasKey('skipped', rag\indexer::sync_course(SITEID, false));
        $this->assertArrayHasKey('skipped', rag\indexer::sync_course(999999, false));
    }

    /**
     * A video goes to the platform first; its text then reaches RAGFlow under the video's name.
     */
    public function test_media_turned_into_text_then_indexed(): void {
        global $DB;
        $course = $this->setup_course(['notes.pdf', 'cours 3.mp4']);
        set_config('rawmedia', 0, 'mod_jumeau'); // Only the platform's text here (originals: multimodal_test).
        $state = 'running';
        $this->mock->on('POST', '~/api/v1/integration/media$~', [202, ['job_id' => 'm1', 'status' => 'queued',
            'kind' => 'video', 'progress' => 0, 'duration_s' => 0, 'text' => null, 'error' => null]]);
        $this->mock->on('GET', '~/api/v1/integration/media/m1$~', function () use (&$state) {
            return [200, ['job_id' => 'm1', 'status' => $state, 'kind' => 'video', 'progress' => 1, 'duration_s' => 70,
                'text' => $state === 'done' ? "Transcription de la video\n[00:00] Le DNS traduit un nom." : null,
                'error' => null]];
        });
        $this->mock->on('DELETE', '~/api/v1/integration/media/m1$~', [204, '']);

        $report = rag\indexer::sync_course($course->id, false);
        $this->assertSame(2, $report['sent']);
        // The PDF goes to RAGFlow, the video to the platform (multipart, with its name), not to RAGFlow.
        $this->assertCount(1, $this->mock->calls('POST', '~/api/v1/datasets/ds\d+/documents$~'));
        $media = $this->mock->calls('POST', '~/api/v1/integration/media$~');
        $this->assertCount(1, $media);
        $this->assertStringContainsString('cours 3.mp4', $media[0]['body']);
        $row = $DB->get_record('jumeau_doc', ['courseid' => $course->id, 'filename' => 'cours 3.mp4']);
        $this->assertSame('transcribing', $row->status);
        $this->assertSame('m1', $row->mediajob);
        $this->assertSame(2, \mod_jumeau\rag\sources::state((int) $course->id)['indexing']); // PDF + video.

        // Still being transcribed: nothing changes; sending the course again does not resend the video.
        $this->assertSame(1, rag\indexer::refresh_media()['waiting']);
        rag\indexer::sync_course($course->id, false);
        $this->assertCount(1, $this->mock->calls('POST', '~/api/v1/integration/media$~'));

        // Done: the text is indexed as "cours 3 (video).txt", the platform forgets the media.
        $state = 'done';
        $this->assertSame(1, rag\indexer::refresh_media()['transcribed']);
        $uploads = $this->mock->calls('POST', '~/api/v1/datasets/ds\d+/documents$~');
        $this->assertCount(2, $uploads);
        $this->assertStringContainsString('cours 3 (video).txt', end($uploads)['body']);
        $this->assertStringContainsString('Le DNS traduit un nom.', end($uploads)['body']);
        $row = $DB->get_record('jumeau_doc', ['id' => $row->id]);
        $this->assertSame('indexing', $row->status);
        $this->assertNull($row->mediajob);
        $this->assertNotSame('', $row->documentid);
        $this->assertCount(1, $this->mock->calls('DELETE', '~/api/v1/integration/media/m1$~'));
    }

    /**
     * A media the platform could not read is reported, then sent again by the next pass.
     */
    public function test_failed_media_is_reported_then_sent_again(): void {
        global $DB;
        $course = $this->setup_course(['entretien.mp3']);
        set_config('rawmedia', 0, 'mod_jumeau');
        $this->mock->on('POST', '~/api/v1/integration/media$~', [202, ['job_id' => 'm2', 'status' => 'queued',
            'kind' => 'audio', 'progress' => 0, 'duration_s' => 0, 'text' => null, 'error' => null]]);
        $this->mock->on('GET', '~/api/v1/integration/media/m2$~', [200, ['job_id' => 'm2', 'status' => 'failed',
            'kind' => 'audio', 'progress' => 0, 'duration_s' => 0, 'text' => null,
            'error' => 'aucune parole reconnue dans cet enregistrement']]);
        $this->mock->on('DELETE', '~/api/v1/integration/media/m2$~', [204, '']);
        rag\indexer::sync_course($course->id, false);
        $this->assertSame(1, rag\indexer::refresh_media()['failed']);
        $row = $DB->get_record('jumeau_doc', ['courseid' => $course->id]);
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('aucune parole reconnue', $row->error);
        $this->assertSame(0, rag\indexer::retry_failed()); // Nothing in RAGFlow to re-parse...
        rag\indexer::sync_course($course->id, false); // ...the file itself goes back to the platform.
        $this->assertCount(2, $this->mock->calls('POST', '~/api/v1/integration/media$~'));
        $this->assertSame('transcribing', $DB->get_field('jumeau_doc', 'status', ['id' => $row->id]));
    }

    /**
     * Media types and size limits come from the site settings.
     */
    public function test_media_settings(): void {
        $course = $this->setup_course(['schema.png', 'film.mkv']);
        set_config('mediaextensions', 'png', 'mod_jumeau');
        $scan = rag\course_materials::scan($course);
        $this->assertSame(['image'], array_values(array_map(fn($m) => $m['media'], $scan['eligible'])));
        $this->assertSame('film.mkv', $scan['skipped'][0]['filename']);
        set_config('maxmediamb', 0, 'mod_jumeau');
        $this->assertSame('size', rag\course_materials::scan($course)['skipped'][0]['reason']);
    }
}
