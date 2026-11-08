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

namespace mod_jumeau\tests;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Test double for the HTTP side of the plugin: stands in for RAGFlow and for the language model service.
 *
 * Routes are matched in registration order on "METHOD uri"; every request is recorded.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_mock {
    /** @var string Address used for the fake RAGFlow server (a documentation-range IP, never blocked by Moodle). */
    public const URL = 'https://203.0.113.10';

    /** @var string Address used for the fake Jumeaux platform. */
    public const PLATFORM = 'https://203.0.113.20';

    /** @var array[] Recorded requests: method, uri, body. */
    public array $requests = [];

    /** @var array[] Registered routes: [method, regex, response or callable]. */
    private array $routes = [];

    /**
     * Register a route.
     *
     * @param string $method HTTP method.
     * @param string $regex Regular expression matched against the full URI.
     * @param array|callable $response [status, body] or a callable receiving the request and returning that pair.
     * @return self
     */
    public function on(string $method, string $regex, $response): self {
        $this->routes[] = [$method, $regex, $response];
        return $this;
    }

    /**
     * RAGFlow success body.
     *
     * @param mixed $data Payload.
     * @return array
     */
    public static function ok($data = null): array {
        return [200, ['code' => 0, 'data' => $data]];
    }

    /**
     * RAGFlow application error (HTTP 200 with a non-zero code, as the real server does).
     *
     * @param string $message Message.
     * @param int $code RAGFlow code.
     * @return array
     */
    public static function fail(string $message, int $code = 102): array {
        return [200, ['code' => $code, 'message' => $message]];
    }

    /**
     * Make Moodle use this double for every HTTP call and configure the plugin to talk to the fake server.
     *
     * @param bool $configure Also store the RAGFlow address and key.
     */
    public function install(bool $configure = true): void {
        \core\di::set(\core\http_client::class, new \core\http_client(['handler' => [$this, 'handle']]));
        if ($configure) {
            set_config('ragflowurl', self::URL, 'mod_jumeau');
            \mod_jumeau\config::set_secret('ragflowkey', 'ragflow-testkey-1234');
            set_config('jumeauxurl', self::PLATFORM, 'mod_jumeau');
            \mod_jumeau\config::set_secret('jumeauxkey', 'jn_testkey_platform_1234');
        }
    }

    /**
     * Guzzle handler.
     *
     * @param RequestInterface $request Request.
     * @param array $options Options.
     * @return \GuzzleHttp\Promise\PromiseInterface
     */
    public function handle(RequestInterface $request, array $options) {
        $uri = (string) $request->getUri();
        $body = (string) $request->getBody();
        $request->getBody()->rewind();
        $this->requests[] = ['method' => $request->getMethod(), 'uri' => $uri, 'body' => $body,
            'auth' => $request->getHeaderLine('Authorization'), 'headers' => $request->getHeaders(), 'options' => $options];
        foreach ($this->routes as [$method, $regex, $response]) {
            if ($method === $request->getMethod() && preg_match($regex, $uri)) {
                [$status, $payload] = is_callable($response) ? $response($request) : $response;
                return Create::promiseFor(new Response(
                    $status,
                    ['Content-Type' => 'application/json'],
                    is_string($payload) ? $payload : json_encode($payload)
                ));
            }
        }
        return Create::promiseFor(new Response(
            404,
            ['Content-Type' => 'application/json'],
            json_encode(['code' => 404, 'message' => "no route for {$request->getMethod()} $uri"])
        ));
    }

    /**
     * Requests whose method and URI match.
     *
     * @param string $method HTTP method.
     * @param string $regex Regular expression on the URI.
     * @return array[]
     */
    public function calls(string $method, string $regex): array {
        return array_values(array_filter(
            $this->requests,
            fn($r) => $r['method'] === $method && preg_match($regex, $r['uri'])
        ));
    }

    /**
     * Standard routes of a healthy RAGFlow with one knowledge base per created dataset.
     *
     * @param array $remotedocs Documents returned when listing a knowledge base (by reference, tests may change it).
     * @return self
     */
    public function healthy_ragflow(array &$remotedocs = []): self {
        $counter = 0;
        $this->on('GET', '~/system/healthz$~', [200, ['db' => 'ok', 'doc_engine' => 'ok', 'redis' => 'ok', 'storage' => 'ok',
            'status' => 'ok']]);
        $this->on('GET', '~/api/v1/datasets\?~', self::ok([['id' => 'ds1', 'document_count' => 2, 'chunk_count' => 9]]));
        $this->on('GET', '~/api/v1/models/default~', self::ok(['models' => [
            ['model_type' => 'embedding', 'model_name' => 'emb'], ['model_type' => 'chat', 'model_name' => 'chat']]]));
        $this->on('GET', '~/api/v1/models$~', self::ok([
            ['name' => 'emb', 'model_type' => ['embedding']], ['name' => 'chat', 'model_type' => ['chat']]]));
        $this->on('GET', '~/api/v1/datasets/ds\d+$~', self::ok([['id' => 'ds1']]));
        $this->on('POST', '~/api/v1/datasets$~', fn() => self::ok(['id' => 'ds1']));
        $this->on('GET', '~/api/v1/datasets/ds\d+/documents~', function () use (&$remotedocs) {
            return self::ok(['docs' => $remotedocs]);
        });
        $this->on('POST', '~/documents/parse$~', self::ok());
        $this->on('POST', '~/api/v1/datasets/ds\d+/documents$~', function () use (&$counter) {
            return self::ok([['id' => 'doc' . (++$counter)]]);
        });
        $this->on('DELETE', '~/documents$~', self::ok());
        $this->on('DELETE', '~/api/v1/datasets$~', self::ok());
        $this->on('PATCH', '~/documents/~', self::ok());
        return $this;
    }
}
