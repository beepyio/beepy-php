<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The answer to one question: the keys of the chosen options, or a text. */
final readonly class AnswerValue implements FromFields
{
    /** @var list<string>|null */
    public ?array $options;

    public ?string $text;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->options = $from->textsOrNull('options');
        $this->text = $from->textOrNull('text');
    }
}
