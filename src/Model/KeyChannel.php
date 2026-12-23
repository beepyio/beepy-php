<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A channel on the list of a key. */
final readonly class KeyChannel implements FromFields
{
    /** Names the channel. */
    public string $id;

    /** Its name. */
    public string $name;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->name = $from->text('name');
    }
}
