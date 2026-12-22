<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A channel a key can send to now. */
final readonly class KeyReachedChannel implements FromFields
{
    /** Names the channel. */
    public string $id;

    /** Its name. */
    public string $name;

    /** Who gets its posts: `only_me`, `team`, or `custom` for chosen people. */
    public string $recipients;

    /** True for the channel that gets a post without a `channel_id`. */
    public bool $default;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->name = $from->text('name');
        $this->recipients = $from->text('recipients');
        $this->default = $from->flag('default');
    }
}
