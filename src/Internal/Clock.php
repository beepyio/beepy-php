<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

/**
 * The time and the pauses between tries.
 *
 * @internal
 */
interface Clock
{
    /** Seconds since a fixed moment, with parts of one. */
    public function now(): float;

    public function sleep(float $seconds): void;
}
