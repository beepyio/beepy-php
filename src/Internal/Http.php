<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Exception\BeepyException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\NetworkException;

/**
 * Makes the calls of one client: the headers, the retries and the errors.
 *
 * @internal
 */
final class Http
{
    /** The tries of a call that the SDK makes by itself. */
    private const int OWN_TRIES = 3;

    /** A test puts its own in the place of these two. */
    public Clock $clock;

    public Network $network;

    /** @param (\Closure(BeepyException, float, int): mixed)|null $onRetry */
    public function __construct(
        Network $network,
        private readonly string $userAgent,
        public readonly float $timeout,
        private readonly int $maxTries,
        private readonly ?\Closure $onRetry,
    ) {
        $this->network = $network;
        $this->clock = new SystemClock();
    }

    /**
     * The `2xx` answer of a call, tried again where that can help.
     *
     * @param  non-empty-string  $method
     * @param  non-empty-string  $path
     * @param  array<array-key, mixed>  $query
     * @param  non-empty-string|null  $body  JSON.
     * @param  bool  $keyGoneIsDone  A refused key on a later try means that an earlier one did the work.
     * @param  float|null  $timeout  Used instead of the client's.
     * @param  float|null  $within  For a call that the SDK makes by itself: the seconds for all its tries and the waits
     *                              between them. It is tried three times whatever the client says, and `onRetry` does not
     *                              hear of it.
     */
    public function call(
        string $method,
        string $path,
        array $query = [],
        ?string $body = null,
        ?string $idempotencyKey = null,
        bool $keyGoneIsDone = false,
        bool $onlyOnce = false,
        ?float $timeout = null,
        ?float $within = null,
    ): Answer {
        $target = $path . self::queryText($query);
        $headers = ["User-Agent: {$this->userAgent}"];
        if ($idempotencyKey !== null) {
            $headers[] = "Idempotency-Key: {$idempotencyKey}";
        }
        $maxTries = match (true) {
            $within !== null => self::OWN_TRIES,
            $onlyOnce => 1,
            default => $this->maxTries,
        };
        $timeout ??= $this->timeout;
        $deadline = $within === null ? null : $this->clock->now() + $within;

        for ($try = 1; ; $try++) {
            try {
                $limit = $deadline === null ? $timeout : min($timeout, $deadline - $this->clock->now());
                $answer = $this->network->exchange($method, $target, $headers, $body, $limit);
                if ($answer->status >= 200 && $answer->status < 300) {
                    return $answer;
                }
                $error = $answer->error();
                if ($keyGoneIsDone && $try > 1 && $error->status === 401 && $error->errorCode === 'invalid_api_key') {
                    return $answer;
                }
            } catch (NetworkException $error) {
                // Looked at below, like an error of the API.
            }
            $this->pauseOrThrow($error, $try, $maxTries, $deadline);
        }
    }

    private function pauseOrThrow(ApiException|NetworkException $error, int $try, int $maxTries, ?float $deadline): void
    {
        $wait = Retry::waitBefore($try + 1, $error);
        if ($try >= $maxTries || $wait > Retry::LONGEST_WAIT_S || ! Retry::canHelp($error)) {
            throw $error;
        }
        if ($deadline !== null && $wait >= $deadline - $this->clock->now()) {
            throw $error; // no time is left for another try
        }
        if ($this->onRetry !== null && $deadline === null) {
            ($this->onRetry)($error, $wait, $try + 1);
        }
        $this->clock->sleep($wait);
    }

    /**
     * A list is sent as its name repeated, and null is not sent.
     *
     * @param  array<array-key, mixed>  $query
     */
    private static function queryText(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if ($item !== null) {
                    $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode(self::queryValue((string) $name, $item));
                }
            }
        }

        return $pairs === [] ? '' : '?' . implode('&', $pairs);
    }

    private static function queryValue(string $name, mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_string($value), is_int($value), is_float($value) => (string) $value,
            default => throw new ConfigException("{$name} must be a text, a number, true or false, or a list of these"),
        };
    }
}
