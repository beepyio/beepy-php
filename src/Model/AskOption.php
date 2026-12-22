<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** An option of a question. */
final readonly class AskOption implements FromFields
{
    /** What an answer names. */
    public string $key;

    /** What people see. */
    public string $label;

    /** A line that explains it. */
    public ?string $description;

    /** True for the option the sender suggests. */
    public ?bool $recommended;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->key = $from->text('key');
        $this->label = $from->text('label');
        $this->description = $from->textOrNull('description');
        $this->recommended = $from->flagOrNull('recommended');
    }
}
