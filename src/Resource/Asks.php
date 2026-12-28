<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Resource;

use Beepy\Exception\ApiException;
use Beepy\Exception\BeepyException;
use Beepy\Exception\DetailsException;
use Beepy\Internal\Check;
use Beepy\Internal\Http;
use Beepy\Internal\Json;
use Beepy\Internal\SentAsk;
use Beepy\Internal\Wait;
use Beepy\Model\Ask;
use Beepy\Model\Page;
use Beepy\WaitResult;

/** Asks: questions that people answer in the Beepy app. */
final readonly class Asks
{
    /** The time for the cancel of an ask that does not show what was sent, with all its tries. */
    private const float TAKE_BACK_S = 10.0;

    /** @internal */
    public function __construct(private Http $http) {}

    /**
     * Sends an ask and returns at once, without waiting for the answer.
     *
     * The keys of `$ask` go to the API as you type them: `title` and `questions` are required; `text`, `channel_id`,
     * `priority`, `kind`, `details`, `expires_in`, `ref`, `metadata`, `callback_endpoint_id`, `test_outcome`, `url`,
     * `event`, `tags`, `tone`, `body`, `body_type` and `language` are optional.
     *
     * When another ask comes back than the one that was sent, that is an `ApiException`. With `details`, the ask must
     * also show exactly those; else it is canceled, and that is a `DetailsException` with the ask.
     *
     * @param  array<string, mixed>  $ask
     * @param  string|null  $idempotencyKey  The same key sends the same ask only once. Without one, every call sends.
     *                                       A number is a key here too, never a time limit.
     */
    public function create(array $ask, ?string $idempotencyKey = null): Ask
    {
        $body = Json::write((object) self::withLists($ask));
        $sent = new SentAsk($body);
        $sent->checkDetails();
        $answer = $this->http->call(
            'POST',
            '/v1/asks',
            body: $body,
            idempotencyKey: Check::idempotencyKey($idempotencyKey),
        );

        $created = $answer->newAsk($sent, $answer->isReplayed($idempotencyKey));
        if (! $sent->showsDetails($answer->body)) {
            throw new DetailsException($answer->status, $answer->header('X-Request-Id'), $this->takeBack($created));
        }

        return $created;
    }

    /** One ask, with its answer once there is one. */
    public function get(string $askId): Ask
    {
        return $this->http->call('GET', self::path($askId))->ask($askId);
    }

    /**
     * One page of asks. Give the page's `next_cursor` as `cursor` for the next one.
     *
     * @param  array<string, mixed>  $filters  `ref`, `status`, `channel_id`, `limit` and `cursor`.
     * @return Page<Ask>
     */
    public function list(array $filters = []): Page
    {
        return $this->http->call('GET', '/v1/asks', query: $filters)->page(Ask::class);
    }

    /** Cancels an ask that is still pending. One that is already answered is an error; its `$problem->ask` says how. */
    public function cancel(string $askId): Ask
    {
        return $this->http->call('DELETE', self::path($askId))->ask($askId);
    }

    /**
     * One wait call: returns as soon as the ask is no longer pending, and after about 20 seconds in any case.
     *
     * While the ask is pending, `$retry_after_s` says when to call again. `waitForAnswer` does all of this.
     */
    public function wait(string $askId): Ask
    {
        return $this->waitOnce($askId, Wait::CALL_S);
    }

    /**
     * Waits until the ask is answered, expired or cancelled, or until the time is up. When it is, the ask is read once
     * more, which may take up to 10 seconds.
     *
     * @param  Ask|string  $ask  The ask or its ID.
     * @param  float  $timeout  The time limit of the whole wait, in seconds.
     */
    public function waitForAnswer(Ask|string $ask, float $timeout = 600.0): WaitResult
    {
        Check::seconds('timeout', $timeout);
        if ($ask instanceof Ask && $ask->status !== 'pending') {
            return new WaitResult($ask, $ask->status);
        }

        return $this->untilAnswered($ask instanceof Ask ? $ask->id : $ask, $timeout, false);
    }

    /**
     * Sends an ask and waits for its answer: `create`, then `waitForAnswer`.
     *
     * Look at the result with `approved()`, or with `approvedFor()` when the ask has `details`: `if ($result)` alone is
     * always true.
     *
     * With an idempotency key that was used before, this is the earlier ask, and its answer counts again.
     *
     * When the wait fails with an error, the ask may still be open, and people can still answer it. To keep its ID for
     * that case, call `create` and then `waitForAnswer`.
     *
     * @param  array<string, mixed>  $ask  As for `create`.
     * @param  float  $timeout  The time limit of the wait, in seconds, as for `waitForAnswer`. It starts once the ask was sent.
     * @param  string|null  $idempotencyKey  As for `create`. Give it by its name: `idempotencyKey:`.
     */
    public function createAndWait(array $ask, float $timeout = 600.0, ?string $idempotencyKey = null): WaitResult
    {
        Check::seconds('timeout', $timeout);
        $created = $this->create($ask, $idempotencyKey);
        if ($created->status !== 'pending') {
            return new WaitResult($created, $created->status, $created->replayed);
        }

        return $this->untilAnswered($created->id, $timeout, $created->replayed);
    }

    /**
     * @param  array<array-key, mixed>  $ask
     * @return array<array-key, mixed>
     */
    private static function withLists(array $ask): array
    {
        $ask = Json::withLists($ask, 'tags', 'questions');
        if (is_array($ask['questions'] ?? null)) {
            $ask['questions'] = array_map(
                static fn(mixed $question): mixed => is_array($question) ? Json::withLists($question, 'options') : $question,
                $ask['questions'],
            );
        }

        return $ask;
    }

    /** Cancels a pending ask that nobody may say yes to, and returns it as it is then. It never throws. */
    private function takeBack(Ask $ask): Ask
    {
        if ($ask->status !== 'pending') {
            return $ask;
        }
        try {
            $after = $this->http->call('DELETE', self::path($ask->id), within: self::TAKE_BACK_S)->ask($ask->id);
        } catch (BeepyException $error) {
            // Too late: the problem says how the ask ended.
            $after = $error instanceof ApiException && $error->status === 409 ? $error->problem?->ask : null;
        }

        return $after !== null && $after->status !== '' && strcasecmp($after->id, $ask->id) === 0 ? $after : $ask;
    }

    private function untilAnswered(string $askId, float $timeout, bool $replayed): WaitResult
    {
        $wait = new Wait(
            $this->http->clock,
            fn(float $limit): Ask => $this->waitOnce($askId, $limit),
            fn(float $limit): Ask => $this->readOnce($askId, $limit),
        );

        return $wait->untilAnswered($timeout, $replayed);
    }

    private function waitOnce(string $askId, float $timeout): Ask
    {
        return $this->http->call('GET', self::path($askId) . '/wait', onlyOnce: true, timeout: $timeout)->waitedAsk($askId);
    }

    private function readOnce(string $askId, float $timeout): Ask
    {
        $timeout = min($timeout, $this->http->timeout);

        return $this->http->call('GET', self::path($askId), onlyOnce: true, timeout: $timeout)->ask($askId);
    }

    /** @return non-empty-string */
    private static function path(string $askId): string
    {
        return '/v1/asks/' . Check::segment('askId', $askId);
    }
}
