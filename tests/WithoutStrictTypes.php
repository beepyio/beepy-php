<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\WaitResult;

/**
 * Calls as most programs make them: this file has no `declare(strict_types=1)`, so PHP turns a number into a text where
 * a text is expected, and says nothing.
 */
final class WithoutStrictTypes
{
    /** @param  array<string, mixed>  $ask */
    public static function createAndWait(Beepy $beepy, array $ask, int $seconds): WaitResult
    {
        return $beepy->asks()->createAndWait($ask, $seconds);
    }
}
