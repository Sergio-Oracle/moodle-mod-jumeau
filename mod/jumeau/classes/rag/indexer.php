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

namespace mod_jumeau\rag;

/**
 * Sends the documents of Moodle courses to RAGFlow and follows their indexing (adapted from aiprovider_ragflow,
 * without depending on it: mod_jumeau works alone). Only courses with a teacher's twin activity are indexed.
 *
 * One RAGFlow knowledge base per course. A document is identified by a stable key (file path hash,
 * book chapter or page); a different content hash or size means the file was replaced and is re-sent
 * (the new version arrives before the old one is removed).
 *
 * Extraction starts with the fast "Plain Text" layout. A document that gives no fragment (scanned PDF)
 * is retried automatically with layout analysis and OCR (DeepDOC), which is slower.
 *
 * Videos, audio recordings, images and H5P activities are first sent to the Jumeaux platform, which turns them into
 * text (timestamped speech, slides and pictures described, texts and questions of the activity; status
 * "transcribing"); that text is then sent to RAGFlow like any document, under the media's name ("Lesson 3 (video)").
 * When RAGFlow can read the format, the original file is sent to it as well (setting "rawmedia"), so that its own
 * vision and speech-to-text models index it too; that copy is followed separately (rawdocid, rawstatus) and never
 * blocks the text made by the platform.
 *
 * Media linked from the course (URL activities, links and players in Pages and Books) are downloaded by Moodle,
 * which applies its own HTTP security rules, then treated the same way. A video page of a hosting site (YouTube,
 * Vimeo, Dailymotion) is indexed by its title, author and description (oEmbed), its content not being readable.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class indexer {
    /** @var string Fast extraction layout. */
    public const FAST_LAYOUT = 'Plain Text';
    /** @var string Layout with OCR. */
    public const OCR_LAYOUT = 'DeepDOC';
    /** @var int Automatic retries of a transient error. */
    public const MAX_AUTO_RETRIES = 3;
    /** @var string Transient engine errors (overloaded embedding, restart...) which are retried alone. */
    private const TRANSIENT = '~timed out|timeout|Connection|bind embedding|Max retries|503|502~i';

    /**
     * What an indexing would change for a course, without writing anything.
     *
     * @param int $courseid Course id.
     * @param bool $retryfailed Include failed documents to retry.
     * @return array
     */
    public static function plan(int $courseid, bool $retryfailed = true): array {
        global $DB;
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course || $courseid == SITEID) {
            return ['courseid' => $courseid, 'skipped' => get_string('report_nocourse', 'mod_jumeau')];
        }
        $scan = course_materials::scan($course);
        $materials = $scan['eligible'];
        $rows = $DB->get_records('jumeau_doc', ['courseid' => $courseid], '', '*');
        $bykey = [];
        foreach ($rows as $row) {
            $bykey[$row->itemkey] = $row;
        }
        $add = $update = $retry = $remove = [];
        foreach ($materials as $key => $m) {
            if (!isset($bykey[$key])) {
                $add[] = $m;
            } else if ($bykey[$key]->contenthash !== $m['contenthash'] || (int) $bykey[$key]->filesize !== $m['filesize']) {
                $update[] = $m;
            } else if ($retryfailed && $bykey[$key]->status === 'failed') {
                if (!empty($m['media']) || $bykey[$key]->documentid === '') {
                    $update[] = $m; // A media whose transcription failed is sent to the platform again.
                } else {
                    $retry[] = $bykey[$key];
                }
            }
        }
        foreach ($bykey as $key => $row) {
            if (!isset($materials[$key])) {
                $remove[] = $row;
            }
        }
        return [
            'courseid' => $courseid,
            'shortname' => $course->shortname,
            'course' => $course,
            'total' => count($materials),
            'add' => $add,
            'update' => $update,
            'retry' => $retry,
            'remove' => $remove,
            'skippedfiles' => $scan['skipped'],
            'unchanged' => count($materials) - count($add) - count($update) - count($retry),
            'indexing' => count(array_filter($bykey, fn($r) => isset($materials[$r->itemkey])
                && in_array($r->status, ['indexing', 'transcribing'], true))),
            'failed' => count(array_filter($bykey, fn($r) => isset($materials[$r->itemkey]) && $r->status === 'failed')),
        ];
    }

    /**
     * Readable report of a plan, optionally with what was done.
     *
     * @param array $plan Result of {@see self::plan()}.
     * @param array|null $done Counters of an actual run.
     * @return array
     */
    private static function report(array $plan, ?array $done = null): array {
        if (isset($plan['skipped'])) {
            return ['courseid' => $plan['courseid'], 'skipped' => $plan['skipped']];
        }
        $names = fn(array $items) => array_map(fn($m) => is_array($m) ? $m['filename'] : $m->filename, $items);
        $report = [
            'courseid' => $plan['courseid'],
            'shortname' => $plan['shortname'],
            'documents' => $plan['total'],
            'to_add' => $names($plan['add']),
            'to_update' => $names($plan['update']),
            'to_retry' => $names($plan['retry']),
            'to_remove' => $names($plan['remove']),
            'left_out' => $plan['skippedfiles'],
            'unchanged' => $plan['unchanged'],
            'indexing' => $plan['indexing'],
            'failed' => $plan['failed'],
            'bytes_to_send' => array_sum(array_map(fn($m) => $m['filesize'], array_merge($plan['add'], $plan['update']))),
        ];
        return $done ? $report + $done : $report;
    }

    /**
     * Knowledge base of a course, created on first use.
     *
     * @param \stdClass $course Course.
     * @param ragflow_client $client Client.
     * @return string Knowledge base id.
     */
    private static function ensure_dataset(\stdClass $course, ragflow_client $client): string {
        global $DB, $CFG;
        $row = $DB->get_record('jumeau_dataset', ['courseid' => $course->id]);
        if ($row && $client->dataset_exists($row->datasetid)) {
            return $row->datasetid;
        }
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST) ?: 'moodle';
        // Distinct from the knowledge bases of other plugins (aiprovider_ragflow) on the same engine.
        $name = \core_text::substr($host . ' | ' . $course->shortname . ' | jumeau | ' . $course->fullname, 0, 120);
        $description = get_string('dataset_description', 'mod_jumeau', $course->shortname);
        try {
            $datasetid = $client->create_dataset($name, $description);
        } catch (ragflow_exception $e) {
            // Name already taken (knowledge base created then lost on the Moodle side): make it unique.
            $datasetid = $client->create_dataset(\core_text::substr($name, 0, 100) . ' | ' . time(), $description);
        }
        if ($row) {
            $DB->set_field('jumeau_dataset', 'datasetid', $datasetid, ['id' => $row->id]);
        } else {
            $DB->insert_record('jumeau_dataset', (object) [
                'courseid' => $course->id, 'datasetid' => $datasetid, 'timecreated' => time()]);
        }
        return $datasetid;
    }

    /**
     * Simulation (dry run) or actual indexing of a course. A failing file does not stop the others.
     *
     * @param int $courseid Course id.
     * @param bool $dryrun Write nothing, only report.
     * @param int|null $maxuploads Upper bound of files sent in this call (the rest waits for the next call).
     * @param bool $retryfailed Retry failed documents.
     * @return array Report.
     */
    public static function sync_course(
        int $courseid,
        bool $dryrun = true,
        ?int $maxuploads = null,
        bool $retryfailed = true
    ): array {
        global $DB;
        $plan = self::plan($courseid, $retryfailed);
        if ($dryrun || isset($plan['skipped'])) {
            return self::report($plan);
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_jumeau')->get_lock('course' . $courseid, 5);
        if (!$lock) {
            return ['courseid' => $courseid, 'skipped' => get_string('report_locked', 'mod_jumeau')];
        }
        $errors = [];
        $sent = $retried = $removed = 0;
        try {
            $client = \mod_jumeau\config::client();
            $work = array_merge($plan['add'], $plan['update']);
            if ($maxuploads !== null) {
                $work = array_slice($work, 0, $maxuploads);
            }
            $datasetid = ($work || $plan['retry']) ? self::ensure_dataset($plan['course'], $client) : '';
            foreach ($work as $m) {
                if (!empty($m['media'])) {
                    if (self::send_media($courseid, $datasetid, $m, $errors)) {
                        $sent++;
                    }
                    continue;
                }
                try {
                    if (($m['link'] ?? null) === 'video') {
                        $m['html'] = self::link_text($m);
                    }
                    $handle = $m['file'] ? $m['file']->get_content_file_handle() : null;
                    try {
                        $documentid = $client->upload($datasetid, $m['filename'], $handle ?? $m['html']);
                    } finally {
                        if (is_resource($handle)) {
                            fclose($handle);
                        }
                    }
                    $client->parse($datasetid, [$documentid]);
                } catch (ragflow_exception $e) {
                    $errors[] = ['file' => $m['filename'], 'error' => \core_text::substr($e->getMessage(), 0, 300)];
                    continue;
                }
                $row = $DB->get_record('jumeau_doc', ['courseid' => $courseid, 'itemkey' => $m['itemkey']]);
                $record = (object) [
                    'courseid' => $courseid, 'itemkey' => $m['itemkey'], 'filename' => $m['filename'],
                    'title' => $m['title'], 'section' => $m['section'], 'module' => $m['module'],
                    'contenthash' => $m['contenthash'], 'filesize' => $m['filesize'],
                    'datasetid' => $datasetid, 'documentid' => $documentid, 'status' => 'indexing',
                    'layout' => self::FAST_LAYOUT, 'chunks' => 0, 'attempts' => 0, 'error' => null,
                    'timemodified' => time(),
                ];
                try {
                    if ($row) {
                        $record->id = $row->id;
                        $DB->update_record('jumeau_doc', $record);
                    } else {
                        $record->timecreated = time();
                        $DB->insert_record('jumeau_doc', $record);
                    }
                } catch (\Throwable $e) {
                    // Never leave an orphan in RAGFlow when the Moodle side could not record it.
                    try {
                        $client->delete_documents($datasetid, [$documentid]);
                    } catch (ragflow_exception $ignored) {
                        debugging('mod_jumeau: orphan not removed: ' . $ignored->getMessage(), DEBUG_DEVELOPER);
                    }
                    throw $e;
                }
                if ($row) {
                    // File replaced: the old version leaves AFTER the new one has arrived and been recorded.
                    try {
                        $client->delete_documents($row->datasetid, [$row->documentid]);
                    } catch (ragflow_exception $e) {
                        debugging('mod_jumeau: old document not removed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    }
                }
                $sent++;
            }
            foreach ($plan['retry'] as $row) {
                try {
                    $client->parse($row->datasetid, [$row->documentid]);
                    $DB->update_record('jumeau_doc', (object) [
                        'id' => $row->id, 'status' => 'indexing', 'error' => null, 'attempts' => 0, 'timemodified' => time()]);
                    $retried++;
                } catch (ragflow_exception $e) {
                    $errors[] = ['file' => $row->filename, 'error' => \core_text::substr($e->getMessage(), 0, 300)];
                }
            }
            foreach ($plan['remove'] as $row) {
                $ids = array_values(array_filter([$row->documentid, (string) ($row->rawdocid ?? '')], 'strlen'));
                if ($ids) {
                    try {
                        $client->delete_documents($row->datasetid, $ids);
                    } catch (ragflow_exception $e) {
                        debugging('mod_jumeau: document already absent: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    }
                }
                self::forget_media_job($row);
                $DB->delete_records('jumeau_doc', ['id' => $row->id]);
                $removed++;
            }
        } finally {
            $lock->release();
        }
        $remaining = max(0, count($plan['add']) + count($plan['update']) - $sent - count($errors));
        return self::report($plan, ['sent' => $sent, 'retried' => $retried, 'removed' => $removed,
            'errors' => $errors, 'remaining' => $remaining]);
    }

    /**
     * Send a video, audio recording or image to the platform, to be turned into text.
     *
     * The previous RAGFlow document of a replaced media stays until the new text has arrived (refresh_media()).
     *
     * @param int $courseid Course id.
     * @param string $datasetid Knowledge base of the course.
     * @param array $m Course material (see course_materials).
     * @param array $errors Errors of this run (appended).
     * @return bool Sent.
     */
    private static function send_media(int $courseid, string $datasetid, array $m, array &$errors): bool {
        global $DB;
        $path = null;
        try {
            if ($m['file']) {
                $open = fn() => $m['file']->get_content_file_handle();
            } else {
                // Media linked from the course: downloaded once, then given to the platform (and to RAGFlow).
                $path = self::download((string) $m['url'], (int) \mod_jumeau\config::get('maxmediamb', 500) * 1024 * 1024);
                $open = fn() => fopen($path, 'rb');
            }
            $handle = $open();
            try {
                $job = \mod_jumeau\config::platform()->submit_media($handle, $m['filename']);
            } finally {
                if (is_resource($handle)) {
                    fclose($handle);
                }
            }
            $row = $DB->get_record('jumeau_doc', ['courseid' => $courseid, 'itemkey' => $m['itemkey']]);
            if ($row) {
                self::forget_media_job($row); // An earlier transcription of a replaced file is no longer needed.
            }
            $record = (object) [
                'courseid' => $courseid, 'itemkey' => $m['itemkey'], 'filename' => $m['filename'],
                'title' => $m['title'], 'section' => $m['section'], 'module' => $m['module'],
                // A linked media has size 0: its address is its identity.
                'contenthash' => $m['contenthash'], 'filesize' => $m['filesize'],
                'datasetid' => $datasetid, 'documentid' => $row ? $row->documentid : '', 'mediajob' => (string) $job['job_id'],
                'status' => 'transcribing', 'layout' => self::FAST_LAYOUT, 'chunks' => 0, 'attempts' => 0, 'error' => null,
                'rawdocid' => null, 'rawstatus' => null, 'rawerror' => null, 'timemodified' => time(),
            ];
            // The original file goes to RAGFlow as well, for its own vision and speech-to-text models.
            if (\mod_jumeau\config::send_raw_media($m['extension'])) {
                foreach (self::send_raw($datasetid, $m['filename'], $open) as $field => $value) {
                    $record->$field = $value;
                }
            }
            if ($row) {
                $record->id = $row->id;
                $DB->update_record('jumeau_doc', $record);
                if (!empty($row->rawdocid) && $row->rawdocid !== $record->rawdocid) {
                    try {
                        \mod_jumeau\config::client()->delete_documents($row->datasetid, [$row->rawdocid]); // Replaced file.
                    } catch (ragflow_exception $e) {
                        debugging('mod_jumeau: old media not removed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    }
                }
            } else {
                $record->timecreated = time();
                $DB->insert_record('jumeau_doc', $record);
            }
            return true;
        } catch (\mod_jumeau\jumeaux_exception | \moodle_exception $e) {
            $errors[] = ['file' => $m['filename'], 'error' => \core_text::substr($e->getMessage(), 0, 300)];
            return false;
        } finally {
            if ($path && file_exists($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Send the original media file to RAGFlow (picture or audio parser, chosen by RAGFlow from the extension).
     *
     * @param string $datasetid Knowledge base of the course.
     * @param string $filename File name, with its extension.
     * @param callable $open Returns an open handle on the content.
     * @return array rawdocid, rawstatus (indexing or failed) and rawerror.
     */
    private static function send_raw(string $datasetid, string $filename, callable $open): array {
        $client = \mod_jumeau\config::client();
        $handle = $open();
        try {
            $id = $client->upload($datasetid, $filename, $handle);
        } catch (ragflow_exception $e) {
            return ['rawdocid' => null, 'rawstatus' => 'failed', 'rawerror' => \core_text::substr($e->getMessage(), 0, 300)];
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
        try {
            $client->parse($datasetid, [$id]);
        } catch (ragflow_exception $e) {
            return ['rawdocid' => $id, 'rawstatus' => 'failed', 'rawerror' => \core_text::substr($e->getMessage(), 0, 300)];
        }
        return ['rawdocid' => $id, 'rawstatus' => 'indexing', 'rawerror' => null];
    }

    /**
     * Download a media linked from a course, with Moodle's HTTP security rules (blocked hosts and ports).
     *
     * @param string $url Address.
     * @param int $maxbytes Largest size accepted.
     * @return string Path of the downloaded file (request directory, removed at the end of the request).
     * @throws \moodle_exception When the download fails or the file is too large.
     */
    private static function download(string $url, int $maxbytes): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $path = make_request_directory() . '/media';
        $curl = new \curl();
        $result = $curl->download_one($url, null, ['filepath' => $path, 'timeout' => 900, 'connecttimeout' => 20,
            'CURLOPT_MAXFILESIZE' => $maxbytes]);
        $code = (int) ($curl->get_info()['http_code'] ?? 0);
        $size = file_exists($path) ? (int) filesize($path) : 0;
        if ($result !== true || $code >= 400 || $size === 0 || $size > $maxbytes) {
            if (file_exists($path)) {
                unlink($path);
            }
            $detail = $size > $maxbytes ? get_string('error_toolarge', 'mod_jumeau')
                : (is_string($result) && $result !== '' ? $result : 'HTTP ' . $code);
            throw new \moodle_exception('error_download', 'mod_jumeau', '', ['url' => $url, 'detail' => $detail]);
        }
        return $path;
    }

    /**
     * Text indexed for a video page of a hosting site: title, author and description given by the site (oEmbed).
     *
     * @param array $m Course material (link = video).
     * @return string
     */
    public static function link_text(array $m): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $url = (string) $m['url'];
        $host = course_materials::video_host($url);
        $endpoints = [
            'youtube' => 'https://www.youtube.com/oembed?format=json&url=',
            'vimeo' => 'https://vimeo.com/api/oembed.json?url=',
            'dailymotion' => 'https://www.dailymotion.com/services/oembed?format=json&url=',
        ];
        $info = [];
        if ($host && isset($endpoints[$host])) {
            $curl = new \curl();
            $body = $curl->get($endpoints[$host] . rawurlencode($url), null, ['timeout' => 20, 'connecttimeout' => 10]);
            if (!$curl->get_errno() && (int) ($curl->get_info()['http_code'] ?? 0) === 200) {
                $info = json_decode((string) $body, true) ?: [];
            }
        }
        $clean = fn($v) => trim(preg_replace('~\\s+~', ' ', html_entity_decode(strip_tags((string) $v), ENT_QUOTES, 'UTF-8')));
        $a = [
            'title' => $clean($info['title'] ?? '') ?: $m['title'],
            'author' => $clean($info['author_name'] ?? ''),
            'site' => $clean($info['provider_name'] ?? '') ?: ucfirst((string) $host),
            'url' => $url,
            'activity' => $m['title'],
            'section' => $m['section'],
        ];
        $lines = [get_string('linktext_title', 'mod_jumeau', $a)];
        if ($a['author'] !== '') {
            $lines[] = get_string('linktext_author', 'mod_jumeau', $a);
        }
        $lines[] = get_string('linktext_where', 'mod_jumeau', $a);
        $description = $clean($info['description'] ?? '');
        if ($description !== '') {
            $lines[] = get_string('linktext_description', 'mod_jumeau', \core_text::substr($description, 0, 2000));
        }
        $lines[] = get_string('linktext_note', 'mod_jumeau');
        return implode("\n", $lines) . "\n";
    }

    /**
     * Forget the platform job of a media (best effort: the platform also clears old jobs itself).
     *
     * @param \stdClass $row jumeau_doc record.
     */
    private static function forget_media_job(\stdClass $row): void {
        if (empty($row->mediajob)) {
            return;
        }
        try {
            \mod_jumeau\config::platform()->delete_media($row->mediajob);
        } catch (\mod_jumeau\jumeaux_exception $e) {
            debugging('mod_jumeau: media job not deleted: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Name of the text made from a media, as cited in the twin's sources: "Lesson 3 (video).txt".
     *
     * @param string $filename Media file name.
     * @param string $kind video, audio or image.
     * @return string
     */
    public static function media_text_name(string $filename, string $kind): string {
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $label = in_array($kind, ['video', 'audio', 'image', 'h5p'], true) ? get_string('mediakind_' . $kind, 'mod_jumeau') : $kind;
        return course_materials::clean_name($stem . ' (' . $label . ').txt');
    }

    /**
     * Follow the media being turned into text by the platform; send each finished text to RAGFlow.
     *
     * @param int|null $courseid Restrict to one course.
     * @return array Counters.
     */
    public static function refresh_media(?int $courseid = null): array {
        global $DB;
        $conditions = ['status' => 'transcribing'];
        if ($courseid) {
            $conditions['courseid'] = $courseid;
        }
        $rows = $DB->get_records('jumeau_doc', $conditions);
        if (!$rows) {
            return ['media' => 0];
        }
        $platform = \mod_jumeau\config::platform();
        $client = \mod_jumeau\config::client();
        $counts = ['media' => count($rows), 'transcribed' => 0, 'failed' => 0, 'waiting' => 0];
        foreach ($rows as $row) {
            $update = (object) ['id' => $row->id, 'timemodified' => time()];
            try {
                $job = $platform->media_job((string) $row->mediajob);
            } catch (\mod_jumeau\jumeaux_exception $e) {
                if ($e->getCode() === 404) { // Job lost on the platform: the next pass sends the file again.
                    $update->status = 'failed';
                    $update->mediajob = null;
                    $update->error = get_string('error_media', 'mod_jumeau', $e->getMessage());
                    $DB->update_record('jumeau_doc', $update);
                    $counts['failed']++;
                }
                continue;
            }
            if (($job['status'] ?? '') === 'done') {
                $name = self::media_text_name($row->filename, (string) ($job['kind'] ?? ''));
                try {
                    $documentid = $client->upload($row->datasetid, $name, (string) ($job['text'] ?? ''));
                    $client->parse($row->datasetid, [$documentid]);
                } catch (ragflow_exception $e) {
                    $update->error = \core_text::substr($e->getMessage(), 0, 300);
                    $DB->update_record('jumeau_doc', $update); // Text kept on the platform: tried again next pass.
                    continue;
                }
                if ($row->documentid !== '') {
                    try {
                        $client->delete_documents($row->datasetid, [$row->documentid]); // Replaced media: old text goes.
                    } catch (ragflow_exception $e) {
                        debugging('mod_jumeau: old document not removed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    }
                }
                self::forget_media_job($row);
                $update->documentid = $documentid;
                $update->mediajob = null;
                $update->status = 'indexing';
                $update->error = null;
                $update->attempts = 0;
                $counts['transcribed']++;
            } else if (($job['status'] ?? '') === 'failed') {
                self::forget_media_job($row);
                $update->status = 'failed';
                $update->mediajob = null;
                $update->error = get_string('error_media', 'mod_jumeau', (string) ($job['error'] ?? ''));
                $counts['failed']++;
            } else {
                $counts['waiting']++;
            }
            $DB->update_record('jumeau_doc', $update);
        }
        return $counts;
    }

    /**
     * Readable cause at the head of RAGFlow's technical log.
     *
     * @param string $message Log message.
     * @return string
     */
    private static function explain(string $message): string {
        if (preg_match(self::TRANSIENT, $message)) {
            return get_string('error_transient', 'mod_jumeau', ['n' => self::MAX_AUTO_RETRIES,
                'detail' => \core_text::substr($message, -300)]);
        }
        if (preg_match('~password|encrypt~i', $message)) {
            return get_string('error_password', 'mod_jumeau', \core_text::substr($message, -300));
        }
        return $message;
    }

    /**
     * Update documents being indexed from RAGFlow. A document with no fragment in Plain Text mode (scanned PDF)
     * is retried with DeepDOC (OCR).
     *
     * @param int|null $courseid Restrict to one course.
     * @return array Counters.
     */
    public static function refresh_status(?int $courseid = null): array {
        global $DB;
        $conditions = ['status' => 'indexing'];
        if ($courseid) {
            $conditions['courseid'] = $courseid;
        }
        $pending = $DB->get_records('jumeau_doc', $conditions);
        if (!$pending) {
            return ['checked' => 0];
        }
        $client = \mod_jumeau\config::client();
        $bydataset = [];
        foreach ($pending as $row) {
            $bydataset[$row->datasetid][] = $row;
        }
        $counts = ['checked' => count($pending), 'ready' => 0, 'failed' => 0, 'ocr' => 0, 'retried' => 0];
        foreach ($bydataset as $datasetid => $rows) {
            try {
                $remote = [];
                foreach ($client->documents($datasetid) as $d) {
                    $remote[$d['id']] = $d;
                }
            } catch (ragflow_exception $e) {
                continue;
            }
            foreach ($rows as $row) {
                $d = $remote[$row->documentid] ?? null;
                if (!$d) {
                    // Deleted in RAGFlow: the trace goes, the next pass sends it again.
                    $DB->delete_records('jumeau_doc', ['id' => $row->id]);
                    continue;
                }
                $update = (object) ['id' => $row->id, 'timemodified' => time()];
                $run = $d['run'] ?? '';
                $chunks = (int) ($d['chunk_count'] ?? 0);
                if ($run === 'DONE') {
                    if ($chunks) {
                        $update->status = 'ready';
                        $update->chunks = $chunks;
                        $update->error = null;
                        $counts['ready']++;
                    } else if ($row->layout === self::FAST_LAYOUT) {
                        try {
                            $client->set_layout($datasetid, $row->documentid, self::OCR_LAYOUT);
                            $client->parse($datasetid, [$row->documentid]);
                            $update->layout = self::OCR_LAYOUT;
                            $counts['ocr']++;
                        } catch (ragflow_exception $e) {
                            $update->status = 'failed';
                            $update->error = \core_text::substr($e->getMessage(), 0, 300);
                        }
                    } else {
                        $update->status = 'failed';
                        $update->error = get_string('error_notext', 'mod_jumeau');
                        $counts['failed']++;
                    }
                } else if ($run === 'FAIL' || $run === 'CANCEL') {
                    $message = trim($d['progress_msg'] ?? '') ?: get_string('error_indexfailed', 'mod_jumeau');
                    if (preg_match(self::TRANSIENT, $message) && $row->attempts < self::MAX_AUTO_RETRIES) {
                        try {
                            $client->parse($datasetid, [$row->documentid]);
                            $update->attempts = $row->attempts + 1;
                            $counts['retried']++;
                            $DB->update_record('jumeau_doc', $update);
                            continue;
                        } catch (ragflow_exception $e) {
                            debugging('mod_jumeau: retry impossible: ' . $e->getMessage(), DEBUG_DEVELOPER);
                        }
                    }
                    $update->status = 'failed';
                    $update->error = \core_text::substr(self::explain($message), -500);
                    $counts['failed']++;
                }
                $DB->update_record('jumeau_doc', $update);
            }
        }
        return $counts;
    }

    /**
     * Follow the original media files given to RAGFlow (indexed by its own vision and speech-to-text models).
     *
     * A failure (usually no default vision or speech-to-text model in RAGFlow) is kept with RAGFlow's message and
     * relaunched by {@see self::retry_failed()} once the model is configured.
     *
     * @param int|null $courseid Restrict to one course.
     * @return array Counters.
     */
    public static function refresh_raw(?int $courseid = null): array {
        global $DB;
        $conditions = ['rawstatus' => 'indexing'];
        if ($courseid) {
            $conditions['courseid'] = $courseid;
        }
        $pending = $DB->get_records('jumeau_doc', $conditions);
        if (!$pending) {
            return ['raw' => 0];
        }
        $client = \mod_jumeau\config::client();
        $bydataset = [];
        foreach ($pending as $row) {
            $bydataset[$row->datasetid][] = $row;
        }
        $counts = ['raw' => count($pending), 'raw_ready' => 0, 'raw_failed' => 0];
        foreach ($bydataset as $datasetid => $rows) {
            try {
                $remote = [];
                foreach ($client->documents($datasetid) as $d) {
                    $remote[$d['id']] = $d;
                }
            } catch (ragflow_exception $e) {
                continue;
            }
            foreach ($rows as $row) {
                $d = $remote[$row->rawdocid] ?? null;
                $update = (object) ['id' => $row->id];
                if (!$d) {
                    $update->rawdocid = null;
                    $update->rawstatus = null; // Deleted in RAGFlow by hand.
                } else if (($d['run'] ?? '') === 'DONE') {
                    $chunks = (int) ($d['chunk_count'] ?? 0);
                    $update->rawstatus = $chunks ? 'ready' : 'failed';
                    $update->rawerror = $chunks ? null : get_string('error_notext', 'mod_jumeau');
                    $counts[$chunks ? 'raw_ready' : 'raw_failed']++;
                } else if (in_array($d['run'] ?? '', ['FAIL', 'CANCEL'], true)) {
                    $update->rawstatus = 'failed';
                    $message = trim($d['progress_msg'] ?? '') ?: get_string('error_indexfailed', 'mod_jumeau');
                    $update->rawerror = \core_text::substr(get_string('error_rawmedia', 'mod_jumeau', $message), -500);
                    $counts['raw_failed']++;
                } else {
                    continue;
                }
                $DB->update_record('jumeau_doc', $update);
            }
        }
        return $counts;
    }

    /**
     * Relaunch failed, cancelled and never indexed documents of every course.
     *
     * @return int Number of documents relaunched.
     */
    public static function retry_failed(): int {
        global $DB;
        $rows = $DB->get_records('jumeau_doc', ['status' => 'failed']);
        $client = \mod_jumeau\config::client();
        $n = 0;
        foreach ($rows as $row) {
            if ($row->documentid === '') {
                continue; // A media never transcribed: the next indexing pass sends the file again.
            }
            try {
                $client->parse($row->datasetid, [$row->documentid]);
                $DB->update_record('jumeau_doc', (object) [
                    'id' => $row->id, 'status' => 'indexing', 'error' => null, 'attempts' => 0, 'timemodified' => time()]);
                $n++;
            } catch (ragflow_exception $e) {
                debugging('mod_jumeau: relaunch impossible: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        // Original media files RAGFlow could not index (model configured since).
        foreach ($DB->get_records('jumeau_doc', ['rawstatus' => 'failed']) as $row) {
            if (empty($row->rawdocid)) {
                continue;
            }
            try {
                $client->parse($row->datasetid, [$row->rawdocid]);
                $DB->update_record('jumeau_doc', (object) ['id' => $row->id, 'rawstatus' => 'indexing', 'rawerror' => null]);
                $n++;
            } catch (ragflow_exception $e) {
                debugging('mod_jumeau: relaunch impossible: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return $n;
    }

    /**
     * Consistency check with RAGFlow: what was deleted over there is sent again, what is unknown here is counted.
     *
     * A knowledge base that no longer exists, or a document that RAGFlow no longer lists, makes Moodle forget its trace
     * so that the next pass sends it again. Documents RAGFlow holds that Moodle never sent are only counted (the
     * knowledge base may also be used by hand) and shown on the status page.
     *
     * @return array Counters: datasets, lost_datasets, missing, orphans, at.
     * @throws ragflow_exception When RAGFlow cannot be queried (nothing is changed then).
     */
    public static function reconcile(): array {
        global $DB;
        $client = \mod_jumeau\config::client();
        // Listing first: a refused key or a down server raises here, before anything is touched.
        $existing = array_column($client->datasets(), 'id');
        $report = ['at' => time(), 'datasets' => 0, 'lost_datasets' => 0, 'missing' => 0, 'orphans' => 0];
        foreach ($DB->get_records('jumeau_dataset') as $dataset) {
            $report['datasets']++;
            if (!in_array($dataset->datasetid, $existing, true)) {
                $DB->delete_records('jumeau_doc', ['courseid' => $dataset->courseid]);
                $DB->delete_records('jumeau_dataset', ['id' => $dataset->id]);
                $report['lost_datasets']++;
                continue;
            }
            $remote = array_flip(array_column($client->documents($dataset->datasetid), 'id'));
            $known = [];
            foreach ($DB->get_records('jumeau_doc', ['courseid' => $dataset->courseid]) as $row) {
                if (!empty($row->rawdocid)) {
                    $known[$row->rawdocid] = true; // Original media file given to RAGFlow.
                }
                if ($row->status === 'transcribing' || $row->documentid === '') {
                    continue; // Media still being turned into text: nothing in RAGFlow yet.
                }
                $known[$row->documentid] = true;
                if (!isset($remote[$row->documentid]) && $row->timemodified < time() - 600) {
                    $DB->delete_records('jumeau_doc', ['id' => $row->id]);
                    $report['missing']++;
                }
            }
            $report['orphans'] += count(array_diff_key($remote, $known));
        }
        set_config('lastreconcile', json_encode($report), 'mod_jumeau');
        return $report;
    }

    /**
     * Forget a course and delete its knowledge base in RAGFlow (course deleted in Moodle).
     *
     * @param int $courseid Course id.
     */
    public static function remove_course(int $courseid): void {
        global $DB;
        $row = $DB->get_record('jumeau_dataset', ['courseid' => $courseid]);
        if ($row && \mod_jumeau\config::is_configured()) {
            try {
                \mod_jumeau\config::client()->delete_dataset($row->datasetid);
            } catch (ragflow_exception $e) {
                debugging('mod_jumeau: knowledge base not deleted: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $DB->delete_records('jumeau_doc', ['courseid' => $courseid]);
        $DB->delete_records('jumeau_dataset', ['courseid' => $courseid]);
    }
}
