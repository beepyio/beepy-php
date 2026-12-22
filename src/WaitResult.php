<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy;

use Beepy\Model\Ask;

/** How the wait for an answer ended. */
final readonly class WaitResult
{
    /** @internal */
    public function __construct(
        /** The ask as it was when the wait ended. */
        public Ask $ask,
        /** `answered`, `expired`, `cancelled`, or `open` when the time ran out first. A status that is new is kept. */
        public string $end,
        /** True when the ask was there already: it was created by an earlier call with the same idempotency key. */
        public bool $replayed = false,
    ) {}
}
