<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A tag the API left out, and why. */
final readonly class IgnoredTag implements FromFields
{
    public ?string $tag;

    public string $reason;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->tag = $from->textOrNull('tag');
        $this->reason = $from->text('reason');
    }
}
