<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Exception\BeepyException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\WebhookException;
use Beepy\Webhook;
use Beepy\WebhookEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the shared vectors do not say about the webhook check: PHP's own types, odd base64, and where the secret shows. */
final class WebhookTest extends TestCase
{
    private const string BYTES = 'example-key-not-a-real-one';

    private const string BODY = '{"type":"ask.answered","timestamp":"2026-12-03T04:22:40Z","data":{}}';

    private static function secret(): string
    {
        return 'whsec_' . base64_encode(self::BYTES);
    }

    /** @return array<string, string> The headers of a request that is signed now. */
    private static function headers(string $body, int $age = 0): array
    {
        $time = (string) (time() - $age);
        $signature = base64_encode(hash_hmac('sha256', "msg_example.{$time}.{$body}", self::BYTES, true));

        return ['Webhook-Id' => 'msg_example', 'Webhook-Timestamp' => $time, 'Webhook-Signature' => "v1,{$signature}"];
    }

    private static function event(string $body): WebhookEvent
    {
        return (new Webhook(self::secret()))->verify($body, self::headers($body));
    }

    /** @param array<array-key, mixed> $headers */
    private static function reasonOf(string $body, array $headers): string
    {
        try {
            (new Webhook(self::secret()))->verify($body, $headers);
        } catch (WebhookException $error) {
            self::assertSame("the webhook check failed: {$error->reason}", $error->getMessage());

            return $error->reason;
        }

        return 'none';
    }

    public function test_the_time_is_that_of_this_computer(): void
    {
        self::assertSame('none', self::reasonOf(self::BODY, self::headers(self::BODY, age: 295)));
        self::assertSame('none', self::reasonOf(self::BODY, self::headers(self::BODY, age: -295)));
        self::assertSame('timestamp_out_of_tolerance', self::reasonOf(self::BODY, self::headers(self::BODY, age: 305)));
        self::assertSame('timestamp_out_of_tolerance', self::reasonOf(self::BODY, self::headers(self::BODY, age: -305)));
        $event = (new Webhook(self::secret(), tolerance: 400))->verify(self::BODY, self::headers(self::BODY, age: 305));
        self::assertSame('ask.answered', $event->type);
    }

    /** @return iterable<array{string|false}> */
    public static function badSecrets(): iterable
    {
        yield 'a variable that is not set' => [getenv('BEEPY_TEST_NOT_SET')];
        yield 'nothing' => [''];
        yield 'white space' => [" \r\n"];
        yield 'only the prefix' => ['whsec_ '];
        yield 'only the padding' => ['whsec_===='];
        yield 'without its padding' => ['whsec_' . rtrim(base64_encode(self::BYTES), '=')];
        yield 'white space inside' => ['whsec_ ' . base64_encode(self::BYTES)];
        yield 'the letters of URLs' => ['whsec_-_-_'];
    }

    #[DataProvider('badSecrets')]
    public function test_a_bad_secret_is_refused(string|false $secret): void
    {
        $this->expectException(WebhookException::class);
        $this->expectExceptionMessage('bad_secret');
        new Webhook($secret);
    }

    /** @return iterable<array{float}> */
    public static function badTolerances(): iterable
    {
        yield from [[0.0], [-1.0], [NAN], [INF]];
    }

    #[DataProvider('badTolerances')]
    public function test_a_tolerance_is_a_number_above_0(float $tolerance): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('tolerance');
        new Webhook(self::secret(), $tolerance);
    }

    public function test_the_first_of_a_header_that_came_twice_counts(): void
    {
        $good = self::headers(self::BODY);
        $lists = array_map(static fn(string $value): array => [$value, 'other'], $good);
        self::assertSame('none', self::reasonOf(self::BODY, $lists));
        self::assertSame('none', self::reasonOf(self::BODY, [...$good, 'webhook-signature' => 'v1,b3RoZXI=']));
        self::assertSame('no_matching_signature', self::reasonOf(self::BODY, ['webhook-signature' => 'v1,b3RoZXI=', ...$good]));
        self::assertSame('no_matching_signature', self::reasonOf(self::BODY, [...$good, 'Webhook-Signature' => ['v1,b3RoZXI=', $good['Webhook-Signature']]]));
        foreach ([null, [], [null], '', 7, new \stdClass(), [['msg_example']]] as $nothing) {
            self::assertSame('missing_header', self::reasonOf(self::BODY, [...$good, 'Webhook-Id' => $nothing]));
        }
    }

    public function test_only_a_whole_signature_counts(): void
    {
        $good = self::headers(self::BODY);
        $signature = substr($good['Webhook-Signature'], strlen('v1,'));
        foreach (['v1,', 'v1', $signature, "V1,{$signature}", "v1,{$signature}=", 'v1,' . rtrim($signature, '='), 'v1,' . substr($signature, 0, 8), "v1a,{$signature}"] as $bad) {
            self::assertSame('no_matching_signature', self::reasonOf(self::BODY, [...$good, 'Webhook-Signature' => $bad]), $bad);
        }
        self::assertSame('no_matching_signature', self::reasonOf(self::BODY . "\n", $good));
        self::assertSame('no_matching_signature', self::reasonOf(self::BODY, [...$good, 'Webhook-Id' => 'msg_other']));
        self::assertSame('bad_timestamp', self::reasonOf(self::BODY, [...$good, 'Webhook-Timestamp' => "{$good['Webhook-Timestamp']}\n"]));
    }

    public function test_a_signed_body_that_is_no_text_is_no_event(): void
    {
        foreach (["{\"type\":\"\xff\"}", '', 'null', '"ask.answered"', str_repeat('[', 1000)] as $body) {
            self::assertSame('bad_payload', self::reasonOf($body, self::headers($body)));
        }
    }

    public function test_large_whole_numbers_come_back_unchanged(): void
    {
        $event = self::event('{"type":"post.confirmed","data":{"id":9223372036854775807,"in":{"list":[-9223372036854775808]}}}');
        self::assertSame(['id' => PHP_INT_MAX, 'in' => ['list' => [PHP_INT_MIN]]], $event->data);
        self::assertSame('', $event->timestamp);
    }

    public function test_an_ask_that_cannot_be_read_in_full_is_none(): void
    {
        $event = self::event('{"type":"ask.answered","data":{"ask":{"status":"answered","answer":{"answers":{"confirm":{"options":["approve",null]}}}},"run":{"title":"Backup"}}}');
        self::assertNull($event->ask);
        self::assertSame('Backup', $event->run?->title);
        self::assertArrayHasKey('ask', $event->data);
        foreach (['[1]', '"text"', 'null', '7'] as $data) {
            $event = self::event("{\"type\":\"ask.answered\",\"data\":{$data}}");
            self::assertSame([[], null, null], [$event->data, $event->ask, $event->run]);
        }
    }

    public function test_the_secret_is_in_nothing_it_is_printed_as(): void
    {
        $webhook = new Webhook(self::secret());
        ob_start();
        var_dump($webhook, (array) $webhook);
        print_r($webhook);
        print_r((array) $webhook);
        $printed = ob_get_clean() . json_encode($webhook, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(self::BYTES, $printed);
        self::assertStringNotContainsString(base64_encode(self::BYTES), $printed);
        self::assertStringContainsString('300', $printed);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('not allowed');
        serialize($webhook);
    }

    public function test_the_secret_is_in_no_trace(): void
    {
        $calls = [
            'tolerance' => static fn() => new Webhook(self::secret(), tolerance: 0),
            'bad_secret' => static fn() => new Webhook(self::secret() . '*'),
            'missing_header' => static fn() => (new Webhook(self::secret()))->verify(self::BODY, []),
            'bad_payload' => static fn() => (new Webhook(self::secret()))->verify('{}', self::headers('{}')),
        ];
        foreach ($calls as $expected => $call) {
            try {
                $call();
                self::fail("no error for {$expected}");
            } catch (BeepyException $error) {
                self::assertStringContainsString($expected, $error->getMessage());
                self::assertNotSame([], $error->getTrace()[0]['args'] ?? [], 'this PHP keeps no arguments in a trace');
                $printed = $error . Printed::error($error);
                self::assertStringNotContainsString(self::BYTES, $printed);
                self::assertStringNotContainsString(base64_encode(self::BYTES), $printed);
            }
        }
    }
}
