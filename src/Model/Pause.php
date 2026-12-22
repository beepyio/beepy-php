<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** Why a channel is paused, and until when. */
final readonly class Pause implements FromFields
{
    /** Since when. */
    public string $at;

    /** Such as `owner` or `flood`. */
    public string $reason;

    /** Null when nobody said until when. */
    public ?string $until;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->at = $from->text('at');
        $this->reason = $from->text('reason');
        $this->until = $from->textOrNull('until');
    }
}
