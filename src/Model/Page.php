<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/**
 * One page of a list. Give `$next_cursor` as `cursor` to get the next one.
 *
 * @template T of FromFields
 */
final readonly class Page
{
    /** @var list<T> The entries of this page. */
    public array $data;

    /** Null on the last page. */
    public ?string $next_cursor;

    /** @var array<string, mixed> Fields the API sent that this release does not know. */
    public array $extra;

    /**
     * @internal
     *
     * @param  class-string<T>  $item
     */
    public function __construct(Fields $from, string $item)
    {
        $this->data = $from->objects('data', $item);
        $this->next_cursor = $from->textOrNull('next_cursor');
        $this->extra = $from->extra();
    }
}
