<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** What is wrong with one field of a request. */
final readonly class FieldError implements FromFields
{
    /** The name of the field, as the API writes it. */
    public string $field;

    public string $code;

    public string $message;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->field = $from->text('field');
        $this->code = $from->text('code');
        $this->message = $from->text('message');
    }
}
