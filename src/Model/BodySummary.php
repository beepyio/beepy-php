<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** What the body of a post is, without its content. */
final readonly class BodySummary implements FromFields
{
    /** The body type, such as `json` or `log`. */
    public string $type;

    /** For `json` and `form`: how many fields. 500 stands for 500 or more. */
    public ?int $keys;

    /** For text of any kind: how many lines. */
    public ?int $lines;

    /** For `csv` and `ndjson`: how many records. */
    public ?int $rows;

    /** The size of the body. */
    public int $bytes;

    /** True when the body is not what its type says. */
    public ?bool $invalid;

    /** For `code`: its language. */
    public ?string $language;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->type = $from->text('type');
        $this->keys = $from->numberOrNull('keys');
        $this->lines = $from->numberOrNull('lines');
        $this->rows = $from->numberOrNull('rows');
        $this->bytes = $from->number('bytes');
        $this->invalid = $from->flagOrNull('invalid');
        $this->language = $from->textOrNull('language');
    }
}
