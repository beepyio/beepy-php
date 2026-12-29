<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy;

use Beepy\Model\Ask;

/**
 * How the wait for an answer ended.
 *
 * Ask it with `approved()`. PHP takes every object as true, so `if ($result)` is true after a Deny as well.
 */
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

    /**
     * Whether somebody chose exactly this one option. Everything else is false: no answer yet, an ask that expired or was
     * cancelled, another option, this one together with another, or a text.
     *
     * The answer of a stand-in counts, and so does the made-up answer to a test key. Look at `answered_as` and `source` of
     * the answer when they must not.
     *
     * @param  string  $question  The `key` of the question.
     * @param  string  $option  The `key` of the option.
     */
    public function approved(string $question = 'confirm', string $option = 'approve'): bool
    {
        return $this->end === 'answered' && $this->ask->approved($question, $option);
    }

    /**
     * Whether `approved()` is true and the ask showed exactly what you are about to start: `runs` and `where`, letter for
     * letter. Every doubt is false: an ask without `details`, a place that only one side names, an ask that a newer one
     * has replaced.
     *
     * Call it right before you start, with what you start then and not with what the ask holds. It does not know whether
     * a yes was used before: start once for each yes.
     *
     * @param  string  $runs  What you are about to start, as you sent it in `details`, with `…` where you hid a secret.
     * @param  string|null  $where  As in `details`. Null when the ask named no place.
     * @param  string  $question  The `key` of the question.
     * @param  string  $option  The `key` of the option.
     */
    public function approvedFor(string $runs, ?string $where = null, string $question = 'confirm', string $option = 'approve'): bool
    {
        return $this->end === 'answered' && $this->ask->approvedFor($runs, $where, $question, $option);
    }
}
