<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Testing;

/** One call that your code made on the fake. */
final readonly class SentRequest
{
    /** @internal */
    public function __construct(
        /** `POST`, `PATCH` or `DELETE`. */
        public string $method,
        /** The path as it was sent, percent-encoded. */
        public string $path,
        /** The body as it was sent, with arrays in the place of objects. Null when there was none. */
        public mixed $json,
        /** The one you gave, or the one the SDK made. Null when the call has none. */
        public ?string $idempotency_key,
    ) {}
}
