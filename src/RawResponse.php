<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy;

/** The answer to `request`. */
final readonly class RawResponse
{
    /** @internal */
    public function __construct(
        /** The HTTP status. */
        public int $status,
        /** @var array<string, string> By name, in lower case. One that came more than once is one text, with commas. */
        public array $headers,
        /** What the body holds, with arrays in the place of objects; null when there is no body. */
        public mixed $json,
    ) {}
}
