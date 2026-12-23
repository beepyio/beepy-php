<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Kit;

use Beepy\Internal\Clock;

/** The time of the kit. It moves only when the SDK sleeps. */
final class KitClock implements Clock
{
    public function __construct(private readonly string $kitUrl, private float $nowMs) {}

    public function now(): float
    {
        return $this->nowMs / 1000;
    }

    public function sleep(float $seconds): void
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'content' => json_encode(['s' => $seconds], JSON_THROW_ON_ERROR),
            'timeout' => 5,
        ]]);
        $answer = file_get_contents("{$this->kitUrl}/__kit/sleep", false, $context);
        $data = $answer === false ? null : json_decode($answer, true);
        if (! is_array($data) || ! is_numeric($data['now_ms'] ?? null)) {
            throw new \LogicException('the sleep of the kit failed');
        }
        $this->nowMs = (float) $data['now_ms'];
    }
}
