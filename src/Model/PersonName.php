<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The name of a person. */
final readonly class PersonName implements FromFields
{
    /** Names the person. */
    public ?string $user_id;

    /** The first name. */
    public string $first_name;

    /** The last name. */
    public string $last_name;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->user_id = $from->textOrNull('user_id');
        $this->first_name = $from->text('first_name');
        $this->last_name = $from->text('last_name');
    }
}
