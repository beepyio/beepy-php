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
        /**
         * True when an earlier call with the same idempotency key created the ask. Always false without a key of your
         * own. With one, a call that needed a second try may read as true although it was the first call.
         */
        public bool $replayed = false,
    ) {}
}
