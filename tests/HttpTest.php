<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\NetworkException;
use Beepy\Internal\Transport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/** How curl is used: no redirect, one time limit over a whole call, and nothing of its own in the request. */
final class HttpTest extends TestCase
{
    private const string KEY = 'bpy_test_example';

    private static function reasonOf(string $baseUrl, float $timeout = 5): string
    {
        try {
            (new Beepy(self::KEY, $baseUrl, $timeout, maxTries: 1))->key()->get();
        } catch (NetworkException $error) {
            self::assertSame($baseUrl, $error->url);
            self::assertStringNotContainsString(self::KEY, Printed::error($error));

            return $error->reason;
        }
        self::fail('the call did not fail');
    }

    public function test_a_redirect_is_refused_and_the_key_goes_nowhere(): void
    {
        $target = new Server(Server::answer('{}'));
        foreach (['301', '302', '303', '307', '308'] as $status) {
            $server = new Server(Server::answer('', "{$status} Moved", "Location: http://{$target->host}/"));
            self::assertSame('redirect', self::reasonOf("http://{$server->host}"));
            self::assertCount(1, $server->requests());
        }
        self::assertSame([], $target->requests());
    }

    /** @return iterable<array{string}> */
    public static function oddRedirects(): iterable
    {
        yield 'a broken target' => [Server::answer('', '302 Found', 'Location: http://[::bad%zz')];
        yield 'no target' => [Server::answer('', '302 Found')];
        yield 'a body that is cut off' => ["HTTP/1.1 302 Found\r\nLocation: /\r\nContent-Length: 20\r\n\r\n{"];
        yield 'a head that is cut off' => ["HTTP/1.1 302 Found\r\nLocation: /"];
        yield 'a redirect after a hint' => ["HTTP/1.1 103 Early Hints\r\n\r\n" . Server::answer('', '302 Found', 'Location: /')];
        yield 'not modified' => ["HTTP/1.1 304 Not Modified\r\n\r\n"];
    }

    #[DataProvider('oddRedirects')]
    public function test_an_odd_redirect_is_final_too(string $answer): void
    {
        $server = new Server($answer);
        try {
            (new Beepy(self::KEY, "http://{$server->host}"))->key()->get();
            self::fail('the call did not fail');
        } catch (NetworkException $error) {
            self::assertSame('redirect', $error->reason);
        }
        self::assertCount(1, $server->requests());
    }

    /** @return iterable<array{string}> */
    public static function slowStarts(): iterable
    {
        yield 'in the head' => ["HTTP/1.1 200 OK\r\nX-Slow: "];
        yield 'in the body' => ["HTTP/1.1 200 OK\r\nContent-Length: 99\r\n\r\n"];
    }

    #[DataProvider('slowStarts')]
    public function test_an_answer_that_drips_in_ends_at_the_time_limit(string $start): void
    {
        $server = new Server([$start, ...array_merge(...array_fill(0, 40, [50, 'a']))]);
        $began = microtime(true);
        self::assertSame('timeout', self::reasonOf("http://{$server->host}", 0.3));
        self::assertEqualsWithDelta(0.3, microtime(true) - $began, 0.25);
    }

    public function test_a_request_nobody_reads_ends_at_the_time_limit(): void
    {
        $server = new Server([2000], read: false);
        $began = microtime(true);
        try {
            (new Beepy(self::KEY, "http://{$server->host}", 0.3, 1))->posts()->create(['title' => 'Large', 'body' => str_repeat('a', 20_000_000)]);
            self::fail('the call did not fail');
        } catch (NetworkException $error) {
            self::assertSame('timeout', $error->reason);
        }
        self::assertLessThan(1, microtime(true) - $began);
    }

    public function test_a_silent_tls_handshake_ends_at_the_time_limit(): void
    {
        $server = new Server([2000], read: false);
        $began = microtime(true);
        self::assertSame('timeout', self::reasonOf("https://{$server->host}", 0.3));
        self::assertLessThan(1, microtime(true) - $began);
    }

    public function test_a_tiny_time_limit_is_not_no_limit(): void
    {
        $server = new Server([1000, Server::answer('{}')]);
        $began = microtime(true);
        self::assertSame('timeout', self::reasonOf("http://{$server->host}", 0.0001));
        self::assertLessThan(0.5, microtime(true) - $began);
    }

    public function test_a_huge_time_limit_is_a_time_limit(): void
    {
        $server = new Server(Server::answer('{"id": "key"}'));
        self::assertSame('key', (new Beepy(self::KEY, "http://{$server->host}", PHP_FLOAT_MAX))->key()->get()->id);
    }

    /** A connection that is kept may be dead when the next call needs it, and nothing says so until the time is up. */
    public function test_no_call_goes_over_the_connection_of_an_earlier_one(): void
    {
        $server = new Server(Server::answer('{}', '200 OK', 'Connection: keep-alive', 'Keep-Alive: timeout=60'), hold: true);
        $client = new Beepy(self::KEY, "http://{$server->host}", timeout: 2, maxTries: 1);
        for ($call = 1; $call <= 3; $call++) {
            self::assertSame(200, $client->request('GET', '/v1/key')->status);
        }
        self::assertCount(3, $server->requests());
    }

    public function test_a_lost_answer_is_a_network_error(): void
    {
        $reasons = [];
        foreach (['', "HTTP/1.1 200 OK\r\nContent-Length: 20\r\n\r\n{", "no http\r\n\r\n"] as $answer) {
            $server = new Server($answer);
            $reasons[] = self::reasonOf("http://{$server->host}");
        }
        $reasons[] = self::reasonOf('http://127.0.0.1:1');
        $expected = [CURLE_GOT_NOTHING, CURLE_PARTIAL_FILE, CURLE_UNSUPPORTED_PROTOCOL, CURLE_COULDNT_CONNECT];
        self::assertSame(array_map(curl_strerror(...), $expected), $reasons);
    }

    public function test_what_a_server_sends_back_is_not_quoted(): void
    {
        $server = new Server("HTTP/1.1 200 OK\r\nAuthorization Bearer " . self::KEY . "\r\n\r\n");
        self::assertNotSame('', self::reasonOf("http://{$server->host}"));
    }

    public function test_a_post_without_a_body_says_so(): void
    {
        $server = new Server(Server::answer('{"id": "post"}'));
        (new Beepy(self::KEY, "http://{$server->host}"))->posts()->resolve('a/b c');
        [$request] = $server->requests();
        self::assertStringStartsWith("POST /v1/posts/a%2Fb%20c/resolve HTTP/1.1\r\n", $request);
        self::assertStringContainsString("\r\nContent-Length: 0\r\n", $request);
        self::assertStringNotContainsStringIgnoringCase('content-type', $request);
    }

    public function test_a_large_body_is_sent_at_once(): void
    {
        $server = new Server(Server::answer('{"id": "post"}'));
        (new Beepy(self::KEY, "http://{$server->host}"))->posts()->create(['title' => 'Large', 'body' => str_repeat('a', 2_000_000)]);
        self::assertStringNotContainsStringIgnoringCase('expect:', $server->requests()[0]);
    }

    public function test_a_redirect_is_not_waited_for(): void
    {
        foreach (["HTTP/1.1 302 Found\r\n", "HTTP/1.1 302 Found\r\nLocation: /\r\nContent-Length: 20\r\n\r\n"] as $start) {
            $server = new Server([$start, 3000]);
            $began = microtime(true);
            self::assertSame('redirect', self::reasonOf("http://{$server->host}"));
            self::assertLessThan(1, microtime(true) - $began);
        }
    }

    /** @return iterable<array{int, string, string|null}> */
    public static function largeAnswers(): iterable
    {
        yield 'as large as it may be' => [Transport::LARGEST_BODY, '200 OK', null];
        yield 'one byte more' => [Transport::LARGEST_BODY + 1, '200 OK', 'http_200'];
        yield 'an error, which another try could mend' => [Transport::LARGEST_BODY + 1, '503 No', 'http_503'];
    }

    #[DataProvider('largeAnswers')]
    public function test_a_body_has_a_largest_size(int $size, string $status, ?string $expected): void
    {
        $body = '{"id": "key_1"}';
        $server = new Server(["HTTP/1.1 {$status}\r\nX-Request-Id: req_1\r\nContent-Length: {$size}\r\n\r\n{$body}", ['spaces' => $size - strlen($body)]]);
        try {
            $key = (new Beepy(self::KEY, "http://{$server->host}"))->key()->get();
            self::assertSame([null, 'key_1'], [$expected, $key->id]);
        } catch (ApiException $error) {
            self::assertSame([$expected, 'req_1'], [$error->errorCode, $error->request_id]);
        }
        self::assertCount(1, $server->requests());
    }

    public function test_a_packed_body_is_final(): void
    {
        $packed = (string) gzencode('{"id": "key_1", "code": "rate_limited", "title": "Slow down."}');
        foreach (['200 OK' => 'http_200', '503 No' => 'http_503'] as $status => $expected) {
            $server = new Server(Server::answer($packed, $status, 'Content-Encoding: gzip'));
            try {
                (new Beepy(self::KEY, "http://{$server->host}"))->key()->get();
                self::fail('it was taken');
            } catch (ApiException $error) {
                self::assertSame($expected, $error->errorCode);
            }
            self::assertCount(1, $server->requests());
            self::assertStringNotContainsStringIgnoringCase('accept-encoding', $server->requests()[0]);
        }
    }

    public function test_an_empty_code_is_none(): void
    {
        $good = Server::answer('{"id": "key_1"}');
        foreach (['429 Slow' => 2, '503 No' => 2, '409 No' => 1] as $status => $tries) {
            $server = new Server($good, first: Server::answer('{"code": "", "title": "No."}', $status, 'Retry-After: 0'));
            try {
                self::assertSame('key_1', (new Beepy(self::KEY, "http://{$server->host}"))->key()->get()->id);
            } catch (ApiException $error) {
                self::assertSame(['http_409', null], [$error->errorCode, $error->problem]);
            }
            self::assertCount($tries, $server->requests());
        }
    }

    public function test_the_answer_behind_the_hints_counts(): void
    {
        $server = new Server(["HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 103 Early Hints\r\nX-Request-Id: early\r\n\r\n", 50, Server::answer('{"id": "key_1"}')]);
        self::assertSame('key_1', (new Beepy(self::KEY, "http://{$server->host}"))->key()->get()->id);
        self::assertCount(1, $server->requests());
    }

    public function test_a_very_long_wait_is_not_waited_for(): void
    {
        foreach (['11', str_repeat('9', 40)] as $seconds) {
            $server = new Server(Server::answer('{"code": "rate_limited", "title": "Slow down."}', '429 Slow', "Retry-After: {$seconds}"));
            try {
                (new Beepy(self::KEY, "http://{$server->host}"))->key()->get();
                self::fail('the call did not fail');
            } catch (ApiException $error) {
                self::assertSame('rate_limited', $error->errorCode);
            }
            self::assertCount(1, $server->requests());
        }
    }

    public function test_only_the_headers_of_the_last_head_count(): void
    {
        $early = "HTTP/1.1 103 Early Hints\r\nX-Request-Id: early\r\nRetry-After: 1\r\n\r\n";
        $server = new Server($early . Server::answer('', '404 No', 'x-request-id: req_1', 'X-Request-Id: req_2'));
        try {
            (new Beepy(self::KEY, "http://{$server->host}"))->key()->get();
            self::fail('the call did not fail');
        } catch (ApiException $error) {
            self::assertSame(['http_404', 404, 'req_1', null], [$error->errorCode, $error->getCode(), $error->request_id, $error->retry_after_s]);
        }
    }

    /** @return iterable<array{string|list<string|int>, string}> */
    public static function answersThatOnlyGoOn(): iterable
    {
        $switch = "HTTP/1.1 101 Switching Protocols\r\nUpgrade: other\r\nConnection: Upgrade\r\n\r\n";
        yield 'and then nothing' => [[$switch, 3000], 'timeout'];
        yield 'and then the end' => [$switch, (string) curl_strerror(CURLE_GOT_NOTHING)];
        yield 'and then a body' => [$switch . '{"id": "key"}', 'http_101'];
        yield 'and then an answer' => [$switch . Server::answer('{"id": "key"}'), 'http_101'];
        yield 'go on, and then nothing' => [["HTTP/1.1 100 Continue\r\n\r\n", 3000], 'timeout'];
        yield 'an unknown one' => [["HTTP/1.1 199 Other\r\n\r\n", 3000], 'timeout'];
    }

    /** @param string|list<string|int> $answer */
    #[DataProvider('answersThatOnlyGoOn')]
    public function test_a_status_below_200_is_no_answer(string|array $answer, string $expected): void
    {
        $server = new Server($answer);
        $began = microtime(true);
        try {
            (new Beepy(self::KEY, "http://{$server->host}", 0.3, 1))->key()->get();
            self::fail('the call did not fail');
        } catch (ApiException|NetworkException $error) {
            self::assertSame($expected, $error instanceof ApiException ? $error->errorCode : $error->reason);
        }
        self::assertLessThan(1, microtime(true) - $began);
    }

    /** @return iterable<array{string, int|null}> */
    public static function retryAfters(): iterable
    {
        yield from [['3', 3], ['0', 0], ['1.5', null], ['-1', null], ['', null], ['Wed, 23 Dec 2026 07:28:00 GMT', null], ['0000000000000000000007', 7], ['999999999999999999', 999_999_999_999_999_999], ['9999999999999999999', PHP_INT_MAX], [str_repeat('9', 5000), PHP_INT_MAX]];
    }

    #[DataProvider('retryAfters')]
    public function test_only_a_whole_number_is_a_retry_after(string $header, ?int $seconds): void
    {
        $server = new Server(Server::answer('', '503 No', "Retry-After: {$header}"));
        try {
            (new Beepy(self::KEY, "http://{$server->host}", maxTries: 0))->key()->get();
            self::fail('the call did not fail');
        } catch (ApiException $error) {
            self::assertSame(['http_503', $seconds], [$error->errorCode, $error->retry_after_s]);
        }
        self::assertCount(1, $server->requests()); // fewer than 1 try counts as 1
    }

    public function test_the_pause_between_two_tries_is_real(): void
    {
        $server = new Server(Server::answer('', '503 No', 'Retry-After: 1'));
        $heard = [];
        $client = new Beepy(self::KEY, "http://{$server->host}", maxTries: 2, onRetry: function (\Throwable $error, float $wait, int $next) use (&$heard): void {
            $heard[] = [$error->getMessage(), $wait, $next];
        });
        $began = microtime(true);
        try {
            $client->key()->get();
            self::fail('the call did not fail');
        } catch (ApiException) {
            self::assertGreaterThanOrEqual(1, microtime(true) - $began);
        }
        self::assertSame([['http_503', 1.0, 2]], $heard);
    }

    #[RequiresPhpExtension('pcntl')]
    public function test_a_signal_does_not_cut_the_pause_short(): void
    {
        $heard = 0;
        $before = pcntl_async_signals(true);
        pcntl_signal(SIGUSR1, function () use (&$heard): void {
            $heard++;
        });
        $server = new Server(Server::answer('', '503 No', 'Retry-After: 1'));
        $signals = null;
        $began = microtime(true);
        try {
            (new Beepy(self::KEY, "http://{$server->host}", maxTries: 2, onRetry: function () use (&$signals): void {
                $signals = proc_open(['sh', '-c', 'for i in 1 2; do sleep 0.2; kill -USR1 ' . getmypid() . '; done'], [], $pipes);
            }))->key()->get();
            self::fail('the call did not fail');
        } catch (ApiException) {
            self::assertGreaterThanOrEqual(1, microtime(true) - $began);
            self::assertSame(2, $heard);
        } finally {
            if (is_resource($signals)) {
                proc_close($signals);
            }
            pcntl_signal(SIGUSR1, SIG_DFL);
            pcntl_async_signals($before);
        }
    }

    public function test_a_filter_is_sent_as_the_api_reads_it(): void
    {
        $server = new Server(Server::answer('{"data": []}'));
        $client = new Beepy(self::KEY, "http://{$server->host}");
        $client->posts()->list(['tag' => ['a b', 'c&d'], 'limit' => 5, 'cursor' => null, 'open' => true]);
        self::assertStringStartsWith('GET /v1/posts?tag=a%20b&tag=c%26d&limit=5&open=true HTTP', $server->requests()[0]);

        $this->expectException(ConfigException::class);
        $client->posts()->list(['tag' => [['a']]]);
    }

    public function test_a_body_is_written_as_the_caller_meant_it(): void
    {
        $server = new Server(["HTTP/1.1 201 Created\r\n", 100, "Content-Length: 11\r\n\r\n{\"id\": \"a\"}"]);
        $posts = (new Beepy(self::KEY, "http://{$server->host}"))->posts();
        $posts->create([]);
        $posts->create(['title' => 'Ä/ß', 'body' => ['ratio' => 1.0, 'list' => [], 'map' => new \stdClass()]]);
        self::assertStringEndsWith("\r\n\r\n{}", $server->requests()[0]); // and not []
        self::assertStringEndsWith("\r\n\r\n" . '{"title":"Ä/ß","body":{"ratio":1.0,"list":[],"map":{}}}', $server->requests()[1]);
    }

    public function test_a_body_that_is_no_json_is_refused(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('JSON');
        (new Beepy(self::KEY, 'http://127.0.0.1:1'))->posts()->create(['title' => "\xff"]);
    }
}
