<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The answer to an ask. */
final readonly class AskAnswer implements FromFields
{
    /** @var array<string, AnswerValue> The answer to each question, by the `key` of the question. */
    public array $answers;

    /** Null for the server key of a Connect app. */
    public ?PersonName $answered_by;

    /** When it was given. */
    public string $answered_at;

    /** `recipient`, or `stand_in` when the stand-in of the channel answered. */
    public ?string $answered_as;

    /** Where the answer was given: `app`, `notification`, `panel`, or `test` for the made-up answer to a test key. */
    public ?string $source;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->answers = $from->objectsByName('answers', AnswerValue::class);
        $this->answered_by = $from->objectOrNull('answered_by', PersonName::class);
        $this->answered_at = $from->text('answered_at');
        $this->answered_as = $from->textOrNull('answered_as');
        $this->source = $from->textOrNull('source');
    }
}
