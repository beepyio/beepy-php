<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A question of an ask. */
final readonly class AskQuestion implements FromFields
{
    /** What an answer names. */
    public string $key;

    /** With one question, the title of the ask may be the question. */
    public ?string $text;

    /** @var list<AskOption>|null Two to four, or none when only a text may be the answer. */
    public ?array $options;

    /** True when several options may be chosen. */
    public ?bool $multi;

    /** True when a free text may be the answer. */
    public ?bool $allow_text;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->key = $from->text('key');
        $this->text = $from->textOrNull('text');
        $this->options = $from->objectsOrNull('options', AskOption::class);
        $this->multi = $from->flagOrNull('multi');
        $this->allow_text = $from->flagOrNull('allow_text');
    }
}
