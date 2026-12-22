<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Exception\ConfigException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The raw call: what it sends, what it gives back, and what it refuses. */
final class RequestTest extends TestCase
{
    private static function client(Server $server): Beepy
    {
        return new Beepy('bpy_test_example', "http://{$server->host}", timeout: 2);
    }

    /** @return iterable<array{string, string}> */
    public static function refused(): iterable
    {
        yield from [
            ["GET\n", '/v1/key'], ["GET\r\nx-other: 1", '/v1/key'], ['GÉT', '/v1/key'], ['GET', "/v1/key\n"], ['GET', "/v1/key\0"],
            ['GET', ''], ['GET', '/v1'], ['GET', '/V1/key'], ['GET', '//v1/key'], ['GET', 'https://example.com/v1/key'],
            ['GET', '/v1/..'], ['GET', '/v1/%2E%2e'], ['GET', '/v1/a/.%2e/b'], ['GET', '/v1/%2e'],
        ];
    }

    #[DataProvider('refused')]
    public function test_an_unclear_method_or_path_is_refused(string $method, string $path): void
    {
        $this->expectException(ConfigException::class);
        (new Beepy('bpy_test_example', 'http://127.0.0.1:1', maxTries: 1))->request($method, $path);
    }

    public function test_a_bad_query_body_or_key_is_refused(): void
    {
        $client = new Beepy('bpy_test_example', 'http://127.0.0.1:1', maxTries: 1);
        $calls = [
            static fn() => $client->request('GET', '/v1/posts', query: ['tag' => new \stdClass()]),
            static fn() => $client->request('POST', '/v1/posts', json: "\xff"),
            static fn() => $client->request('POST', '/v1/posts', json: NAN),
            static fn() => $client->request('POST', '/v1/posts', idempotencyKey: ' '),
            static fn() => $client->request('POST', '/v1/posts', idempotencyKey: "a\r\nb"),
        ];
        $refused = 0;
        foreach ($calls as $call) {
            try {
                $call();
            } catch (ConfigException) {
                $refused++;
            }
        }
        self::assertCount($refused, $calls);
    }

    public function test_a_head_request_does_not_wait_for_a_body(): void
    {
        $server = new Server("HTTP/1.1 200 OK\r\nContent-Length: 99\r\nX-Request-Id: req_1\r\n\r\n");
        $answer = self::client($server)->request('HEAD', '/v1/key');
        self::assertSame([200, 'req_1', null], [$answer->status, $answer->headers['x-request-id'], $answer->json]);
        self::assertStringStartsWith("HEAD /v1/key HTTP/1.1\r\n", $server->requests()[0]);
    }

    public function test_the_headers_have_one_name_whatever_the_server_wrote(): void
    {
        $server = new Server(Server::answer('{}', '200 OK', 'X-Thing: a', 'x-THING: b', 'Empty:'));
        $headers = self::client($server)->request('GET', '/v1/key')->headers;
        self::assertSame(['x-thing' => 'a, b', 'empty' => '', 'content-length' => '2'], $headers);
    }

    /** @return iterable<array{string, mixed}> */
    public static function bodies(): iterable
    {
        yield from [['', null], ['null', null], ['[1, {"a": {}}]', [1, ['a' => []]]], ['"text"', 'text'], ['7', 7], ['9223372036854775807', PHP_INT_MAX]];
    }

    #[DataProvider('bodies')]
    public function test_any_json_comes_back(string $body, mixed $json): void
    {
        $server = new Server(Server::answer($body));
        self::assertSame($json, self::client($server)->request('GET', '/v1/key')->json);
    }

    public function test_a_body_is_sent_as_it_was_given(): void
    {
        $server = new Server(Server::answer('{}'));
        $client = self::client($server);
        foreach ([[], new \stdClass(), ['a' => null], false, 0] as $json) {
            $client->request('PUT', '/v1/thing', json: $json);
        }
        $client->request('PUT', '/v1/thing');
        $sent = array_map(static fn(string $request): string => explode("\r\n\r\n", $request, 2)[1], $server->requests());
        self::assertSame(['[]', '{}', '{"a":null}', 'false', '0', ''], $sent);
        self::assertStringNotContainsStringIgnoringCase('content-type', $server->requests()[5]);
        self::assertStringNotContainsStringIgnoringCase('idempotency-key', implode($server->requests()));
    }

    public function test_only_a_get_a_delete_or_a_key_is_tried_again(): void
    {
        $tries = static function (string $method, ?string $key): int {
            $server = new Server(Server::answer('', '503 No', 'Retry-After: 0'));
            try {
                self::client($server)->request($method, '/v1/thing', idempotencyKey: $key);
            } catch (ApiException) {
                return count($server->requests());
            }
            self::fail('the call did not fail');
        };
        self::assertSame([3, 3, 1, 1, 1, 3], [
            $tries('GET', null), $tries('DELETE', null), $tries('POST', null), $tries('PATCH', null), $tries('HEAD', null), $tries('POST', 'own-key'),
        ]);
    }
}
