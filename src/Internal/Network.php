<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Exception\NetworkException;

/**
 * The way to the API and back.
 *
 * @internal
 */
interface Network
{
    /**
     * Sends one request and returns its answer, whatever the status.
     *
     * @param  non-empty-string  $method
     * @param  non-empty-string  $target  The path and the query.
     * @param  list<string>  $headers
     * @param  non-empty-string|null  $body
     * @param  float  $timeout  Seconds for the whole exchange: connecting, sending and reading.
     *
     * @throws NetworkException
     * @throws ApiException When the body is too large to be an answer of the API, or packed.
     */
    public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer;
}
