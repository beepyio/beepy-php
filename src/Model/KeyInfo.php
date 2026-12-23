<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** What the API key of this client is and may do. */
final readonly class KeyInfo implements FromFields
{
    /** Names the key. It is not the key itself. */
    public string $id;

    /** `api`, or `connect` for the server key of a Connect app. */
    public string $kind;

    /** `live`, or `test` for a key whose posts nobody gets. */
    public ?string $mode;

    /** Its name. */
    public string $name;

    /** How the key starts. */
    public string $prefix;

    /** How the key ends. */
    public string $last4;

    /** @var list<string> What the key may do. */
    public array $scopes;

    /** Null for the server key of a Connect app. */
    public ?KeyWorkspace $workspace;

    /** Only for the server key of a Connect app. */
    public ?KeyApp $app;

    /** `all`, or `custom` for the channels in `$channels`. */
    public ?string $channel_access;

    /** @var list<KeyChannel>|null The listed channels when the access is `custom`, else null. */
    public ?array $channels;

    /** The channel that gets a post, an ask or a run without a `channel_id`. */
    public ?KeyChannel $default_channel;

    /** @var list<KeyReachedChannel>|null The channels this key can send to now, 200 at most. */
    public ?array $reached_channels;

    /** How many channels this key can send to now. */
    public ?int $reached_count;

    /** The person who made the key. */
    public ?KeyMaker $maker;

    /** Where the key was made. */
    public ?string $origin;

    /** Null when it does not expire. */
    public ?string $expires_at;

    /** How many calls it may make in a minute. */
    public ?int $rate_limit_per_minute;

    /** @var list<UsageLine>|null Its limits, and how much of them is used. */
    public ?array $usage;

    /** @var array<string, mixed> Fields the API sent that this release does not know. */
    public array $extra;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->id = $from->text('id');
        $this->kind = $from->text('kind');
        $this->mode = $from->textOrNull('mode');
        $this->name = $from->text('name');
        $this->prefix = $from->text('prefix');
        $this->last4 = $from->text('last4');
        $this->scopes = $from->texts('scopes');
        $this->workspace = $from->objectOrNull('workspace', KeyWorkspace::class);
        $this->app = $from->objectOrNull('app', KeyApp::class);
        $this->channel_access = $from->textOrNull('channel_access');
        $this->channels = $from->objectsOrNull('channels', KeyChannel::class);
        $this->default_channel = $from->objectOrNull('default_channel', KeyChannel::class);
        $this->reached_channels = $from->objectsOrNull('reached_channels', KeyReachedChannel::class);
        $this->reached_count = $from->numberOrNull('reached_count');
        $this->maker = $from->objectOrNull('maker', KeyMaker::class);
        $this->origin = $from->textOrNull('origin');
        $this->expires_at = $from->textOrNull('expires_at');
        $this->rate_limit_per_minute = $from->numberOrNull('rate_limit_per_minute');
        $this->usage = $from->objectsOrNull('usage', UsageLine::class);
        $this->extra = $from->extra();
    }
}
