<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The app of a key. */
final readonly class KeyApp implements FromFields
{
    /** Names the app. */
    public string $id;

    /** Its name. */
    public string $name;

    /** Such as `live` or `suspended`. */
    public string $status;

    /** `live` or `test`. */
    public string $mode;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->name = $from->text('name');
        $this->status = $from->text('status');
        $this->mode = $from->text('mode');
    }
}
