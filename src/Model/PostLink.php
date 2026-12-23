<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A link of a post. */
final readonly class PostLink implements FromFields
{
    /** Where it leads. */
    public string $url;

    /** The host name in `$url`. */
    public string $host;

    /** The text to show. */
    public ?string $label;

    /** `link` or `attachment`. */
    public string $kind;

    /** The name to show for an attachment. It is not a path. */
    public ?string $file_name;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->url = $from->text('url');
        $this->host = $from->text('host');
        $this->label = $from->textOrNull('label');
        $this->kind = $from->text('kind');
        $this->file_name = $from->textOrNull('file_name');
    }
}
