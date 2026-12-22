<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The person who made a key. */
final readonly class KeyMaker implements FromFields
{
    /** Names the person. */
    public string $id;

    /** Null when the account is deleted. */
    public ?string $name;

    /** Only for a key that `beepy login` made. */
    public ?string $email;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->name = $from->textOrNull('name');
        $this->email = $from->textOrNull('email');
    }
}
