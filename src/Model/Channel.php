<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A channel. */
final readonly class Channel implements FromFields
{
    /** Names the channel in every call. */
    public string $id;

    /** The channel code: a number for people, for example in a support request. It grants nothing. */
    public string $code;

    /** How it takes posts, such as `api`. */
    public string $type;

    /** Who gets its posts: `only_me`, `team`, or `custom` for chosen people. */
    public string $recipients;

    /** Its name. */
    public string $name;

    /** What it is for. */
    public ?string $description;

    /** Null when it is not paused. */
    public ?Pause $paused;

    /** When it was made. */
    public string $created_at;

    /** @var array<string, mixed> Fields the API sent that this release does not know. */
    public array $extra;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->code = $from->text('code');
        $this->type = $from->text('type');
        $this->recipients = $from->text('recipients');
        $this->name = $from->text('name');
        $this->description = $from->textOrNull('description');
        $this->paused = $from->objectOrNull('paused', Pause::class);
        $this->created_at = $from->text('created_at');
        $this->extra = $from->extra();
    }
}
