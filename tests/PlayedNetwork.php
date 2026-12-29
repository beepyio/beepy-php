<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Exception\NetworkException;
use Beepy\Internal\Answer;
use Beepy\Internal\Clock;
use Beepy\Internal\Network;

/** A network that gives its answers in their order, and a clock that only it and the pauses move. */
final class PlayedNetwork implements Clock, Network
{
    public float $time = 100;

    /** @var list<string> */
    public array $calls = [];

    /** @var list<float> When the time of each call is up. */
    public array $ends = [];

    /**
     * @param  list<array{int, array<string, mixed>|string}|float>  $answers  A status and a body, or for how many seconds
     *                                                                        nothing comes.
     */
    public function __construct(private array $answers) {}

    public function now(): float
    {
        return $this->time;
    }

    public function sleep(float $seconds): void
    {
        $this->time += $seconds;
    }

    public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer
    {
        $this->calls[] = "{$method} {$target}";
        $this->ends[] = $this->time + $timeout;
        $answer = array_shift($this->answers) ?? throw new \LogicException('one call too many');
        if (is_float($answer)) {
            $this->time += min($answer, $timeout);

            throw new NetworkException('https://api.beepy.io', 'timeout');
        }
        [$status, $json] = $answer;

        return new Answer($status, [['X-Request-Id', 'req_1']], is_string($json) ? $json : json_encode($json, JSON_THROW_ON_ERROR));
    }
}
