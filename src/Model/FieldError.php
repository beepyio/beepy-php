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

    /** What is wrong, such as `required` or `too_long`. */
    public string $code;

    /** A text for developers. */
    public string $message;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->field = $from->text('field');
        $this->code = $from->text('code');
        $this->message = $from->text('message');
    }
}
