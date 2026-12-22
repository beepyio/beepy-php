<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** Who sent a post, or who resolved it. */
final readonly class Sender implements FromFields
{
    /** What kind of sender it is, such as `api_key`. */
    public string $type;

    /** Names the sender. */
    public ?string $id;

    /** As it was when the post was sent. */
    public string $name;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->type = $from->text('type');
        $this->id = $from->textOrNull('id');
        $this->name = $from->text('name');
    }
}
