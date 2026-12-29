<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\DetailsException;
use Beepy\Internal\Answer;
use Beepy\Model\Ask;
use Beepy\Testing\FakeBeepy;
use Beepy\WaitResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A yes counts for exactly what the ask showed, and an ask that shows anything else than what was sent is taken back. */
final class DetailsTest extends TestCase
{
    private const string ID = '0193f0a9-1111-7aaa-8bbb-000000000001';

    private const string RUNS = './deploy.sh --env production';

    private const string WHERE = 'api-prod · /srv/api';

    private const array QUESTIONS = [['key' => 'confirm', 'options' => [['key' => 'approve', 'label' => 'Approve'], ['key' => 'deny', 'label' => 'Deny']]]];

    private const array SENT = ['runs' => self::RUNS, 'runs_kind' => 'command', 'where' => self::WHERE, 'tied' => true];

    /** The same as the API sends it back. */
    private const array SHOWN = [
        ...self::SENT, 'about' => null, 'changes' => null, 'checks' => null, 'permanent' => false, 'hidden_parts' => 0, 'replaces' => null,
    ];

    /** @return array<string, mixed> */
    private static function body(mixed $details = self::SENT): array
    {
        return ['title' => 'Deploy?', 'questions' => self::QUESTIONS, 'details' => $details];
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private static function pending(array $over = []): array
    {
        return ['id' => self::ID, 'title' => 'Deploy?', 'questions' => self::QUESTIONS, 'status' => 'pending', 'details' => self::SHOWN, ...$over];
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private static function yes(array $over = []): array
    {
        return self::pending(['status' => 'answered', 'answer' => ['answers' => ['confirm' => ['options' => ['approve']]]], ...$over]);
    }

    /** @param array<string, mixed> $fields */
    private static function ask(array $fields): Ask
    {
        return (new Answer(200, [], json_encode($fields, JSON_THROW_ON_ERROR)))->read(Ask::class);
    }

    private static function client(PlayedNetwork $network, float $timeout = 15, int $maxTries = 3, ?callable $onRetry = null): Beepy
    {
        $beepy = new Beepy('bpy_test_example', timeout: $timeout, maxTries: $maxTries, onRetry: $onRetry);
        (function () use ($network): void {
            $this->http->network = $network;
            $this->http->clock = $network;
        })->call($beepy);

        return $beepy;
    }

    /** @param array<string, mixed>|null $body */
    private static function refusalOf(Beepy $beepy, ?array $body = null, string $method = 'create'): DetailsException
    {
        try {
            $beepy->asks()->{$method}($body ?? self::body());
        } catch (DetailsException $error) {
            return $error;
        }
        self::fail('the ask was taken');
    }

    /** @return iterable<string, array{mixed}> */
    public static function otherDetails(): iterable
    {
        yield 'null' => [null];
        yield 'an empty object' => [new \stdClass()];
        yield 'no command' => [[...self::SHOWN, 'runs' => null]];
        yield 'an empty command' => [[...self::SHOWN, 'runs' => '']];
        yield 'one more space' => [[...self::SHOWN, 'runs' => self::RUNS . ' ']];
        yield 'one more line' => [[...self::SHOWN, 'runs' => self::RUNS . "\n"]];
        yield 'a character nobody sees' => [[...self::SHOWN, 'runs' => self::RUNS . "\u{200B}"]];
        yield 'the start of the command' => [[...self::SHOWN, 'runs' => './deploy.sh']];
        yield 'another case' => [[...self::SHOWN, 'runs' => strtoupper(self::RUNS)]];
        yield 'another place' => [[...self::SHOWN, 'where' => 'api-stage']];
        yield 'the place in another case' => [[...self::SHOWN, 'where' => ucfirst(self::WHERE)]];
        yield 'no place' => [[...self::SHOWN, 'where' => null]];
        yield 'an empty place' => [[...self::SHOWN, 'where' => '']];
        yield 'a line nobody sent' => [[...self::SHOWN, 'checks' => '14 passed']];
        yield 'an empty line nobody sent' => [[...self::SHOWN, 'checks' => '']];
        yield 'a replaced ask nobody sent' => [[...self::SHOWN, 'replaces' => self::ID]];
        yield 'permanent, which nobody sent' => [[...self::SHOWN, 'permanent' => true]];
        yield 'without the promise' => [array_diff_key(self::SHOWN, ['tied' => 1])];
        yield 'a hidden part nobody sent' => [[...self::SHOWN, 'hidden_parts' => 1]];
    }

    #[DataProvider('otherDetails')]
    public function test_an_ask_that_shows_anything_else_is_canceled(mixed $details): void
    {
        foreach (['create', 'createAndWait'] as $method) {
            foreach ([self::pending(), self::yes()] as $made) {
                $made['details'] = $details;
                $network = new PlayedNetwork([[201, $made], [200, [...$made, 'status' => 'cancelled']]]);
                $error = self::refusalOf(self::client($network), method: $method);
                $isPending = $made['status'] === 'pending';
                self::assertSame($isPending ? ['POST /v1/asks', 'DELETE /v1/asks/' . self::ID] : ['POST /v1/asks'], $network->calls);
                self::assertSame($isPending ? 'cancelled' : 'answered', $error->ask->status);
            }
        }
    }

    public function test_the_error_is_an_api_error_too_and_names_the_request(): void
    {
        $made = self::pending(['details' => null]);
        $error = self::refusalOf(self::client(new PlayedNetwork([[201, $made], [200, [...$made, 'status' => 'cancelled']]])));
        self::assertInstanceOf(ApiException::class, $error);
        self::assertSame(
            ['details_not_shown', 'details_not_shown', 201, 201, 'req_1', null, null],
            [$error->errorCode, $error->getMessage(), $error->status, $error->getCode(), $error->request_id, $error->problem, $error->retry_after_s],
        );
    }

    /** What counts is the JSON that was sent, whatever it was made of. */
    public function test_details_may_be_made_of_objects(): void
    {
        $command = new class implements \JsonSerializable {
            public string $text = './deploy.sh --env production';

            public function jsonSerialize(): string
            {
                return $this->text;
            }
        };
        foreach ([(object) self::SENT, [...self::SENT, 'runs' => $command], [...self::SENT, 'about' => null, 'hidden_parts' => 0.0]] as $details) {
            self::assertSame(self::ID, self::client(new PlayedNetwork([[201, self::pending()]]))->asks()->create(self::body($details))->id);
            $other = self::pending(['details' => [...self::SHOWN, 'runs' => './other.sh']]);
            self::refusalOf(self::client(new PlayedNetwork([[201, $other], [200, [...$other, 'status' => 'cancelled']]])), self::body($details));
        }
    }

    /** The API refuses these. If something else takes them, what comes back is not what was sent. */
    public function test_details_that_the_api_does_not_know_are_not_shown(): void
    {
        $ended = self::yes();
        foreach (['x', 5, true, [], ['a'], [...self::SENT, 'were' => 'api-prod'], [...self::SENT, 'tied' => 'yes'], [...self::SENT, 5 => 'x'], [...self::SENT, 'runs' => 5]] as $details) {
            self::refusalOf(self::client(new PlayedNetwork([[201, $ended]])), self::body($details));
        }
        // A field that is new to this release counts when it comes back as it was sent.
        $new = self::pending(['details' => [...self::SHOWN, 'new' => 'a']]);
        self::assertSame(self::ID, self::client(new PlayedNetwork([[201, $new]]))->asks()->create(self::body([...self::SENT, 'new' => 'a']))->id);
        self::refusalOf(self::client(new PlayedNetwork([[201, [...$new, 'status' => 'expired']]])), self::body([...self::SENT, 'new' => 'b']));
    }

    /** With an idempotency key that was used before, the old ask comes back. Its yes is for what it showed. */
    public function test_an_old_ask_for_another_command_never_counts(): void
    {
        $old = self::yes(['details' => [...self::SHOWN, 'runs' => './deploy.sh --env staging']]);
        $network = new PlayedNetwork([[200, $old]]);
        try {
            self::client($network)->asks()->createAndWait(self::body(), idempotencyKey: 'deploy');
            self::fail('the ask was taken');
        } catch (DetailsException $error) {
            self::assertSame($old['id'], $error->ask->id);
        }
        $result = self::client(new PlayedNetwork([[200, $old]]))->asks()->createAndWait(self::body(null), idempotencyKey: 'deploy');
        self::assertTrue($result->approved());
        self::assertFalse($result->approvedFor(self::RUNS, self::WHERE));
    }

    /** What the wait reads is looked at again by `approvedFor`: it is another answer than that of `create`. */
    public function test_an_ask_that_shows_something_else_after_the_wait_does_not_count(): void
    {
        $later = self::yes(['details' => [...self::SHOWN, 'runs' => './other.sh']]);
        $result = self::client(new PlayedNetwork([[201, self::pending()], [200, $later]]))->asks()->createAndWait(self::body());
        self::assertSame([true, false], [$result->approved(), $result->approvedFor(self::RUNS, self::WHERE)]);
    }

    /** @return iterable<string, array{float, list<array{int, array<string, mixed>|string}|float>, int}> */
    public static function slowCancels(): iterable
    {
        $busy = static fn(int $seconds): array => [503, ['title' => 'Busy.', 'code' => 'busy', 'retry_after_s' => $seconds]];
        yield 'no answer at all' => [15, [60.0], 1];
        yield 'no answer, and a client with a long time limit' => [600, [600.0], 1];
        yield 'no answer, and a client with a short one' => [4, [60.0, 60.0], 2];
        yield 'a pause of nine seconds, then no answer' => [15, [$busy(9), 60.0], 2];
        yield 'a pause as long as the time' => [15, [$busy(10)], 1];
        yield 'three quick refusals' => [15, [[503, ''], [503, ''], [503, '']], 3];
    }

    /** @param list<array{int, array<string, mixed>|string}|float> $answers */
    #[DataProvider('slowCancels')]
    public function test_the_cancel_ends_after_ten_seconds_in_all(float $timeout, array $answers, int $tries): void
    {
        $network = new PlayedNetwork([[201, self::pending(['details' => null])], ...$answers]);
        $error = self::refusalOf(self::client($network, $timeout));
        self::assertSame([self::ID, 'pending'], [$error->ask->id, $error->ask->status]);
        self::assertCount(1 + $tries, $network->calls);
        self::assertLessThanOrEqual(110.0, $network->time);
        foreach (array_slice($network->ends, 1) as $end) {
            self::assertLessThanOrEqual(110.0, $end);
        }
    }

    public function test_the_cancel_is_tried_three_times_and_nobody_hears_of_it(): void
    {
        $made = self::pending(['details' => null]);
        $network = new PlayedNetwork([[201, $made], [503, ''], 0.1, [200, [...$made, 'status' => 'cancelled']]]);
        $heard = 0;
        $error = self::refusalOf(self::client($network, maxTries: 1, onRetry: function () use (&$heard): void {
            $heard++;
        }));
        self::assertSame(['cancelled', 0], [$error->ask->status, $heard]);
        self::assertCount(4, $network->calls);
    }

    /** @return iterable<string, array{int, array<string, mixed>|string}> */
    public static function uselessCancels(): iterable
    {
        yield 'no ask' => [200, '{}'];
        yield 'no JSON' => [200, '<html>'];
        yield 'an ask without a status' => [200, ['id' => self::ID]];
        yield 'another ask' => [200, self::yes(['id' => 'b'])];
        yield 'too late, with another ask' => [409, ['title' => 'x', 'code' => 'ask_already_answered', 'ask' => self::yes(['id' => 'b'])]];
        yield 'too late, without the ask' => [409, ['title' => 'x', 'code' => 'ask_already_answered']];
        yield 'not allowed, with an ask' => [403, ['title' => 'x', 'code' => 'insufficient_scope', 'ask' => self::yes()]];
    }

    /** @param array<string, mixed>|string $body */
    #[DataProvider('uselessCancels')]
    public function test_a_cancel_that_says_nothing_of_the_ask_leaves_it_as_it_was_made(int $status, array|string $body): void
    {
        $error = self::refusalOf(self::client(new PlayedNetwork([[201, self::pending(['details' => null])], [$status, $body]])));
        self::assertSame([self::ID, 'pending'], [$error->ask->id, $error->ask->status]);
    }

    /** It could not be cancelled, but that must not surface as an error about the path. */
    public function test_an_id_that_no_path_can_hold_is_no_other_error(): void
    {
        $network = new PlayedNetwork([[201, self::pending(['id' => '..', 'details' => null])]]);
        self::assertSame('..', self::refusalOf(self::client($network))->ask->id);
        self::assertCount(1, $network->calls);
    }

    /** @return iterable<string, array{string}> */
    public static function changedLines(): iterable
    {
        yield 'an empty line' => [''];
        yield 'a space' => [' '];
        yield 'a line break at its end' => ["2 tables\n"];
        yield 'a space at its end' => ['2 tables '];
        yield 'a space at its start' => [' 2 tables'];
        foreach ([0x00, 0x09, 0x7F, 0x85, 0xAD, 0x34F, 0x61C, 0x115F, 0x1160, 0x17B4, 0x17B5, 0x180B, 0x180F, 0x200B, 0x200D, 0x2028, 0x2029, 0x202E, 0x2065, 0x2066, 0x2800, 0x3164, 0xFE00, 0xFE0F, 0xFEFF, 0xFFA0, 0xFFF0, 0xFFF8, 0xE0000, 0xE0100, 0xE0FFF] as $code) {
            yield sprintf('U+%04X', $code) => ['a' . mb_chr($code, 'UTF-8') . 'b'];
        }
    }

    /** The API would change them, and then the ask could not be compared. */
    #[DataProvider('changedLines')]
    public function test_a_line_that_would_come_back_changed_is_refused(string $line): void
    {
        foreach (['about', 'where', 'changes', 'checks'] as $name) {
            foreach ([[...self::SENT, $name => $line], (object) [...self::SENT, $name => $line]] as $details) {
                $network = new PlayedNetwork([]);
                try {
                    self::client($network)->asks()->create(self::body($details));
                    self::fail('the line was sent');
                } catch (ConfigException $error) {
                    self::assertStringStartsWith("details.{$name} must be one line", $error->getMessage());
                    self::assertSame([], $network->calls);
                }
            }
        }
    }

    public function test_other_lines_are_sent_as_they_are(): void
    {
        foreach (['0', 'a  b', "a\u{A0}b", 'über · 发布', "\u{26A0}\u{FE0F} Drops 2 tables", "e\u{301}", "\u{FFFD}"] as $line) {
            $network = new PlayedNetwork([[201, self::pending(['details' => [...self::SHOWN, 'about' => $line]])]]);
            self::assertSame($line, self::client($network)->asks()->create(self::body([...self::SENT, 'about' => $line]))->details?->about);
        }
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function otherStarts(): iterable
    {
        yield 'another command' => ['./deploy.sh --env staging', self::WHERE];
        yield 'one more space' => [self::RUNS . ' ', self::WHERE];
        yield 'a space less' => [str_replace(' ', '', self::RUNS), self::WHERE];
        yield 'a line break' => [self::RUNS . "\n", self::WHERE];
        yield 'a null byte' => [self::RUNS . "\0", self::WHERE];
        yield 'another case' => [strtoupper(self::RUNS), self::WHERE];
        yield 'a letter that looks alike' => [str_replace('e', "\u{435}", self::RUNS), self::WHERE];
        yield 'another place' => [self::RUNS, 'api-stage'];
        yield 'the place in another case' => [self::RUNS, ucfirst(self::WHERE)];
        yield 'no place' => [self::RUNS, null];
        yield 'an empty place' => [self::RUNS, ''];
        yield 'nothing' => ['', self::WHERE];
    }

    #[DataProvider('otherStarts')]
    public function test_a_yes_does_not_count_for_anything_else(string $runs, ?string $where): void
    {
        $ask = self::ask(self::yes());
        self::assertTrue($ask->approvedFor(self::RUNS, self::WHERE));
        self::assertTrue((new WaitResult($ask, 'answered'))->approvedFor(self::RUNS, self::WHERE));
        self::assertFalse($ask->approvedFor($runs, $where));
        self::assertFalse((new WaitResult($ask, 'answered'))->approvedFor($runs, $where));
    }

    /** PHP takes `'1e1' == '10'` and `'0' == ''`, and an approval must not. */
    public function test_texts_that_php_takes_as_the_same_are_not(): void
    {
        foreach ([['10', '1e1'], ['0', '00'], ['1', '1.0'], ['0', ''], ['100', ' 100']] as [$shown, $given]) {
            $ask = self::ask(self::yes(['details' => ['runs' => $shown, 'where' => $shown]]));
            self::assertTrue($ask->approvedFor($shown, $shown));
            self::assertFalse($ask->approvedFor($given, $shown));
            self::assertFalse($ask->approvedFor($shown, $given));
        }
    }

    public function test_every_doubt_is_a_no(): void
    {
        $nowhere = self::yes(['details' => [...self::SHOWN, 'where' => null]]);
        self::assertTrue(self::ask($nowhere)->approvedFor(self::RUNS));
        self::assertFalse(self::ask($nowhere)->approvedFor(self::RUNS, ''));
        self::assertFalse(self::ask($nowhere)->approvedFor(self::RUNS, self::WHERE));
        foreach ([null, new \stdClass(), ['runs' => null], ['runs' => '']] as $details) {
            self::assertTrue(self::ask(self::yes(['details' => $details]))->approved());
            self::assertFalse(self::ask(self::yes(['details' => $details]))->approvedFor(''));
            self::assertFalse(self::ask(self::yes(['details' => $details]))->approvedFor(self::RUNS));
        }
        self::assertFalse(self::ask(self::yes(['changed' => new \stdClass()]))->approvedFor(self::RUNS, self::WHERE));
        foreach (['pending', 'expired', 'cancelled', 'new'] as $status) {
            self::assertFalse(self::ask(self::yes(['status' => $status]))->approvedFor(self::RUNS, self::WHERE));
        }
        foreach (['open', 'expired', ''] as $end) {
            self::assertFalse((new WaitResult(self::ask(self::yes()), $end))->approvedFor(self::RUNS, self::WHERE));
        }
        self::assertFalse(self::ask(self::yes())->approvedFor(self::RUNS, self::WHERE, option: 'deny'));
        self::assertFalse(self::ask(self::yes())->approvedFor(self::RUNS, self::WHERE, 'ship'));
    }

    /** The ask in a problem is read more tolerantly. What cannot be read there must not turn a no into a yes. */
    public function test_a_broken_ask_in_a_problem_is_never_a_yes(): void
    {
        $asks = [
            [self::yes(), true],
            [self::yes(['changed' => true]), false],
            [self::yes(['changed' => ['at' => 5]]), false],
            [self::yes(['details' => 'x']), false],
            [self::yes(['details' => [...self::SHOWN, 'where' => 5]]), false],
            [self::yes(['details' => [...self::SHOWN, 'tied' => 'no']]), false],
        ];
        foreach ($asks as [$ask, $counts]) {
            try {
                self::client(new PlayedNetwork([[409, ['title' => 'x', 'code' => 'ask_already_answered', 'ask' => $ask]]]))->asks()->cancel(self::ID);
                self::fail('the call did not fail');
            } catch (ApiException $error) {
                self::assertTrue($error->problem?->ask?->approved());
                self::assertSame($counts, $error->problem->ask->approvedFor(self::RUNS, self::WHERE));
                self::assertFalse($error->problem->ask->approvedFor(self::RUNS));
            }
        }
    }

    public function test_the_fake_shows_what_was_sent(): void
    {
        $fake = new FakeBeepy();
        $fake->approve();
        $result = $fake->client->asks()->createAndWait(self::body(['runs' => self::RUNS, 'where' => self::WHERE, 'about' => null]));
        self::assertTrue($result->approvedFor(self::RUNS, self::WHERE));
        self::assertFalse($result->approvedFor('./other.sh', self::WHERE));
        self::assertSame([null, false, 0], [$result->ask->details?->about, $result->ask->details?->tied, $result->ask->details?->hidden_parts]);
        self::assertSame(['runs' => self::RUNS, 'where' => self::WHERE, 'about' => null], $fake->sentAsks()[0]['details']);

        $fake->approve();
        $without = $fake->client->asks()->createAndWait(['title' => 'Deploy?', 'questions' => self::QUESTIONS]);
        self::assertSame([null, true, false], [$without->ask->details, $without->approved(), $without->approvedFor(self::RUNS)]);
    }
}
