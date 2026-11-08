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

use core\http_client;
use GuzzleHttp\RequestOptions;

/**
 * Minimal client for the RAGFlow HTTP API (v0.2x): knowledge bases, documents, retrieval.
 *
 * RAGFlow answers HTTP 200 with a non-zero "code" for application errors, so every call checks the body.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ragflow_client {
    /** @var int Page size used when listing. */
    public const PAGE_SIZE = 100;
    /** @var int Default timeout in seconds. */
    private const TIMEOUT = 15;

    /** @var string Base address without /api/v1. */
    private string $baseurl;

    /** @var string API key. */
    private string $apikey;

    /** @var http_client|null HTTP client (injectable for tests). */
    private ?http_client $http;

    /**
     * Constructor.
     *
     * @param string $baseurl RAGFlow address, e.g. https://rag.example.org or http://127.0.0.1:9380.
     * @param string $apikey RAGFlow API key.
     * @param http_client|null $http HTTP client, null for the Moodle default (honours Moodle's HTTP security).
     */
    public function __construct(string $baseurl, string $apikey, ?http_client $http = null) {
        $this->baseurl = self::normalize_url($baseurl);
        $this->apikey = $apikey;
        $this->http = $http;
    }

    /**
     * Validate and normalise the engine address.
     *
     * @param string $url Address typed by the administrator.
     * @return string Address without trailing slash and without /api/v1.
     * @throws ragflow_exception When the address is not an http(s) URL.
     */
    public static function normalize_url(string $url): string {
        $url = rtrim(trim($url), '/');
        if (substr($url, -7) === '/api/v1') {
            $url = substr($url, 0, -7);
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            throw new ragflow_exception(get_string('error_badurl', 'mod_jumeau'));
        }
        return $url;
    }

    /**
     * Send a request and return status and decoded JSON.
     *
     * @param string $method HTTP method.
     * @param string $path Path below /api/v1.
     * @param array $options Guzzle options (query, json, multipart, timeout).
     * @param bool $auth Send the API key.
     * @return array [status, body]
     * @throws ragflow_exception
     */
    private function request(string $method, string $path, array $options = [], bool $auth = true): array {
        $url = $this->baseurl . '/api/v1' . $path;
        if ($this->http === null) {
            // Moodle's HTTP security (blocked hosts, allowed ports): say clearly what to change instead of "URL blocked".
            if ((new \core\files\curl_security_helper())->url_is_blocked($url)) {
                $parts = parse_url($this->baseurl);
                $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);
                throw new ragflow_exception(get_string('error_blocked', 'mod_jumeau', $parts['host'] . ':' . $port));
            }
        }
        $client = $this->http ?? \core\di::get(http_client::class);
        $options += [RequestOptions::TIMEOUT => self::TIMEOUT, RequestOptions::HTTP_ERRORS => false];
        if ($auth) {
            $options[RequestOptions::HEADERS]['Authorization'] = 'Bearer ' . $this->apikey;
        }
        try {
            $response = $client->request($method, $url, $options);
        } catch (\Throwable $e) {
            // Includes Moodle's HTTP security layer, which throws plain exceptions for blocked hosts or ports.
            throw new ragflow_exception(get_string(
                'error_unreachable',
                'mod_jumeau',
                \mod_jumeau\config::http_error_message($e, $url)
            ));
        }
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        if (!is_array($body)) {
            throw new ragflow_exception(get_string('error_notragflow', 'mod_jumeau', $status));
        }
        return [$status, $body];
    }

    /**
     * Call an endpoint and require RAGFlow's success code.
     *
     * @param string $method HTTP method.
     * @param string $path Path below /api/v1.
     * @param array $options Guzzle options.
     * @return array Decoded body.
     * @throws ragflow_exception
     */
    private function call(string $method, string $path, array $options = []): array {
        [$status, $body] = $this->request($method, $path, $options);
        if (($body['code'] ?? null) !== 0) {
            if (in_array($status, [401, 403], true) || in_array($body['code'] ?? null, [109, 401], true)) {
                throw new ragflow_exception(get_string('error_badkey', 'mod_jumeau'));
            }
            $message = $body['message'] ?? null;
            throw new ragflow_exception($message ?: get_string('error_engine', 'mod_jumeau', $status));
        }
        return $body;
    }

    /**
     * Component health (no API key needed).
     *
     * @return array
     */
    public function health(): array {
        [, $body] = $this->request('GET', '/system/healthz', [], false);
        return $body;
    }

    /**
     * All knowledge bases.
     *
     * @return array
     */
    public function datasets(): array {
        $all = [];
        for ($page = 1;; $page++) {
            $body = $this->call('GET', '/datasets', [RequestOptions::QUERY => ['page' => $page, 'page_size' => self::PAGE_SIZE]]);
            $batch = $body['data'] ?? [];
            $all = array_merge($all, $batch);
            if (count($batch) < self::PAGE_SIZE) {
                return $all;
            }
        }
    }

    /**
     * Models available in RAGFlow.
     *
     * @return array
     */
    public function models(): array {
        return $this->call('GET', '/models')['data'] ?? [];
    }

    /**
     * Default models (chat, embedding...).
     *
     * @return array
     */
    public function default_models(): array {
        return $this->call('GET', '/models/default')['data']['models'] ?? [];
    }

    /**
     * Documents of a knowledge base.
     *
     * @param string $datasetid Knowledge base id.
     * @param array|null $run Optional RAGFlow run states filter (FAIL, RUNNING...).
     * @return array
     */
    public function documents(string $datasetid, ?array $run = null): array {
        $all = [];
        for ($page = 1;; $page++) {
            $query = ['page' => $page, 'page_size' => self::PAGE_SIZE];
            if ($run) {
                $query['run'] = $run;
            }
            $body = $this->call('GET', "/datasets/$datasetid/documents", [RequestOptions::QUERY => $query]);
            $batch = $body['data']['docs'] ?? [];
            $all = array_merge($all, $batch);
            if (count($batch) < self::PAGE_SIZE) {
                return $all;
            }
        }
    }

    /**
     * Create a knowledge base for a course.
     *
     * @param string $name Unique name.
     * @param string $description Description.
     * @param string $layout Layout recognition ('Plain Text' fast, 'DeepDOC' with OCR).
     * @return string Knowledge base id.
     */
    public function create_dataset(string $name, string $description, string $layout = 'Plain Text'): string {
        $body = $this->call('POST', '/datasets', [RequestOptions::JSON => [
            'name' => $name,
            'description' => $description,
            'chunk_method' => 'naive',
            // No generated keywords or questions at indexing: each would call the chat model for every fragment.
            'parser_config' => ['chunk_token_num' => 512, 'layout_recognize' => $layout,
                'auto_keywords' => 0, 'auto_questions' => 0],
        ]]);
        return $body['data']['id'];
    }

    /**
     * Does this knowledge base still exist?
     *
     * @param string $datasetid Knowledge base id.
     * @return bool
     */
    public function dataset_exists(string $datasetid): bool {
        [, $body] = $this->request('GET', "/datasets/$datasetid");
        return ($body['code'] ?? null) === 0;
    }

    /**
     * Delete a knowledge base.
     *
     * @param string $datasetid Knowledge base id.
     */
    public function delete_dataset(string $datasetid): void {
        $this->call('DELETE', '/datasets', [RequestOptions::JSON => ['ids' => [$datasetid]]]);
    }

    /**
     * Upload a document.
     *
     * @param string $datasetid Knowledge base id.
     * @param string $filename Name shown in RAGFlow and in cited sources.
     * @param resource|string $content File handle or bytes.
     * @return string Document id.
     */
    public function upload(string $datasetid, string $filename, $content): string {
        $body = $this->call('POST', "/datasets/$datasetid/documents", [
            RequestOptions::TIMEOUT => 300,
            RequestOptions::MULTIPART => [['name' => 'file', 'contents' => $content, 'filename' => $filename]],
        ]);
        return $body['data'][0]['id'];
    }

    /**
     * Start (or restart) indexing.
     *
     * @param string $datasetid Knowledge base id.
     * @param array $documentids Document ids.
     */
    public function parse(string $datasetid, array $documentids): void {
        $this->call('POST', "/datasets/$datasetid/documents/parse", [
            RequestOptions::TIMEOUT => 60,
            RequestOptions::JSON => ['document_ids' => array_values($documentids)],
        ]);
    }

    /**
     * Delete documents.
     *
     * @param string $datasetid Knowledge base id.
     * @param array $documentids Document ids.
     */
    public function delete_documents(string $datasetid, array $documentids): void {
        $this->call('DELETE', "/datasets/$datasetid/documents", [
            RequestOptions::TIMEOUT => 60,
            RequestOptions::JSON => ['ids' => array_values($documentids)],
        ]);
    }

    /**
     * Change the layout recognition of one document (used to retry a scanned PDF with OCR).
     *
     * @param string $datasetid Knowledge base id.
     * @param string $documentid Document id.
     * @param string $layout Layout recognition.
     */
    public function set_layout(string $datasetid, string $documentid, string $layout): void {
        $this->call('PATCH', "/datasets/$datasetid/documents/$documentid", [RequestOptions::JSON => [
            'parser_config' => ['chunk_token_num' => 512, 'layout_recognize' => $layout,
                'auto_keywords' => 0, 'auto_questions' => 0],
        ]]);
    }

    /**
     * Most relevant fragments for a question.
     *
     * @param array $datasetids Knowledge base ids.
     * @param string $question Question or prompt.
     * @param int $topk Number of fragments returned.
     * @param float $threshold Minimum similarity (0 to 1).
     * @param array $documentids Optional restriction to some documents.
     * @return array Fragments (content, document_id, document_keyword, similarity...).
     */
    public function retrieve(
        array $datasetids,
        string $question,
        int $topk = 8,
        float $threshold = 0.2,
        array $documentids = []
    ): array {
        $payload = [
            'question' => $question,
            'dataset_ids' => array_values($datasetids),
            'page_size' => $topk,
            'top_k' => 256,
            'similarity_threshold' => $threshold,
            'vector_similarity_weight' => 0.5,
            'keyword' => false,
            'highlight' => false,
        ];
        if ($documentids) {
            $payload['document_ids'] = array_values($documentids);
        }
        $body = $this->call('POST', '/retrieval', [RequestOptions::TIMEOUT => 60, RequestOptions::JSON => $payload]);
        return $body['data']['chunks'] ?? [];
    }

    /**
     * Full check shown to the administrator: connection, key, components, embedding model.
     *
     * @return array ok (bool), problems (string[]), components, datasets, documents, chunks, models, defaults.
     * @throws ragflow_exception When the engine is unreachable or the key refused.
     */
    public function diagnose(): array {
        $health = $this->health();
        $datasets = $this->datasets(); // Validates the key.
        $models = $this->models();
        $defaults = $this->default_models();
        $components = array_diff_key($health, ['status' => 1]);
        $problems = [];
        foreach ($components as $name => $state) {
            if ($state !== 'ok') {
                $problems[] = get_string('diag_component', 'mod_jumeau', $name);
            }
        }
        $embeddings = array_filter($models, fn($m) => in_array('embedding', $m['model_type'] ?? [], true));
        $defaultembd = array_filter($defaults, fn($d) => ($d['model_type'] ?? '') === 'embedding');
        if (!$embeddings) {
            $problems[] = get_string('diag_noembedding', 'mod_jumeau');
        } else if (!$defaultembd) {
            $problems[] = get_string('diag_nodefaultembedding', 'mod_jumeau');
        }
        return [
            'ok' => !$problems,
            'problems' => $problems,
            'components' => $components,
            'datasets' => count($datasets),
            'documents' => array_sum(array_map(fn($d) => $d['document_count'] ?? 0, $datasets)),
            'chunks' => array_sum(array_map(fn($d) => $d['chunk_count'] ?? 0, $datasets)),
            'models' => array_map(fn($m) => ($m['name'] ?? '?') . ' [' . implode(',', $m['model_type'] ?? []) . ']', $models),
            'defaults' => array_map(fn($d) => ($d['model_type'] ?? '?') . ': ' . ($d['model_name'] ?? '?'), $defaults),
        ];
    }
}
