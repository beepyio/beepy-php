<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Exception;

/** No answer came from the API: a time-out, a dropped connection, a refused certificate, a redirect. */
final class NetworkException extends \RuntimeException implements BeepyException
{
    /** @internal */
    public function __construct(
        /** The scheme and host of the API address. */
        public readonly string $url,
        /** `timeout`, `redirect`, or the short message of curl. */
        public readonly string $reason,
    ) {
        parent::__construct("no answer from {$url}: {$reason}");
    }
}
