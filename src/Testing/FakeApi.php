<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Testing;

use Beepy\Exception\NetworkException;
use Beepy\Internal\Answer;
use Beepy\Internal\Clock;
use Beepy\Internal\Json;
use Beepy\Internal\Network;
use Beepy\Internal\SentAsk;

/**
 * The API behind a fake, and its time. It opens no connection.
 *
 * @internal
 *
 * @phpstan-type Fields array<array-key, mixed>
 */
final class FakeApi implements Clock, Network
{
    /** No such host can ever exist: the ending is reserved for that. */
    public const string URL = 'https://beepy.invalid';

    private const string CREATED = '2026-01-01T09:00:00Z';

    private const string CHANGED = '2026-01-01T09:01:00Z';

    private const string EXPIRES = '2026-01-01T10:00:00Z';

    private const int PAUSE_S = 30;

    /** How many wait calls for one ask take no time. */
    private const int SHORT_WAITS = 10;

    private const array SENDER = ['type' => 'api_key', 'name' => 'Test'];

    private const array NO_LONGER_PENDING = ['retry_after_s' => null];

    /** What the API sends back of a new post, ask or run, and what stands there when it was not sent. */
    private const array POST = [
        'channel_id' => null, 'connection_id' => null, 'title' => '', 'text' => null, 'priority' => 'normal', 'url' => null,
        'links' => [], 'event' => null, 'tags' => [], 'tone' => 'neutral', 'collapse_key' => null,
    ];

    private const array ASK = [
        'channel_id' => null, 'connection_id' => null, 'kind' => 'other', 'title' => '', 'text' => null, 'details' => null, 'questions' => [],
        'ref' => null, 'metadata' => null, 'tags' => [], 'tone' => 'neutral', 'callback_endpoint_id' => null,
    ];

    private const array RUN = ['channel_id' => null, 'run_key' => '', 'title' => '', ...self::STEP];

    private const array STEP = ['step_index' => null, 'step_count' => null, 'step_label' => null, 'progress' => null];

    private float $now = 0;

    /** Whether the SDK paused just now. After a pause it reads, or sends the same call again. */
    private bool $hasPaused = false;

    private int $count = 0;

    /** @var array<string, int> How many wait calls each ask got. */
    private array $waits = [];

    /** @var list<\Closure(Fields): Fields> What an ask reads as, for each ask line that no ask has taken yet. */
    private array $askLines = [];

    /** @var (\Closure(): Answer)|null */
    private ?\Closure $failure = null;

    private ?string $mistake = null;

    /** @var list<SentRequest> */
    private array $sent = [];

    /** @var array<string, Fields> By ID, as the other two. */
    private array $posts = [];

    /** @var array<string, array{made: Fields, reads: Fields|null, hasLine: bool}> `reads` is null while nobody said how it ends. */
    private array $asks = [];

    /** @var array<string, Fields> */
    private array $runs = [];

    public function now(): float
    {
        return $this->now;
    }

    public function sleep(float $seconds): void
    {
        $this->now += $seconds;
        $this->hasPaused = true;
    }

    /** @param array<array-key, mixed> $answers */
    public function answerLine(string $name, array $answers): void
    {
        $this->askLine($name, fn(array $ask): array => [
            'status' => 'answered',
            'answer' => [
                'answers' => (object) $this->fitting($name, $answers, $ask),
                'answered_by' => ['first_name' => 'Test', 'last_name' => 'Person'],
                'answered_at' => self::CHANGED,
                'answered_as' => 'recipient',
                'source' => 'app',
            ],
            ...self::NO_LONGER_PENDING,
        ]);
    }

    public function expireLine(): void
    {
        $this->askLine('expire()', static fn(): array => ['status' => 'expired', ...self::NO_LONGER_PENDING]);
    }

    public function noAnswerLine(): void
    {
        $this->askLine('noAnswer()', static fn(): array => []);
    }

    public function failLine(int $status, string $code): void
    {
        $this->mustComeBeforeFailure('fail(...)');
        if ($status < 400 || $status > 599) {
            $this->mistake("fail(...) needs a status from 400 to 599, not {$status}.");
        }
        if ($code === '') {
            $this->mistake('fail(...) needs the code of an error, such as "limit_exceeded".');
        }
        $this->failure = static fn(): Answer => self::json($status, [
            'title' => 'The test asked for this error.',
            'status' => $status,
            'code' => $code,
        ]);
    }

    public function noNetworkLine(): void
    {
        $this->mustComeBeforeFailure('noNetwork()');
        $this->failure = static fn(): Answer => throw new NetworkException(self::URL, 'the test asked for no network');
    }

    /** @return list<SentRequest> */
    public function sent(): array
    {
        $this->mustHaveNoMistake();

        return $this->sent;
    }

    /** @return list<array<string, mixed>> The bodies that were sent to make something. */
    public function sentTo(string $path): array
    {
        $bodies = [];
        foreach ($this->sent() as $sent) {
            if ($sent->method === 'POST' && $sent->path === $path) {
                /** @var array<string, mixed> $body */
                $body = is_array($sent->json) ? $sent->json : [];
                $bodies[] = $body;
            }
        }

        return $bodies;
    }

    public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer
    {
        $isAnotherTry = $this->hasPaused;
        $this->hasPaused = false;
        $this->mustHaveNoMistake();
        $json = $body === null ? null : Json::read($body);
        if ($method !== 'GET' && ! $isAnotherTry) {
            $this->sent[] = new SentRequest($method, $target, Json::plain($json), self::idempotencyKey($headers));
        }

        // An ID or a run key may hold any character, so each part is decoded by itself.
        $parts = array_map(rawurldecode(...), explode('/', $target));
        $id = $parts[3] ?? '';
        $call = str_contains($target, '?') ? '' : $method . ' ' . implode('/', [$parts[2] ?? '', ...($id === '' ? [] : ['*']), ...array_slice($parts, 4)]);
        if ($call === 'GET asks/*/wait') {
            $this->hold($id);
        }
        $isAskRead = $call === 'GET asks/*' || $call === 'GET asks/*/wait';
        if ($this->failure !== null && $this->askLines === [] && ! ($isAskRead && ($this->asks[$id]['hasLine'] ?? false))) {
            return ($this->failure)();
        }

        $sent = $json instanceof \stdClass ? get_object_vars($json) : [];
        $found = match ($call) {
            'POST posts' => self::json(201, [...$this->newPost($sent), 'outcome' => 'created', 'ignored_tags' => []]),
            'POST posts/*/resolve' => self::json(200, $this->resolvedPost($id)),
            'DELETE posts/*' => new Answer(204, [], ''),
            'POST asks' => self::json(201, [...$this->newAsk($sent), 'ignored_tags' => []]),
            'DELETE asks/*' => self::json(200, $this->cancelledAsk($id)),
            'POST runs' => self::json(201, $this->newRun($sent)),
            'PATCH runs/*' => $this->updateRun($id, $sent),
            'POST runs/*/end' => self::json(200, $this->endedRun($id, $sent)),
            'GET posts/*' => isset($this->posts[$id]) ? self::json(200, $this->posts[$id]) : null,
            'GET asks/*', 'GET asks/*/wait' => isset($this->asks[$id]) ? self::json(200, $this->readAsk($id)) : null,
            'GET runs/*' => ($run = $this->runId($id)) !== null ? self::json(200, $this->runs[$run]) : null,
            default => null,
        };

        return $found ?? $this->mistake("The fake has no answer for {$method} {$target}. It knows posts, asks and runs that this test made with it. "
            . 'For anything else give your code a normal client whose baseUrl is a server of your own.');
    }

    /**
     * The API holds a wait call open, so time passes in it. Here the first ones for an ask take none. Then each takes twice
     * as long as the one before, so that a wait of any length ends after a few of them.
     */
    private function hold(string $id): void
    {
        $this->waits[$id] = ($this->waits[$id] ?? 0) + 1;
        $more = $this->waits[$id] - self::SHORT_WAITS;
        if ($more > 0) {
            $this->now += self::PAUSE_S * 2.0 ** $more;
        }
    }

    /** @param \Closure(Fields): Fields $reads */
    private function askLine(string $name, \Closure $reads): void
    {
        $this->mustComeBeforeFailure($name);
        $this->askLines[] = $reads;
    }

    private function mustComeBeforeFailure(string $name): void
    {
        $this->mustHaveNoMistake();
        if ($this->failure !== null) {
            $this->mistake("{$name} comes after fail(...) or noNetwork(), which last until the end of the test. Take it out, or call it first.");
        }
    }

    private function mustHaveNoMistake(): void
    {
        if ($this->mistake !== null) {
            throw new \AssertionError($this->mistake);
        }
    }

    /** It is no error of the SDK and no `\Exception`, so that code which handles those cannot hide it. */
    private function mistake(string $text): never
    {
        $this->mistake = $text;

        throw new \AssertionError($text);
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private function newPost(array $sent): array
    {
        $id = $this->newId();

        return $this->posts[$id] = self::post($id, $sent);
    }

    /** @return Fields */
    private function resolvedPost(string $id): array
    {
        $post = [
            ...$this->posts[$id] ?? self::post($id, []),
            'status' => 'resolved',
            'resolved_at' => self::CHANGED,
            'resolved_by' => self::SENDER,
            'revision' => 2,
            'updated_at' => self::CHANGED,
        ];
        if (isset($this->posts[$id])) {
            $this->posts[$id] = $post;
        }

        return $post;
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private static function post(string $id, array $sent): array
    {
        return [
            ...self::POST,
            ...self::known(self::POST, $sent),
            'id' => $id,
            'sender' => self::SENDER,
            'revision' => 1,
            'status' => 'open',
            'expires_at' => self::EXPIRES,
            'created_at' => self::CREATED,
            'updated_at' => self::CREATED,
        ];
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private function newAsk(array $sent): array
    {
        $id = $this->newId();
        $this->asks[$id] = ['made' => self::ask($id, $sent), 'reads' => null, 'hasLine' => false];
        $this->giveLine($id);

        return $this->asks[$id]['made'];
    }

    /** The next line belongs to this ask from now on, if there is one. */
    private function giveLine(string $id): void
    {
        $line = array_shift($this->askLines);
        if ($line !== null) {
            $made = $this->asks[$id]['made'];
            $this->asks[$id] = ['made' => $made, 'reads' => $line($made), 'hasLine' => true];
        }
    }

    /** @return Fields */
    private function readAsk(string $id): array
    {
        if ($this->asks[$id]['reads'] === null) {
            $this->giveLine($id);
        }
        ['made' => $made, 'reads' => $reads] = $this->asks[$id];

        return $reads !== null ? [...$made, ...$reads] : $this->mistake('Nobody was told how to answer the ask "' . self::title($made)
            . '". Call approve(), deny(), answer(...), expire() or noAnswer() on the fake before your code sends the ask.');
    }

    /** @return Fields */
    private function cancelledAsk(string $id): array
    {
        $this->asks[$id] ??= ['made' => self::ask($id, []), 'reads' => null, 'hasLine' => false];
        $this->asks[$id]['reads'] = [
            'status' => 'cancelled',
            'cancelled_at' => self::CHANGED,
            'cancelled_by' => 'sender',
            ...self::NO_LONGER_PENDING,
        ];

        return $this->readAsk($id);
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private static function ask(string $id, array $sent): array
    {
        $sent = self::known(self::ASK, $sent);
        if (($sent['details'] ?? null) instanceof \stdClass) {
            $lines = array_filter(get_object_vars($sent['details']), static fn(mixed $line): bool => $line !== null);
            $sent['details'] = (object) ($lines + SentAsk::DETAILS);
        }

        return [
            ...self::ASK,
            ...$sent,
            'id' => $id,
            'post_id' => self::postIdOf($id),
            'status' => 'pending',
            'expires_at' => self::EXPIRES,
            'created_at' => self::CREATED,
            'retry_after_s' => self::PAUSE_S,
        ];
    }

    /**
     * The answers as the API writes them, when they fit the ask.
     *
     * @param  array<array-key, mixed>  $answers
     * @param  Fields  $ask
     * @return array<array-key, array{options: list<string>}|array{text: string}>
     */
    private function fitting(string $name, array $answers, array $ask): array
    {
        $title = self::title($ask);
        $questions = self::questions($ask);
        $keys = implode(', ', array_keys($questions));
        foreach (array_diff_key($answers, $questions) as $question => $_) {
            $this->mistake("{$name} answers the question \"{$question}\", but the ask \"{$title}\" has: {$keys}. Use answer(...) with every question of the ask.");
        }
        $written = [];
        foreach ($questions as $question => ['options' => $options, 'takesText' => $takesText]) {
            $answer = $answers[$question] ?? null;
            if ($answer === null) {
                $this->mistake("{$name} leaves out the question \"{$question}\" of the ask \"{$title}\". Use answer(...) with every question of the ask: {$keys}.");
            }
            if (! is_string($answer)) {
                $this->mistake("{$name} needs one text for the question \"{$question}\" of the ask \"{$title}\": the key of an option. Use answer([\"{$question}\" => ...]) with it.");
            }
            $isOption = in_array($answer, $options, true);
            if (! $isOption && ! $takesText) {
                $this->mistake("{$name} picks \"{$answer}\", but the question \"{$question}\" of the ask \"{$title}\" has: "
                    . ($options === [] ? 'no options, and no allow_text.' : implode(', ', $options) . '. Use answer(...) with one of these.'));
            }
            $written[$question] = $isOption ? ['options' => [$answer]] : ['text' => $answer];
        }

        return $written;
    }

    /**
     * The questions of an ask by their key. What is no question is left out: this does not check the ask.
     *
     * @param  Fields  $ask
     * @return array<array-key, array{options: list<string>, takesText: bool}>
     */
    private static function questions(array $ask): array
    {
        $questions = [];
        foreach (self::keyed($ask['questions'] ?? null) as $key => $question) {
            $questions[$key] = [
                'options' => array_map(strval(...), array_keys(self::keyed($question->options ?? null))),
                'takesText' => ($question->allow_text ?? false) === true,
            ];
        }

        return $questions;
    }

    /** @return array<array-key, \stdClass> The objects of a list by their `key`. */
    private static function keyed(mixed $list): array
    {
        $keyed = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if ($item instanceof \stdClass && is_string($item->key ?? null)) {
                $keyed[$item->key] = $item;
            }
        }

        return $keyed;
    }

    /** @param Fields $ask */
    private static function title(array $ask): string
    {
        return is_string($ask['title']) ? $ask['title'] : '';
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private function newRun(array $sent): array
    {
        $id = $this->newId();

        return $this->runs[$id] = self::run($id, $sent);
    }

    /** The ID of the run with this ID, or of the newest one with this run key. */
    private function runId(string $run): ?string
    {
        if (isset($this->runs[$run])) {
            return $run;
        }
        foreach (array_reverse($this->runs) as $id => $made) {
            if ($made['run_key'] === $run) {
                return $id;
            }
        }

        return null;
    }

    /** @param Fields $sent */
    private function updateRun(string $run, array $sent): Answer
    {
        $id = $this->runId($run);
        if ($id !== null) {
            $this->runs[$id] = self::reported($this->runs[$id], self::known(self::STEP, $sent));
        }

        return new Answer(202, [], '');
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private function endedRun(string $run, array $sent): array
    {
        $end = ['status' => $sent['result'] ?? 'succeeded', 'result_text' => $sent['text'] ?? null, 'ended_at' => self::CHANGED];
        $id = $this->runId($run);
        if ($id !== null) {
            return $this->runs[$id] = self::reported($this->runs[$id], $end);
        }
        $isId = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $run) === 1; // a run key never looks like one

        return self::reported($isId ? self::run($run, []) : self::run($this->newId(), ['run_key' => $run]), $end);
    }

    /**
     * @param  Fields  $sent
     * @return Fields
     */
    private static function run(string $id, array $sent): array
    {
        return [
            ...self::RUN,
            ...self::known(self::RUN, $sent),
            'id' => $id,
            'post_id' => self::postIdOf($id),
            'status' => 'running',
            'seq' => 1,
            'started_at' => self::CREATED,
        ];
    }

    /**
     * @param  Fields  $run
     * @param  Fields  $news
     * @return Fields
     */
    private static function reported(array $run, array $news): array
    {
        return [...$run, ...$news, 'seq' => is_int($run['seq']) ? $run['seq'] + 1 : 1, 'last_update_at' => self::CHANGED];
    }

    /**
     * Of what was sent, the fields that the API sends back. Null counts as not sent.
     *
     * @param  Fields  $fields
     * @param  Fields  $sent
     * @return Fields
     */
    private static function known(array $fields, array $sent): array
    {
        return array_filter(array_intersect_key($sent, $fields), static fn(mixed $value): bool => $value !== null);
    }

    private function newId(): string
    {
        return sprintf('00000000-0000-7000-8000-%012d', ++$this->count);
    }

    /** The post that shows an ask or a run has an ID like theirs, which no other post has. */
    private static function postIdOf(string $id): string
    {
        return substr_replace($id, '9', 19, 1);
    }

    /** @param Fields $fields */
    private static function json(int $status, array $fields): Answer
    {
        return new Answer($status, [['Content-Type', 'application/json']], Json::write((object) $fields));
    }

    /** @param list<string> $headers */
    private static function idempotencyKey(array $headers): ?string
    {
        foreach ($headers as $header) {
            if (str_starts_with($header, 'Idempotency-Key: ')) {
                return substr($header, strlen('Idempotency-Key: '));
            }
        }

        return null;
    }
}
