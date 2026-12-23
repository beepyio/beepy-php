<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** How much of a limit is used. */
final readonly class UsageLine implements FromFields
{
    /** Which limit it is, such as `posts_month`. */
    public string $limit_key;

    /** Null when there is no limit. */
    public ?int $limit;

    /** How much is used. */
    public int $used;

    /** When it starts again at 0. */
    public ?string $resets_at;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->limit_key = $from->text('limit_key');
        $this->limit = $from->numberOrNull('limit');
        $this->used = $from->number('used');
        $this->resets_at = $from->textOrNull('resets_at');
    }
}
