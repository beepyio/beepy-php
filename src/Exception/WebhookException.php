<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Exception;

/** A webhook event did not pass the check: trust nothing in it, and answer the request with a `400`. */
final class WebhookException extends \RuntimeException implements BeepyException
{
    /** @internal */
    public function __construct(
        /**
         * `missing_header`, `bad_timestamp`, `timestamp_out_of_tolerance`, `no_matching_signature`, `bad_payload`, or
         * `bad_secret`, which is thrown when the `Webhook` is made.
         */
        public readonly string $reason,
    ) {
        parent::__construct("the webhook check failed: {$reason}");
    }
}
