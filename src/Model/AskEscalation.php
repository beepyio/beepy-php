<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** How far the escalation of an ask has gone. */
final readonly class AskEscalation implements FromFields
{
    /** `none`, `channel` when the channel was rung again, or `stand_in` when its stand-in got the ask. */
    public string $step;

    /** When the channel was rung again. */
    public ?string $escalated_at;

    /** When the stand-in got the ask. */
    public ?string $stand_in_notified_at;

    /** Why no stand-in got the ask. */
    public ?string $stand_in_skipped_reason;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->step = $from->text('step');
        $this->escalated_at = $from->textOrNull('escalated_at');
        $this->stand_in_notified_at = $from->textOrNull('stand_in_notified_at');
        $this->stand_in_skipped_reason = $from->textOrNull('stand_in_skipped_reason');
    }
}
