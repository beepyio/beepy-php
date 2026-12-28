<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Exception;

use Beepy\Model\Problem;

/** The API answered with an error. Tell errors apart by `$errorCode`; `getCode()` gives the HTTP status. */
class ApiException extends \RuntimeException implements BeepyException
{
    /** @internal */
    public function __construct(
        /** The HTTP status. */
        public readonly int $status,
        /** The code of the problem, or `http_<status>` when the answer had none. */
        public readonly string $errorCode,
        /** Everything the API said about the error; null when it sent no problem. */
        public readonly ?Problem $problem = null,
        /** Names this request when you contact support. */
        public readonly ?string $request_id = null,
        /** The seconds the API asks you to wait before another try. */
        public readonly ?int $retry_after_s = null,
    ) {
        parent::__construct($errorCode, $status);
    }
}

// @php-cs-fixer-ignore final_class - DetailsException is one too, so that code which catches this one catches both
