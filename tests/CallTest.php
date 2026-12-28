<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Exception\NetworkException;
use Beepy\Model\Ask;
use Beepy\Model\PostWriteResult;
use Beepy\Model\Run;
use Beepy\Testing\FakeBeepy;
use Beepy\WaitResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a call takes for its answer, and what it never does. */
final class CallTest extends TestCase
{
    private const string ID = '0193f0a9-1111-7aaa-8bbb-00000000000a';

    private const string APPROVED = '"status": "answered", "answer": {"answers": {"confirm": {"options": ["approve"]}}}';

    private const array ASK = ['title' => 'Ship?', 'questions' => [['key' => 'confirm']]];

    /** How the API gives that ask back. */
    private const string SENT = '"title": "Ship?", "questions": [{"key": "confirm"}]';

    private static function client(Server $server): Beepy
    {
        return new Beepy('bpy_test_example', "http://{$server->host}");
    }

    /** @return iterable<string, array{\Closure(Beepy): mixed, int}> */
    public static function callsThatReturnNothing(): iterable
    {
        yield 'key.revoke' => [static fn(Beepy $beepy) => $beepy->key()->revoke(), 204];
        yield 'posts.retract' => [static fn(Beepy $beepy) => $beepy->posts()->retract('p'), 204];
        yield 'runs.update' => [static fn(Beepy $beepy) => $beepy->runs()->update('r', ['progress' => 0]), 202];
        yield 'runs.heartbeat' => [static fn(Beepy $beepy) => $beepy->runs()->heartbeat('r'), 202];
    }

    /** @param \Closure(Beepy): mixed $call */
    #[DataProvider('callsThatReturnNothing')]
    public function test_a_call_that_returns_nothing_takes_only_its_own_status(\Closure $call, int $done): void
    {
        $server = new Server("HTTP/1.1 {$done} Done\r\n\r\n");
        $call(self::client($server));
        foreach (array_diff([200, 201, 202, 204], [$done]) as $status) {
            $server = new Server(Server::answer($status === 204 ? '' : '<html></html>', "{$status} Fine"));
            try {
                $call(self::client($server));
                self::fail("{$status} was taken");
            } catch (ApiException $error) {
                self::assertSame("http_{$status}", $error->errorCode);
            }
            self::assertCount(1, $server->requests());
        }
    }

    /** @return iterable<string, array{\Closure(Beepy): mixed}> */
    public static function callsAboutOneAsk(): iterable
    {
        yield 'asks.get' => [static fn(Beepy $beepy) => $beepy->asks()->get(self::ID)];
        yield 'asks.wait' => [static fn(Beepy $beepy) => $beepy->asks()->wait(self::ID)];
        yield 'asks.cancel' => [static fn(Beepy $beepy) => $beepy->asks()->cancel(self::ID)];
        yield 'asks.wait_for_answer' => [static fn(Beepy $beepy) => $beepy->asks()->waitForAnswer(self::ID)];
    }

    /** @param \Closure(Beepy): mixed $call */
    #[DataProvider('callsAboutOneAsk')]
    public function test_another_ask_than_the_one_asked_for_is_an_error(\Closure $call): void
    {
        foreach (['"id": "0193f0a9-1111-7aaa-8bbb-00000000000b", ', '"id": "", ', '"id": null, ', ''] as $id) {
            $server = new Server(Server::answer('{' . $id . self::APPROVED . '}'));
            try {
                $call(self::client($server));
                self::fail('another ask was taken');
            } catch (ApiException $error) {
                self::assertSame('http_200', $error->errorCode);
            }
            self::assertCount(1, $server->requests());
        }
    }

    /** @param \Closure(Beepy): mixed $call */
    #[DataProvider('callsAboutOneAsk')]
    public function test_the_case_of_an_id_does_not_matter(\Closure $call): void
    {
        $server = new Server(Server::answer('{"id": "' . strtoupper(self::ID) . '", ' . self::APPROVED . '}'));
        $result = $call(self::client($server));
        self::assertSame(strtoupper(self::ID), $result instanceof WaitResult ? $result->ask->id : ($result instanceof Ask ? $result->id : null));
    }

    public function test_the_wait_after_a_create_takes_only_the_ask_that_was_created(): void
    {
        // The create says "pending", and every call after it answers for another ask.
        $server = new Server(
            Server::answer('{"id": "other", ' . self::APPROVED . '}'),
            first: Server::answer('{"id": "' . self::ID . '", ' . self::SENT . ', "status": "pending"}', '201 Created'),
        );
        try {
            self::client($server)->asks()->createAndWait(self::ASK);
            self::fail('another ask was taken');
        } catch (ApiException $error) {
            self::assertSame('http_200', $error->errorCode);
        }
        self::assertStringStartsWith('GET /v1/asks/' . self::ID . '/wait ', $server->requests()[1]);
    }

    public function test_the_read_when_the_time_is_up_takes_only_the_ask_of_the_wait(): void
    {
        $server = new Server(Server::answer('{"id": "other", ' . self::APPROVED . '}'), first: Server::answer('', '503 No'));
        try {
            self::client($server)->asks()->waitForAnswer(self::ID, timeout: 0.2);
            self::fail('another ask was taken');
        } catch (ApiException $error) {
            self::assertSame('http_200', $error->errorCode);
        }
        self::assertStringStartsWith('GET /v1/asks/' . self::ID . ' ', $server->requests()[1]);
    }

    public function test_an_ask_that_was_created_without_an_id_is_an_error(): void
    {
        foreach (['"status": "pending"', '"id": null, "status": "pending"', '"id": "", ' . self::APPROVED, self::APPROVED] as $fields) {
            foreach (['create', 'createAndWait'] as $method) {
                $server = new Server(Server::answer('{' . self::SENT . ", {$fields}}", '201 Created'));
                try {
                    self::client($server)->asks()->{$method}(self::ASK);
                    self::fail('it was taken');
                } catch (ApiException $error) {
                    self::assertSame('http_201', $error->errorCode);
                }
                self::assertCount(1, $server->requests());
            }
        }
    }

    /** @return iterable<string, array{\Closure(Beepy): mixed}> */
    public static function writesThatReturnAnObject(): iterable
    {
        yield 'posts.create' => [static fn(Beepy $beepy) => $beepy->posts()->create(['title' => 'Done'])];
        yield 'posts.resolve' => [static fn(Beepy $beepy) => $beepy->posts()->resolve('p')];
        yield 'runs.start' => [static fn(Beepy $beepy) => $beepy->runs()->start(['run_key' => 'r', 'title' => 'Backup'])];
        yield 'runs.end' => [static fn(Beepy $beepy) => $beepy->runs()->end('r', ['result' => 'succeeded'])];
    }

    /** @param \Closure(Beepy): mixed $call */
    #[DataProvider('writesThatReturnAnObject')]
    public function test_a_write_that_comes_back_without_an_id_is_an_error(\Closure $call): void
    {
        foreach (['{"title": "Done", "status": "open"}', '{"id": null}', '{"id": ""}', '{"message": "Service is starting"}', '{}'] as $body) {
            foreach ([200, 201] as $status) {
                $server = new Server(Server::answer($body, "{$status} Fine"));
                try {
                    $call(self::client($server));
                    self::fail("{$body} was taken");
                } catch (ApiException $error) {
                    self::assertSame("http_{$status}", $error->errorCode);
                }
                self::assertCount(1, $server->requests());
            }
        }
    }

    public function test_a_status_that_is_new_is_never_an_approval(): void
    {
        foreach (['delegated', 'Answered', 'answered ', 'approved', ''] as $status) {
            $body = '{"id": "' . self::ID . '", ' . self::SENT . ', "status": "' . $status . '", "answer": {"answers": {"confirm": {"options": ["approve"]}}}}';
            $server = new Server(Server::answer($body));
            $beepy = self::client($server);
            $ask = $beepy->asks()->get(self::ID);
            self::assertFalse($ask->approved());
            foreach ([$beepy->asks()->waitForAnswer($ask), $beepy->asks()->waitForAnswer(self::ID), $beepy->asks()->createAndWait(self::ASK)] as $result) {
                self::assertSame($status, $result->end);
                self::assertFalse($result->approved());
            }

            // The last read, when the time is up.
            $server = new Server(Server::answer($body), first: Server::answer('', '503 No'));
            $result = self::client($server)->asks()->waitForAnswer(self::ID, timeout: 0.1);
            self::assertSame($status, $result->end);
            self::assertFalse($result->approved());
        }
    }

    public function test_replayed_tells_of_an_earlier_call_only(): void
    {
        $replayed = static function (string $status, \Closure $call): bool {
            $server = new Server(Server::answer('{"id": "a", ' . self::SENT . ', "status": "answered"}', $status, 'Idempotent-Replayed: true'));
            $result = $call(self::client($server));
            self::assertTrue($result instanceof PostWriteResult || $result instanceof Ask || $result instanceof WaitResult || $result instanceof Run);

            return $result->replayed;
        };
        $calls = [
            static fn(Beepy $beepy, ?string $key) => $beepy->posts()->create(['title' => 'Done'], idempotencyKey: $key),
            static fn(Beepy $beepy, ?string $key) => $beepy->asks()->create(self::ASK, idempotencyKey: $key),
            static fn(Beepy $beepy, ?string $key) => $beepy->asks()->createAndWait(self::ASK, idempotencyKey: $key),
            static fn(Beepy $beepy, ?string $key) => $beepy->runs()->start(['run_key' => 'a', 'title' => 'Backup'], idempotencyKey: $key),
            static fn(Beepy $beepy, ?string $key) => $beepy->runs()->end('a', ['result' => 'succeeded'], idempotencyKey: $key),
        ];
        foreach ($calls as $call) {
            self::assertTrue($replayed('201 Created', static fn(Beepy $beepy) => $call($beepy, 'own-key')));
            self::assertFalse($replayed('201 Created', static fn(Beepy $beepy) => $call($beepy, null)));
        }
        // A run that is there already answers 200, whoever made the key.
        self::assertTrue($replayed('200 OK', static fn(Beepy $beepy) => $beepy->runs()->start(['run_key' => 'a'])));
        self::assertFalse($replayed('200 OK', static fn(Beepy $beepy) => $beepy->runs()->end('a', ['result' => 'failed'])));
    }

    public function test_the_read_when_the_time_is_up_is_tried_once(): void
    {
        $server = new Server(Server::answer('', '503 No'));
        $began = microtime(true);
        try {
            self::client($server)->asks()->waitForAnswer(self::ID, timeout: 0.2);
            self::fail('the wait did not fail');
        } catch (ApiException $error) {
            self::assertSame('http_503', $error->errorCode);
        }
        $lines = array_map(static fn(string $request): string => strtok($request, "\r") ?: '', $server->requests());
        self::assertSame(['GET /v1/asks/' . self::ID . '/wait HTTP/1.1', 'GET /v1/asks/' . self::ID . ' HTTP/1.1'], $lines);
        self::assertLessThan(0.9, microtime(true) - $began);
    }

    public function test_the_read_when_the_time_is_up_keeps_the_time_limit_of_the_client(): void
    {
        $server = new Server([3000]);
        $began = microtime(true);
        try {
            (new Beepy('bpy_test_example', "http://{$server->host}", timeout: 0.3))->asks()->waitForAnswer(self::ID, timeout: 0.2);
            self::fail('the wait did not fail');
        } catch (NetworkException $error) {
            self::assertSame('timeout', $error->reason);
        }
        self::assertLessThan(1.5, microtime(true) - $began);
    }

    public function test_a_list_with_gaps_is_sent_as_a_list(): void
    {
        // array_filter() keeps the keys, and PHP writes an array with a missing key as an object, which is no list to the API.
        $gaps = static fn(mixed ...$items): array => array_filter([null, $items[0], null, ...array_slice($items, 1)]);
        $options = [['key' => 'approve', 'label' => 'Approve'], ['key' => 'deny', 'label' => 'Deny']];
        $links = [['url' => 'https://example.com/a'], ['url' => 'https://example.com/b']];
        $fake = new FakeBeepy();
        $fake->approve();

        $fake->client->posts()->create(['title' => 'Deployed', 'tags' => $gaps('api', 'live'), 'links' => $gaps(...$links)]);
        $result = $fake->client->asks()->createAndWait([
            'title' => 'Ship it?',
            'tags' => $gaps('api', 'live'),
            'questions' => $gaps(['key' => 'confirm', 'options' => $gaps(...$options)]),
        ]);

        self::assertTrue($result->approved());
        self::assertSame(['title' => 'Deployed', 'tags' => ['api', 'live'], 'links' => $links], $fake->sentPosts()[0]);
        $questions = [['key' => 'confirm', 'options' => $options]];
        self::assertSame(['title' => 'Ship it?', 'tags' => ['api', 'live'], 'questions' => $questions], $fake->sentAsks()[0]);
    }

    public function test_only_the_lists_of_the_api_are_mended(): void
    {
        $sent = ['title' => 'Deployed', 'tags' => ['env' => 'live'], 'links' => null, 'body' => [1 => 'a', 5 => 'b']];
        $ask = ['title' => 'Ship it?', 'metadata' => [7 => 'x'], 'questions' => [['key' => 'why', 'allow_text' => true]]];
        $fake = new FakeBeepy();
        $fake->fail(422, 'validation_failed');
        foreach ([static fn() => $fake->client->posts()->create($sent), static fn() => $fake->client->asks()->create($ask)] as $call) {
            try {
                $call();
                self::fail('the fake refuses every call');
            } catch (ApiException $error) {
                self::assertSame('validation_failed', $error->errorCode);
            }
        }

        self::assertSame($sent, $fake->sentPosts()[0]);
        self::assertSame($ask, $fake->sentAsks()[0]);
    }

    public function test_large_whole_numbers_come_back_unchanged(): void
    {
        $server = new Server(Server::answer('{"id": "' . self::ID . '", "metadata": {"max": 9223372036854775807, "min": -9223372036854775808, "in": [9007199254740993]}}'));
        $ask = self::client($server)->asks()->get(self::ID);
        self::assertSame(['max' => PHP_INT_MAX, 'min' => PHP_INT_MIN, 'in' => [9007199254740993]], $ask->metadata);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function answers(): iterable
    {
        yield 'the option alone' => ['{"options": ["approve"]}', true];
        yield 'twice' => ['{"options": ["approve", "approve"]}', false];
        yield 'with another one' => ['{"options": ["approve", "deny"]}', false];
        yield 'in capitals' => ['{"options": ["Approve"]}', false];
        yield 'none' => ['{"options": []}', false];
        yield 'only a text' => ['{"text": "approve"}', false];
        yield 'nothing' => ['{}', false];
    }

    #[DataProvider('answers')]
    public function test_approved_is_the_one_option_and_nothing_else(string $answer, bool $approved): void
    {
        $fields = '"answer": {"answers": {"confirm": ' . $answer . '}}';
        foreach (['answered' => $approved, 'pending' => false, 'expired' => false, 'cancelled' => false, 'ANSWERED' => false, '' => false] as $status => $expected) {
            $server = new Server(Server::answer('{"id": "' . self::ID . '", "status": "' . $status . '", ' . $fields . '}'));
            $ask = self::client($server)->asks()->get(self::ID);
            self::assertSame($expected, $ask->approved());
            self::assertFalse($ask->approved('other'));
            self::assertFalse($ask->approved(option: 'other'));
            self::assertSame($expected, (new WaitResult($ask, 'answered'))->approved());
            self::assertFalse((new WaitResult($ask, 'open'))->approved());
        }
    }
}
