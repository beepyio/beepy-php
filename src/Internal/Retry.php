<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Exception\NetworkException;

/**
 * When another try can help, and how long to wait before it.
 *
 * @internal
 */
final class Retry
{
    public const int LONGEST_WAIT_S = 10;

    /** Whether the same request may get another answer. */
    public static function canHelp(ApiException|NetworkException $error): bool
    {
        if ($error instanceof NetworkException) {
            return $error->reason !== 'redirect';
        }
        if ($error->status >= 500) {
            return $error->errorCode !== 'feature_paused';
        }
        if ($error->status === 429) {
            return $error->problem === null || $error->errorCode === 'rate_limited';
        }

        return $error->status === 409 && $error->errorCode === 'idempotency_in_progress';
    }

    /** The seconds the API named, else 1 or 2 and up to a quarter more, so that callers do not come back together. */
    public static function waitBefore(int $nextTry, ApiException|NetworkException $error): float
    {
        if ($error instanceof ApiException && $error->retry_after_s !== null) {
            return $error->retry_after_s;
        }

        return ($nextTry === 2 ? 1 : 2) * (1 + random_int(0, 249_999) / 1e6);
    }
}
