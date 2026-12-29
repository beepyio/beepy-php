<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The newer ask that took the place of an answered one. The old answer does not count for what runs now. */
final readonly class AskChange implements FromFields
{
    /** When the newer ask was made. */
    public string $at;

    /** What the newer ask shows as `runs`. Null when its post was deleted for good. */
    public ?string $now;

    /** The ID of the newer ask. */
    public string $ask_id;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->at = $from->text('at');
        $this->now = $from->textOrNull('now');
        $this->ask_id = $from->text('ask_id');
    }
}
