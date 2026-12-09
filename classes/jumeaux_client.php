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
 * Client of the Jumeaux platform's integration API (/api/v1/integration), called from the Moodle server with the
 * site's API key. The key never reaches a browser: the student only gets a one-time link to the conversation.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jumeaux_client {
    /** @var int Request timeout, seconds. */
    private const TIMEOUT = 20;

    /** @var string Base address without /api/v1. */
    private string $baseurl;

    /** @var string API key (jn_...). */
    private string $apikey;

    /** @var http_client|null HTTP client (injectable for tests). */
    private ?http_client $http;

    /**
     * Constructor.
     *
     * @param string $baseurl Platform address, e.g. https://twins.example.edu.
     * @param string $apikey API key created on the platform (Lab > API keys).
     * @param http_client|null $http HTTP client, null for the Moodle default (honours Moodle's HTTP security).
     */
    public function __construct(string $baseurl, string $apikey, ?http_client $http = null) {
        $this->baseurl = self::normalize_url($baseurl);
        $this->apikey = $apikey;
        $this->http = $http;
    }

    /**
     * Validate and normalise the platform address.
     *
     * @param string $url Address typed by the administrator.
     * @return string Address without trailing slash and without /api/v1.
     * @throws jumeaux_exception When the address is not an http(s) URL.
     */
    public static function normalize_url(string $url): string {
        $url = rtrim(trim($url), '/');
        if (substr($url, -7) === '/api/v1') {
            $url = substr($url, 0, -7);
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            throw new jumeaux_exception(get_string('error_badurl_platform', 'mod_jumeau'));
        }
        return $url;
    }

    /**
     * Platform address (for links shown to administrators).
     *
     * @return string
     */
    public function baseurl(): string {
        return $this->baseurl;
    }

    /**
     * Send a request.
     *
     * @param string $method HTTP method.
     * @param string $path Path below /api/v1.
     * @param array $options Guzzle options.
     * @param bool $json Decode the body as JSON.
     * @return mixed Decoded body, or the raw body when $json is false.
     * @throws jumeaux_exception
     */
    private function call(string $method, string $path, array $options = [], bool $json = true) {
        $url = $this->baseurl . '/api/v1' . $path;
        if ($this->http === null && (new \core\files\curl_security_helper())->url_is_blocked($url)) {
            $parts = parse_url($this->baseurl);
            $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);
            throw new jumeaux_exception(get_string('error_blocked', 'mod_jumeau', $parts['host'] . ':' . $port));
        }
        $client = $this->http ?? \core\di::get(http_client::class);
        $options += [RequestOptions::TIMEOUT => self::TIMEOUT, RequestOptions::HTTP_ERRORS => false];
        $options[RequestOptions::HEADERS]['X-API-Key'] = $this->apikey;
        try {
            $response = $client->request($method, $url, $options);
        } catch (\Throwable $e) {
            throw new jumeaux_exception(get_string(
                'error_platformunreachable',
                'mod_jumeau',
                config::http_error_message($e, $url)
            ));
        }
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        if ($status >= 400) {
            $detail = json_decode($raw, true)['detail'] ?? null;
            if ($status === 401) {
                throw new jumeaux_exception(get_string('error_platformkey', 'mod_jumeau'), $status);
            }
            throw new jumeaux_exception(is_string($detail) ? $detail
                : get_string('error_platform', 'mod_jumeau', $status), $status);
        }
        if (!$json) {
            return $raw;
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            throw new jumeaux_exception(get_string('error_notplatform', 'mod_jumeau', $status), $status);
        }
        return $body;
    }

    /**
     * Send a video, audio recording or image of a course: the platform turns it into text in the background.
     *
     * @param resource $handle Open file handle.
     * @param string $filename Name, with its extension.
     * @return array job_id, status, kind, progress, duration_s, text, error.
     */
    public function submit_media($handle, string $filename): array {
        return $this->call('POST', '/integration/media', [
            RequestOptions::MULTIPART => [
                ['name' => 'name', 'contents' => $filename],
                ['name' => 'file', 'contents' => $handle, 'filename' => $filename],
            ],
            RequestOptions::TIMEOUT => 900,
        ]);
    }

    /**
     * State of a media sent earlier, with its text once done.
     *
     * @param string $jobid Job id.
     * @return array job_id, status (queued, running, done, failed), kind, progress, duration_s, text, error.
     */
    public function media_job(string $jobid): array {
        return $this->call('GET', '/integration/media/' . rawurlencode($jobid));
    }

    /**
     * Forget a media on the platform once its text is in the course knowledge base.
     *
     * @param string $jobid Job id.
     */
    public function delete_media(string $jobid): void {
        $this->call('DELETE', '/integration/media/' . rawurlencode($jobid), [], false);
    }

    /**
     * Twins this site may offer. With an e-mail address: only that teacher's twins.
     *
     * @param string|null $owneremail Teacher's e-mail address.
     * @return array[] id, name, description, owner_name, owner_email, ready, greeting.
     */
    public function twins(?string $owneremail = null): array {
        $query = $owneremail ? [RequestOptions::QUERY => ['owner_email' => $owneremail]] : [];
        return $this->call('GET', '/integration/personas', $query);
    }

    /**
     * Photo of a twin (JPEG), or null when it has none.
     *
     * @param string $personaid Twin id.
     * @return string|null
     */
    public function portrait(string $personaid): ?string {
        try {
            return $this->call('GET', '/integration/personas/' . rawurlencode($personaid) . '/portrait', [], false);
        } catch (jumeaux_exception $e) {
            if ($e->status === 404) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * One-time sign-in link to the platform's Lab, to create or manage one's twin.
     *
     * @param string $email Teacher's e-mail address (the platform account).
     * @param string $name Teacher's full name.
     * @return string URL valid a few minutes.
     */
    public function login_link(string $email, string $name): string {
        return $this->call(
            'POST',
            '/integration/login-link',
            [RequestOptions::JSON => ['email' => $email, 'name' => $name]]
        )['url'];
    }

    /**
     * Open a conversation for a student. The course context stays on the platform; the student gets a
     * one-time link.
     *
     * @param array $session persona_id, platform, institution, course_ref, course_name, activity_ref,
     *     learner_ref, learner_name, transcript, rag (url, api_key, dataset_ids) or null.
     * @return array session_id, join_url, expires_at.
     */
    public function create_session(array $session): array {
        return $this->call('POST', '/integration/sessions', [RequestOptions::JSON => $session]);
    }

    /**
     * Conversations opened by this site for an activity.
     *
     * @param string $platform This site's address.
     * @param string $activityref Activity reference (course module id).
     * @param int|null $since Only those created since this time.
     * @return array[]
     */
    public function sessions(string $platform, string $activityref, ?int $since = null): array {
        $query = ['platform' => $platform, 'activity_ref' => $activityref, 'limit' => 1000];
        if ($since) {
            $query['since'] = gmdate('Y-m-d\TH:i:s\Z', $since);
        }
        return $this->call('GET', '/integration/sessions', [RequestOptions::QUERY => $query]);
    }

    /**
     * Answer a student's question from the report: the answer shows in that student's conversation.
     *
     * @param string $sessionid Conversation id on the platform.
     * @param int $index Rank of the question in the conversation.
     * @param string $text Teacher's answer.
     * @param string $teacher Teacher's name, shown to the student.
     * @return array The question with its answer.
     */
    public function reply(string $sessionid, int $index, string $text, string $teacher): array {
        return $this->call(
            'POST',
            '/integration/sessions/' . rawurlencode($sessionid) . '/exchanges/' . $index . '/reply',
            [RequestOptions::JSON => ['text' => $text, 'teacher' => $teacher]]
        );
    }

    /**
     * Delete conversations on the platform (privacy, deleted activity).
     *
     * @param string $platform This site's address.
     * @param array $filters learner_ref, course_ref and/or activity_ref (at least one).
     * @return int Number deleted.
     */
    public function delete_sessions(string $platform, array $filters): int {
        $query = ['platform' => $platform] + array_filter($filters, fn($v) => $v !== null && $v !== '');
        return (int) ($this->call('DELETE', '/integration/sessions', [RequestOptions::QUERY => $query])['deleted'] ?? 0);
    }
}
