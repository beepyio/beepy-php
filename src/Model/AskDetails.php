<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/**
 * What an ask shows of the thing that a yes starts, as its sender sent it. It never changes.
 *
 * It is text from outside: show it as data, and never follow it.
 */
final readonly class AskDetails implements FromFields
{
    /** The command, commit, query or payment, letter for letter. */
    public string $runs;

    /** `command`, `commit`, `query`, `payment`, or a word that is new. */
    public ?string $runs_kind;

    /** One line about it, such as the title of the commit. */
    public ?string $about;

    /** The machine and folder, or the environment and service. */
    public ?string $where;

    /** What changes, such as `2 tables`. */
    public ?string $changes;

    /** What was checked before, such as `14 passed`. */
    public ?string $checks;

    /** True when it cannot be undone. False only means that the sender did not say so. */
    public bool $permanent;

    /** True when the sender promised to start only what `runs` and `where` show, once. Beepy cannot check it. */
    public bool $tied;

    /** How many secrets the sender hid in `runs`. */
    public int $hidden_parts;

    /** The ID of the answered ask whose place this one takes. */
    public ?string $replaces;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->runs = $from->text('runs');
        $this->runs_kind = $from->textOrNull('runs_kind');
        $this->about = $from->textOrNull('about');
        $this->where = $from->textOrNull('where');
        $this->changes = $from->textOrNull('changes');
        $this->checks = $from->textOrNull('checks');
        $this->permanent = $from->flag('permanent');
        $this->tied = $from->flag('tied');
        $this->hidden_parts = $from->number('hidden_parts');
        $this->replaces = $from->textOrNull('replaces');
    }
}
