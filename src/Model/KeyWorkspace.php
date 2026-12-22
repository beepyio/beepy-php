<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The workspace of a key. */
final readonly class KeyWorkspace implements FromFields
{
    public string $id;

    public string $name;

    public ?string $plan_key;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->name = $from->text('name');
        $this->plan_key = $from->textOrNull('plan_key');
    }
}
