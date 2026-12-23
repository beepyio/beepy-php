<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

/**
 * Time as it goes by. A change of the computer's clock does not move it.
 *
 * @internal
 */
final class SystemClock implements Clock
{
    public function now(): float
    {
        return hrtime(true) / 1e9;
    }

    public function sleep(float $seconds): void
    {
        // A signal with a handler ends usleep() early, so it goes on until the time is up.
        $end = $this->now() + $seconds;
        while (($left = $end - $this->now()) > 0) {
            usleep((int) ceil($left * 1e6));
        }
    }
}
