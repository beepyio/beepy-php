<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\NetworkException;
use Beepy\Exception\WebhookException;
use Beepy\Internal\Answer;
use Beepy\Internal\Clock;
use Beepy\Internal\Network;
use Beepy\Testing\FakeBeepy;
use Beepy\Testing\SentRequest;
use Beepy\Testing\SignedEvent;
use Beepy\Webhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the cases of the kit cannot see, or do not say, about the test helper. */
final class FakeTest extends TestCase
{
    private const array ASK = ['title' => 'Ship v2.4.1?', 'questions' => [['key' => 'confirm', 'options' => [
        ['key' => 'approve', 'label' => 'Approve'],
        ['key' => 'deny', 'label' => 'Deny'],
    ]]]];

    private const string UNKNOWN = '0193f0a9-1111-7aaa-8bbb-000000000001';

    /** The text of the mistake that this is, and it must be one. */
    private static function mistake(\Closure $use): string
    {
        try {
            $use();
        } catch (\AssertionError $mistake) {
            return $mistake->getMessage();
        }
        self::fail('it was no mistake');
    }

    public function test_it_reads_nothing_from_the_environment(): void
    {
        $server = new Server(Server::answer('{"id": "real"}', '201 Created'));
        $own = ['BEEPY_API_KEY' => 'bpy_live_example_of_a_real_one', 'BEEPY_API_URL' => "http://{$server->host}"];
        $before = array_map(getenv(...), array_combine(array_keys($own), array_keys($own)));
        try {
            foreach ($own as $name => $value) {
                putenv("{$name}={$value}");
                $_ENV[$name] = $value;
            }
            $fake = new FakeBeepy();
            self::assertSame('00000000-0000-7000-8000-000000000001', $fake->client->posts()->create(['title' => 'Deployed'])->id);
            self::assertSame(['baseUrl' => 'https://beepy.invalid'], $fake->client->__debugInfo());
            self::assertStringNotContainsString('bpy_live', print_r($fake, true) . var_export($fake, true));
        } finally {
            foreach ($before as $name => $value) {
                putenv($value === false ? $name : "{$name}={$value}");
                unset($_ENV[$name]);
            }
        }
        self::assertSame([], $server->requests());
    }

    public function test_the_normal_use_of_the_sdk_does_not_load_it(): void
    {
        $program = 'require ' . var_export(__DIR__ . '/../vendor/autoload.php', true) . ';'
            . '$beepy = new Beepy\Beepy("bpy_test_example", "http://127.0.0.1:1", maxTries: 1);'
            . 'try { $beepy->posts()->create(["title" => "Done"]); } catch (Beepy\Exception\NetworkException) { echo "tried "; }'
            . 'new Beepy\Webhook("whsec_ZXhhbXBsZQ==");'
            . 'echo count(preg_grep("~src.Testing.~", get_included_files()));';
        // A list, not one line for a shell: escapeshellarg() takes the quotes out on Windows.
        $process = proc_open([PHP_BINARY, '-r', $program], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        self::assertSame('tried 0', stream_get_contents($pipes[1]));
        self::assertSame(0, proc_close($process));
    }

    /** @return iterable<string, array{\Closure(FakeBeepy): mixed}> */
    public static function mistakes(): iterable
    {
        yield 'an ask without a line' => [static fn(FakeBeepy $fake) => $fake->client->asks()->createAndWait(self::ASK)];
        yield 'an answer that does not fit' => [static function (FakeBeepy $fake): void {
            $fake->answer(['confirm' => 'yes']);
            $fake->client->asks()->create(self::ASK);
        }];
        yield 'a call it does not know' => [static fn(FakeBeepy $fake) => $fake->client->channels()->list()];
        yield 'a wrong script' => [static fn(FakeBeepy $fake) => $fake->fail(302, 'moved')];
    }

    /** @param \Closure(FakeBeepy): mixed $use */
    #[DataProvider('mistakes')]
    public function test_code_that_catches_everything_cannot_hide_a_mistake(\Closure $use): void
    {
        $fake = new FakeBeepy();
        $first = '';
        try {
            $use($fake);
        } catch (\Throwable $caught) {
            self::assertNotInstanceOf(\Exception::class, $caught, 'catch (\Exception) would hide it');
            $first = $caught->getMessage();
        }
        self::assertNotSame('', $first);
        $uses = [
            static fn() => $fake->sent(),
            static fn() => $fake->sentPosts(),
            static fn() => $fake->sentAsks(),
            static fn() => $fake->approve(),
            static fn() => $fake->deny(),
            static fn() => $fake->answer(['confirm' => 'approve']),
            static fn() => $fake->expire(),
            static fn() => $fake->noAnswer(),
            static fn() => $fake->fail(503, 'service_unavailable'),
            static fn() => $fake->noNetwork(),
            static fn() => $fake->client->posts()->create(['title' => 'Deployed']),
            static fn() => $fake->client->asks()->get(self::UNKNOWN),
        ];
        foreach ($uses as $again) {
            self::assertSame($first, self::mistake($again));
        }
    }

    public function test_the_two_most_common_mistakes_say_what_to_do(): void
    {
        $fake = new FakeBeepy();
        self::assertSame(
            'Nobody was told how to answer the ask "Ship v2.4.1?". Call approve(), deny(), answer(...), expire() or noAnswer() on the fake before your code sends the ask.',
            self::mistake(static fn() => $fake->client->asks()->createAndWait(self::ASK)),
        );
        $fake = new FakeBeepy();
        $fake->answer(['confirm' => 'yes']);
        self::assertSame(
            'answer(...) picks "yes", but the question "confirm" of the ask "Ship v2.4.1?" has: approve, deny. Use answer(...) with one of these.',
            self::mistake(static fn() => $fake->client->asks()->createAndWait(self::ASK)),
        );
    }

    /** @return \Closure(): int How often the SDK has asked the network from now on. */
    private static function counted(FakeBeepy $fake): \Closure
    {
        return (function (): \Closure {
            $counter = new class ($this->http->network) implements Network {
                public int $tries = 0;

                public function __construct(private readonly Network $network) {}

                public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer
                {
                    if (++$this->tries > 5000) {
                        throw new \AssertionError('it goes on and on'); // no error of the SDK, so it ends every wait
                    }

                    return $this->network->exchange($method, $target, $headers, $body, $timeout);
                }
            };
            $this->http->network = $counter;

            return static fn(): int => $counter->tries;
        })->call($fake->client);
    }

    /** @return iterable<string, array{\Closure(FakeBeepy): mixed, int}> */
    public static function failures(): iterable
    {
        yield '503' => [static fn(FakeBeepy $fake) => $fake->fail(503, 'service_unavailable'), 3];
        yield 'no network' => [static fn(FakeBeepy $fake) => $fake->noNetwork(), 3];
        yield '429 of a quota' => [static fn(FakeBeepy $fake) => $fake->fail(429, 'limit_exceeded'), 1];
        yield '429 of a rate' => [static fn(FakeBeepy $fake) => $fake->fail(429, 'rate_limited'), 3];
        yield '422' => [static fn(FakeBeepy $fake) => $fake->fail(422, 'validation_failed'), 1];
    }

    /** @param \Closure(FakeBeepy): mixed $line */
    #[DataProvider('failures')]
    public function test_a_failure_is_tried_as_the_real_one_and_each_call_is_listed_once(\Closure $line, int $tries): void
    {
        $fake = new FakeBeepy();
        $line($fake);
        $counted = self::counted($fake);
        $calls = [
            static fn() => $fake->client->runs()->heartbeat('nightly'), // two that look the same
            static fn() => $fake->client->runs()->heartbeat('nightly'),
            static fn() => $fake->client->posts()->create(['title' => 'Deployed']),
            static fn() => $fake->client->posts()->get(self::UNKNOWN), // a read is not listed
        ];
        $start = hrtime(true);
        foreach ($calls as $call) {
            $before = $counted();
            try {
                $call();
                self::fail('it did not fail');
            } catch (ApiException|NetworkException $error) {
                self::assertSame($tries, $counted() - $before);
            }
        }
        self::assertLessThan(0.5, (hrtime(true) - $start) / 1e9);
        self::assertSame(
            ['PATCH /v1/runs/nightly', 'PATCH /v1/runs/nightly', 'POST /v1/posts'],
            array_map(static fn(SentRequest $sent): string => "{$sent->method} {$sent->path}", $fake->sent()),
        );
    }

    public function test_a_write_after_a_wait_is_listed(): void
    {
        $fake = new FakeBeepy();
        $fake->noAnswer();
        $beepy = $fake->client;
        self::assertSame('open', $beepy->asks()->createAndWait(self::ASK, timeout: 0.5)->end);
        $beepy->posts()->create(['title' => 'Nobody answered']);
        self::assertSame([['title' => 'Nobody answered']], $fake->sentPosts());
        self::assertCount(2, $fake->sent());
    }

    public function test_a_long_wait_takes_no_time(): void
    {
        $fake = new FakeBeepy();
        $fake->noAnswer();
        $start = hrtime(true);
        $result = $fake->client->asks()->createAndWait(self::ASK, timeout: 86_400);
        self::assertLessThan(2, (hrtime(true) - $start) / 1e9);
        self::assertSame(['open', false, 'pending', 30], [$result->end, $result->approved(), $result->ask->status, $result->ask->retry_after_s]);
    }

    public function test_seconds_right_after_the_ask_are_the_time_limit_and_never_the_key(): void
    {
        foreach ([20, 90] as $seconds) {
            $fake = new FakeBeepy();
            $fake->noAnswer();
            $fake->noAnswer();
            $clock = (fn(): Clock => $this->http->clock)->call($fake->client);
            foreach (range(1, 2) as $_) { // the same ask again, as the next deploy sends it
                $start = $clock->now();
                self::assertSame('open', WithoutStrictTypes::createAndWait($fake->client, self::ASK, $seconds)->end);
                self::assertSame((float) $seconds, $clock->now() - $start);
            }
            $keys = array_map(static fn(SentRequest $sent): string => (string) $sent->idempotency_key, $fake->sent());
            self::assertCount(2, array_unique($keys));
            foreach ($keys as $key) {
                self::assertMatchesRegularExpression('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $key);
            }
        }
    }

    /** @return iterable<string, array{float}> */
    public static function longTimes(): iterable
    {
        yield 'a year' => [365 * 86_400.0];
        yield 'an age' => [1e18];
        yield 'the longest there is' => [PHP_FLOAT_MAX];
    }

    #[DataProvider('longTimes')]
    public function test_the_longest_wait_ends_too(float $timeout): void
    {
        $fake = new FakeBeepy();
        $fake->noAnswer();
        $fake->approve();
        self::counted($fake);
        $asks = $fake->client->asks();
        $ask = $asks->create(self::ASK);
        foreach (range(1, 2) as $_) { // the second starts late in the time of the fake
            $result = $asks->waitForAnswer($ask, timeout: $timeout);
            self::assertSame(['open', 'pending', 30], [$result->end, $result->ask->status, $result->ask->retry_after_s]);
        }
        self::assertTrue($asks->createAndWait(self::ASK)->approved());
    }

    #[DataProvider('longTimes')]
    public function test_the_longest_wait_that_only_fails_ends_too(float $timeout): void
    {
        foreach ([[static fn(FakeBeepy $fake) => $fake->fail(503, 'service_unavailable'), ApiException::class], [static fn(FakeBeepy $fake) => $fake->noNetwork(), NetworkException::class]] as [$line, $error]) {
            $fake = new FakeBeepy();
            $line($fake);
            self::counted($fake);
            try {
                $fake->client->asks()->waitForAnswer(self::UNKNOWN, timeout: $timeout);
                self::fail('it did not fail');
            } catch (ApiException|NetworkException $caught) {
                self::assertInstanceOf($error, $caught);
            }
        }
    }

    /** @return iterable<string, array{\Closure(FakeBeepy): mixed, string, string, bool}> */
    public static function askLines(): iterable
    {
        yield 'approve' => [static fn(FakeBeepy $fake) => $fake->approve(), 'answered', 'answered', true];
        yield 'deny' => [static fn(FakeBeepy $fake) => $fake->deny(), 'answered', 'answered', false];
        yield 'answer' => [static fn(FakeBeepy $fake) => $fake->answer(['confirm' => 'approve']), 'answered', 'answered', true];
        yield 'expire' => [static fn(FakeBeepy $fake) => $fake->expire(), 'expired', 'expired', false];
        yield 'noAnswer' => [static fn(FakeBeepy $fake) => $fake->noAnswer(), 'pending', 'open', false];
    }

    /** @param \Closure(FakeBeepy): mixed $line */
    #[DataProvider('askLines')]
    public function test_what_an_ask_reads_as(\Closure $line, string $status, string $end, bool $approved): void
    {
        $fake = new FakeBeepy();
        $line($fake);
        $line($fake);
        $asks = $fake->client->asks();
        $created = $asks->create(self::ASK);
        self::assertSame(['pending', null, false], [$created->status, $created->answer, $created->approved()]);
        foreach ([$asks->get($created->id), $asks->wait($created->id), $asks->waitForAnswer($created)->ask] as $ask) {
            self::assertSame([$created->id, $status, $approved], [$ask->id, $ask->status, $ask->approved()]);
            self::assertSame($status === 'pending' ? 30 : null, $ask->retry_after_s);
            self::assertSame($status === 'answered', $ask->answer !== null);
            if ($ask->answer !== null) {
                self::assertSame(['recipient', 'app'], [$ask->answer->answered_as, $ask->answer->source]);
                self::assertSame(['Test', 'Person'], [$ask->answer->answered_by?->first_name, $ask->answer->answered_by?->last_name]);
            }
        }
        $result = $asks->createAndWait(self::ASK);
        self::assertSame([$end, $approved, false], [$result->end, $result->approved(), $result->replayed]);
        self::assertNotSame($created->id, $result->ask->id);
    }

    public function test_an_ask_comes_back_as_it_was_sent(): void
    {
        $fake = new FakeBeepy();
        $ask = $fake->client->asks()->create([...self::ASK, 'kind' => 'deploy', 'ref' => 'job-1', 'metadata' => ['build' => 8841], 'tags' => ['prod'], 'expires_in' => 600]);
        self::assertSame(['deploy', 'job-1', ['build' => 8841], ['prod'], 'neutral'], [$ask->kind, $ask->ref, $ask->metadata, $ask->tags, $ask->tone]);
        self::assertSame(['approve', 'deny'], array_map(static fn($option): string => $option->key, $ask->questions[0]->options ?? []));
        self::assertSame([], $ask->extra, 'what the API does not send back');
        self::assertNotSame('', $ask->post_id);
        self::assertSame('other', $fake->client->asks()->create([...self::ASK, 'kind' => null])->kind);
    }

    public function test_an_ask_without_a_title_or_questions_is_an_error(): void
    {
        foreach (['title', 'questions'] as $name) {
            $fake = new FakeBeepy();
            try {
                $fake->client->asks()->create(array_diff_key(self::ASK, [$name => true]));
                self::fail("an ask without {$name} was taken");
            } catch (ApiException $error) {
                self::assertSame('http_201', $error->errorCode);
            }
            self::assertCount(1, $fake->sentAsks());
        }
    }

    public function test_a_question_key_may_be_a_number(): void
    {
        $fake = new FakeBeepy();
        $fake->answer(['1' => 'go']);
        $ask = ['title' => 'Ship?', 'questions' => [['key' => '1', 'options' => [['key' => 'go', 'label' => 'Go'], ['key' => 'stop', 'label' => 'Stop']]]]];
        self::assertTrue($fake->client->asks()->createAndWait($ask)->approved('1', 'go'));
    }

    public function test_an_answer_must_be_a_text(): void
    {
        $fake = new FakeBeepy();
        $fake->answer(['confirm' => ['approve']]); // @phpstan-ignore argument.type
        self::assertStringContainsString('"confirm"', self::mistake(static fn() => $fake->client->asks()->create(self::ASK)));
    }

    public function test_a_post_reads_as_resolved_after_it_was_resolved(): void
    {
        $posts = (new FakeBeepy())->client->posts();
        $post = $posts->create(['title' => 'API is slow', 'body' => 'long text', 'expires_in' => 60]);
        self::assertSame(['open', 'created', 'normal', 1, null], [$post->status, $post->outcome, $post->priority, $post->revision, $post->resolved_at]);
        self::assertSame([], $post->extra);
        self::assertSame('open', $posts->get($post->id)->status);
        self::assertSame('resolved', $posts->resolve($post->id)->status);
        $read = $posts->get($post->id);
        self::assertSame(['resolved', 'API is slow'], [$read->status, $read->title]);
        self::assertNotNull($read->resolved_at);
    }

    /** @return iterable<array{array<string, mixed>, string}> */
    public static function ends(): iterable
    {
        yield from [[['result' => 'succeeded'], 'succeeded'], [['result' => 'failed', 'text' => 'Disk full'], 'failed'], [['result' => 'cancelled'], 'cancelled'], [[], 'succeeded']];
    }

    /** @param array<string, mixed> $end */
    #[DataProvider('ends')]
    public function test_a_run_reads_as_it_ended(array $end, string $status): void
    {
        $runs = (new FakeBeepy())->client->runs();
        $run = $runs->start(['run_key' => 'nightly', 'title' => 'Backup', 'step_count' => 3]);
        self::assertSame(['running', null], [$run->status, $run->ended_at]);
        $runs->update('nightly', ['step_index' => 2, 'progress' => 60]);
        $read = $runs->get($run->id);
        self::assertSame(['running', 2, 3, 60], [$read->status, $read->step_index, $read->step_count, $read->progress]);
        self::assertSame($status, $runs->end('nightly', $end)->status);
        $read = $runs->get('nightly');
        self::assertSame([$run->id, $status, $end['text'] ?? null, 2], [$read->id, $read->status, $read->result_text, $read->step_index]);
        self::assertNotNull($read->ended_at);
    }

    public function test_the_end_of_a_run_that_the_test_did_not_start(): void
    {
        $runs = (new FakeBeepy())->client->runs();
        $byKey = $runs->end('nightly', ['result' => 'failed']);
        self::assertSame(['nightly', 'failed'], [$byKey->run_key, $byKey->status]);
        self::assertNotSame('', $byKey->id);
        self::assertSame(self::UNKNOWN, $runs->end(self::UNKNOWN, ['result' => 'failed'])->id);
    }

    public function test_a_run_key_finds_the_newest_run(): void
    {
        $runs = (new FakeBeepy())->client->runs();
        $runs->start(['run_key' => 'nightly', 'title' => 'Monday']);
        $second = $runs->start(['run_key' => 'nightly', 'title' => 'Tuesday']);
        self::assertSame([$second->id, 'Tuesday'], [$runs->get('nightly')->id, $runs->get('nightly')->title]);
    }

    public function test_a_request_of_a_known_path_works_as_its_method(): void
    {
        $fake = new FakeBeepy();
        $answer = $fake->client->request('POST', '/v1/posts', json: ['title' => 'Deployed'], idempotencyKey: 'own-key');
        self::assertSame(201, $answer->status);
        self::assertEquals([new SentRequest('POST', '/v1/posts', ['title' => 'Deployed'], 'own-key')], $fake->sent());
        self::assertSame([['title' => 'Deployed']], $fake->sentPosts());

        // It would have to guess what a query means.
        self::assertStringContainsString('baseUrl', self::mistake(static fn() => $fake->client->request('POST', '/v1/posts', ['event' => 'deploy'], ['title' => 'Deployed'])));
    }

    public function test_a_wrong_argument_is_the_sdks_own_error_and_is_not_sent(): void
    {
        $fake = new FakeBeepy();
        try {
            $fake->client->posts()->resolve('..');
            self::fail('it was taken');
        } catch (ConfigException) {
            self::assertSame([], $fake->sent());
        }
    }

    public function test_two_fakes_know_nothing_of_each_other(): void
    {
        [$one, $two] = [new FakeBeepy(), new FakeBeepy()];
        $one->approve();
        self::assertTrue($one->client->asks()->createAndWait(self::ASK)->approved());
        self::assertSame([], $two->sent());
        self::mistake(static fn() => $two->client->asks()->createAndWait(self::ASK));
        self::assertCount(1, $one->sent());
    }

    private static function secret(): string
    {
        return 'whsec_' . base64_encode('example-key-not-a-real-one');
    }

    public function test_a_signed_event_passes_the_check(): void
    {
        $event = new SignedEvent(self::secret(), 'run.ended', ['run' => ['id' => self::UNKNOWN, 'status' => 'failed']]);
        $read = (new Webhook(self::secret(), tolerance: 5))->verify($event->payload, $event->headers);
        self::assertSame(['run.ended', self::UNKNOWN, $event->headers['webhook-id']], [$read->type, $read->run?->id, $read->id]);
        self::assertEqualsWithDelta(time(), strtotime($read->timestamp), 5);
        self::assertSame(['webhook-id', 'webhook-timestamp', 'webhook-signature'], array_keys($event->headers));

        self::assertStringContainsString('"data":{}', (new SignedEvent(self::secret(), 'test', []))->payload);
        $this->expectExceptionObject(new WebhookException('no_matching_signature'));
        (new Webhook('whsec_' . base64_encode('another-example')))->verify($event->payload, $event->headers);
    }

    public function test_a_signed_event_refuses_a_bad_secret_and_does_not_show_it(): void
    {
        foreach (['', 'whsec_', 'whsec_not base64', false] as $secret) {
            try {
                new SignedEvent($secret, 'ask.answered', []);
                self::fail('it was taken');
            } catch (WebhookException $error) {
                self::assertSame('bad_secret', $error->reason);
                self::assertStringNotContainsString('not base64', Printed::error($error));
            }
        }
        try {
            new SignedEvent(self::secret(), 'ask.answered', ['bad' => "\xff"]);
            self::fail('it was taken');
        } catch (ConfigException $error) {
            self::assertStringNotContainsString(substr(self::secret(), 6), Printed::error($error));
        }
        self::assertStringNotContainsString(substr(self::secret(), 6), print_r(new SignedEvent(self::secret(), 'ask.answered', []), true));
    }

    public function test_the_client_is_the_sdks_own(): void
    {
        self::assertSame(Beepy::class, get_class((new FakeBeepy())->client));
    }
}
