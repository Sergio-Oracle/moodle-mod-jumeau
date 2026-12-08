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

use mod_jumeau\tests\http_mock;

/**
 * Multimodal course content: files inserted in Pages and Books, H5P activities, subtitles, links to media and
 * videos, and original media files also given to RAGFlow.
 *
 * @package    mod_jumeau
 * @category   test
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_jumeau\rag\course_materials
 * @covers     \mod_jumeau\rag\indexer
 */
final class multimodal_test extends \advanced_testcase {
    /** @var http_mock HTTP double. */
    private http_mock $mock;
    /** @var array Documents RAGFlow reports when a knowledge base is listed. */
    private array $remote = [];

    /**
     * Empty course and a configured fake RAGFlow and platform.
     *
     * @return \stdClass Course.
     */
    private function course(): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->mock = (new http_mock())->healthy_ragflow($this->remote);
        $this->mock->on('POST', '~/api/v1/integration/media$~', [202, ['job_id' => 'j1', 'status' => 'queued',
            'kind' => 'image', 'progress' => 0, 'duration_s' => 0, 'text' => null, 'error' => null]]);
        $this->mock->install();
        return $course;
    }

    /**
     * Store a file in an activity area.
     *
     * @param int $cmid Course module id.
     * @param string $component Component.
     * @param string $area File area.
     * @param int $itemid Item id.
     * @param string $filename File name.
     * @param string $content Content.
     */
    private function store(int $cmid, string $component, string $area, int $itemid, string $filename, string $content): void {
        get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($cmid)->id,
            'component' => $component, 'filearea' => $area, 'itemid' => $itemid, 'filepath' => '/',
            'filename' => $filename], $content);
    }

    /**
     * Files inserted in a Page and in a visible Book chapter are found; small images (icons) are left out.
     */
    public function test_files_inserted_in_pages_and_books(): void {
        $course = $this->course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Cours 1',
            'content' => '<p>Le DNS</p><img src="@@PLUGINFILE@@/schema.png">']);
        $this->store($page->cmid, 'mod_page', 'content', 0, 'schema.png', str_repeat('x', 30 * 1024));
        $this->store($page->cmid, 'mod_page', 'content', 0, 'puce.png', 'tiny');
        $book = $this->getDataGenerator()->create_module('book', ['course' => $course->id, 'name' => 'Manuel']);
        $chapter = $this->getDataGenerator()->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id,
            'title' => 'Chapitre 1', 'content' => '<video src="@@PLUGINFILE@@/demo.mp4"></video>']);
        $this->store($book->cmid, 'mod_book', 'chapter', (int) $chapter->id, 'demo.mp4', 'video');
        $hidden = $this->getDataGenerator()->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id,
            'title' => 'Brouillon', 'content' => 'x', 'hidden' => 1]);
        $this->store($book->cmid, 'mod_book', 'chapter', (int) $hidden->id, 'brouillon.mp4', 'video');

        $scan = rag\course_materials::scan($course);
        $media = [];
        foreach ($scan['eligible'] as $m) {
            if ($m['media']) {
                $media[$m['filename']] = $m['media'];
            }
        }
        $this->assertSame(['schema.png' => 'image', 'demo.mp4' => 'video'], $media);
        $this->assertContains(['filename' => 'puce.png', 'reason' => 'small'], $scan['skipped']);
    }

    /**
     * An H5P activity is sent to the platform as a package; subtitles are indexed as timestamped text.
     */
    public function test_h5p_activity_and_subtitles(): void {
        global $DB;
        $course = $this->course();
        $this->getDataGenerator()->create_module('h5pactivity', ['course' => $course->id, 'name' => 'Quiz DNS']);
        $cm = $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'name' => 'Sous-titres']);
        $context = \context_module::instance($cm->cmid);
        get_file_storage()->delete_area_files($context->id, 'mod_resource', 'content', 0);
        $this->store(
            $cm->cmid,
            'mod_resource',
            'content',
            0,
            'cours3.vtt',
            "WEBVTT\n\n00:00:01.000 --> 00:00:04.000\nLe DNS traduit un nom.\n\n00:01:05.500 --> 00:01:08.000\n<b>Port 53</b>\n"
        );

        $eligible = array_values(rag\course_materials::scan($course)['eligible']);
        $byname = array_column($eligible, null, 'filename');
        $this->assertSame('h5p', $byname['Quiz DNS.h5p']['media']);
        $subtitles = $byname['cours3 (subtitles).txt'];
        $this->assertNull($subtitles['media']);
        $this->assertSame("[00:01] Le DNS traduit un nom.\n[01:05] Port 53\n", $subtitles['html']);

        rag\indexer::sync_course($course->id, false);
        $media = $this->mock->calls('POST', '~/api/v1/integration/media$~');
        $this->assertCount(1, $media);
        $this->assertStringContainsString('Quiz DNS.h5p', $media[0]['body']);
        // The package is not a format RAGFlow reads: only the platform's text will reach it.
        $this->assertNull($DB->get_field('jumeau_doc', 'rawdocid', ['courseid' => $course->id, 'filename' => 'Quiz DNS.h5p']));
    }

    /**
     * Links: URL activities and links in a Page; a media file link is kept as media, a hosted video as a page.
     */
    public function test_links_found_and_classified(): void {
        $course = $this->course();
        $this->getDataGenerator()->create_module('url', ['course' => $course->id, 'name' => 'Conférence',
            'externalurl' => 'https://www.youtube.com/watch?v=abc123']);
        $this->getDataGenerator()->create_module('url', ['course' => $course->id, 'name' => 'Site',
            'externalurl' => 'https://example.org/article']);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Ressources',
            'content' => '<iframe src="https://player.vimeo.com/video/42"></iframe>'
                . '<a href="https://media.example.org/cours/entretien.mp3">Écouter</a>'
                . '<a href="https://www.youtube.com/watch?v=abc123">même vidéo</a>'
                . '<a href="https://example.org/support.pdf">PDF</a>']);

        $eligible = array_values(rag\course_materials::scan($course)['eligible']);
        $links = array_values(array_filter($eligible, fn($m) => $m['url']));
        $this->assertSame([
            ['Conférence (online video).txt', 'video', null],
            ['Ressources - vimeo ' . substr(sha1('https://player.vimeo.com/video/42'), 0, 6) . ' (online video).txt',
                'video', null],
            ['entretien.mp3', 'media', 'audio'],
        ], array_map(fn($m) => [$m['filename'], $m['link'], $m['media']], $links));

        set_config('indexlinks', 0, 'mod_jumeau');
        $this->assertSame([], array_values(array_filter(rag\course_materials::scan($course)['eligible'], fn($m) => $m['url'])));
    }

    /**
     * A hosted video is indexed by its title and author; the text says its content was not transcribed.
     */
    public function test_hosted_video_text(): void {
        $this->course();
        \curl::mock_response(json_encode(['title' => 'Le protocole DNS', 'author_name' => 'Pr Diallo',
            'provider_name' => 'YouTube']));
        $text = rag\indexer::link_text(['url' => 'https://youtu.be/abc123', 'title' => 'Conférence', 'section' => 'Semaine 2']);
        $this->assertStringContainsString('"Le protocole DNS"', $text);
        $this->assertStringContainsString('Pr Diallo (YouTube)', $text);
        $this->assertStringContainsString('https://youtu.be/abc123', $text);
        $this->assertStringContainsString('was not transcribed', $text);
    }

    /**
     * The original image goes to RAGFlow as well; its failure (no vision model) is kept apart, then relaunched.
     */
    public function test_original_media_given_to_ragflow(): void {
        global $DB;
        $course = $this->course();
        $cm = $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'name' => 'Schéma']);
        $context = \context_module::instance($cm->cmid);
        get_file_storage()->delete_area_files($context->id, 'mod_resource', 'content', 0);
        $this->store($cm->cmid, 'mod_resource', 'content', 0, 'schema.png', 'png');

        rag\indexer::sync_course($course->id, false);
        $uploads = $this->mock->calls('POST', '~/api/v1/datasets/ds\d+/documents$~');
        $this->assertCount(1, $uploads);
        $this->assertStringContainsString('schema.png', $uploads[0]['body']);
        $row = $DB->get_record('jumeau_doc', ['courseid' => $course->id]);
        $this->assertSame('transcribing', $row->status); // The platform's text is still coming.
        $this->assertSame('indexing', $row->rawstatus);

        // RAGFlow fails on the original (no vision model): kept apart, the text is not affected.
        $this->remote[] = ['id' => $row->rawdocid, 'run' => 'FAIL', 'chunk_count' => 0,
            'progress_msg' => 'No default IMAGE2TEXT model is set.'];
        $this->assertSame(1, rag\indexer::refresh_raw()['raw_failed']);
        $row = $DB->get_record('jumeau_doc', ['id' => $row->id]);
        $this->assertSame('failed', $row->rawstatus);
        $this->assertStringContainsString('IMAGE2TEXT', $row->rawerror);
        $this->assertSame('transcribing', $row->status);

        // Model configured since: the relaunch re-parses the original.
        $this->assertSame(1, rag\indexer::retry_failed());
        $this->assertSame('indexing', $DB->get_field('jumeau_doc', 'rawstatus', ['id' => $row->id]));

        // Setting off: only the text.
        set_config('rawmedia', 0, 'mod_jumeau');
        $this->assertFalse(config::send_raw_media('png'));
        set_config('rawmedia', 1, 'mod_jumeau');
        $this->assertFalse(config::send_raw_media('webm')); // Not read by RAGFlow.
        $this->assertTrue(config::send_raw_media('mp4'));
    }
}
