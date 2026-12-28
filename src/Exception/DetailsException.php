<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Exception;

use Beepy\Model\Ask;

/**
 * The ask was made, but Beepy does not show the `details` that were sent: they are missing, as from an API that does not
 * know them yet, or not the same. A yes to it would be a yes to something else, so the SDK has canceled it. The
 * `$errorCode` is `details_not_shown`.
 */
final class DetailsException extends ApiException
{
    /** @internal */
    public function __construct(
        int $status,
        ?string $request_id,
        /** The ask after the cancel. When it is still `pending`, the cancel failed and it may be open in Beepy. */
        public readonly Ask $ask,
    ) {
        parent::__construct($status, 'details_not_shown', null, $request_id);
    }
}
