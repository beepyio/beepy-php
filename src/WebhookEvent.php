<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy;

use Beepy\Model\Ask;
use Beepy\Model\Run;

/** A webhook event whose signature is good. */
final readonly class WebhookEvent
{
    /** @internal */
    public function __construct(
        /** The same every time Beepy sends this event again. Skip an event whose ID you have already handled. */
        public string $id,
        /** What happened, such as `ask.answered`. New types may come at any time. */
        public string $type,
        /** When it happened. */
        public string $timestamp,
        /** @var array<string, mixed> What the event is about, as the API sent it, with arrays in the place of objects. */
        public array $data,
        /** The ask in `$data`. Null when there is none, or when it cannot be read in full. */
        public ?Ask $ask = null,
        /** The run in `$data`. Null when there is none, or when it cannot be read in full. */
        public ?Run $run = null,
    ) {}
}
