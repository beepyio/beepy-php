<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** The post a call created or updated. */
final readonly class PostWriteResult implements FromFields
{
    /** Names the post. */
    public string $id;

    /** Null for the server key of a Connect app. */
    public ?string $channel_id;

    /** The connection it was sent through, if any. */
    public ?string $connection_id;

    /** True when it was sent through a test connection. */
    public ?bool $is_test;

    /** True when a test key sent it: nobody got it. */
    public ?bool $dry_run;

    /** Who sent it. */
    public Sender $sender;

    /** The first line. */
    public string $title;

    /** The text under the title. */
    public ?string $text;

    /** How loud it is: `low`, `normal` or `urgent`. */
    public string $priority;

    /** The post link. */
    public ?string $url;

    /** @var list<PostLink> More links, after `$url`. */
    public array $links;

    /** A label of your own, such as `deploy.finished`. */
    public ?string $event;

    /** @var list<string> Short labels to filter by. */
    public array $tags;

    /** What it means: `neutral`, `info`, `success`, `warning` or `error`. It never changes the delivery. */
    public string $tone;

    /** A post with the same key updates this one while it is open. */
    public ?string $collapse_key;

    /** Grows with every update. */
    public int $revision;

    /** What the body is, without its content. Null when there is none. */
    public ?BodySummary $body_summary;

    /** `open` or `resolved`. */
    public string $status;

    /** When it was resolved. */
    public ?string $resolved_at;

    /** Who resolved it: a key, a person, or the system. */
    public ?Sender $resolved_by;

    /** The ask this post shows, if any. */
    public ?string $ask_id;

    /** The run this post shows, if any. */
    public ?string $run_id;

    /** Until when the push may still be delivered. */
    public string $expires_at;

    /** When it was sent. */
    public string $created_at;

    /** When it last changed. */
    public string $updated_at;

    /** `created`, `updated`, `unchanged` or `duplicate`. */
    public string $outcome;

    /** The priority it was sent with. For a Connect app that is `normal` while the person has not allowed `urgent`. */
    public ?string $priority_applied;

    /** @var list<IgnoredTag> The tags that were left out. */
    public array $ignored_tags;

    /** @var array<string, mixed> Fields the API sent that this release does not know. */
    public array $extra;

    /** @internal */
    public function __construct(
        Fields $from,
        /**
         * True when this is the stored answer of an earlier call with the same idempotency key. Always false without a
         * key of your own. With one, a call that needed a second try may read as true although it was the first call.
         */
        public bool $replayed = false,
    ) {
        $this->id = $from->text('id');
        $this->channel_id = $from->textOrNull('channel_id');
        $this->connection_id = $from->textOrNull('connection_id');
        $this->is_test = $from->flagOrNull('is_test');
        $this->dry_run = $from->flagOrNull('dry_run');
        $this->sender = $from->object('sender', Sender::class);
        $this->title = $from->text('title');
        $this->text = $from->textOrNull('text');
        $this->priority = $from->text('priority');
        $this->url = $from->textOrNull('url');
        $this->links = $from->objects('links', PostLink::class);
        $this->event = $from->textOrNull('event');
        $this->tags = $from->texts('tags');
        $this->tone = $from->text('tone');
        $this->collapse_key = $from->textOrNull('collapse_key');
        $this->revision = $from->number('revision');
        $this->body_summary = $from->objectOrNull('body_summary', BodySummary::class);
        $this->status = $from->text('status');
        $this->resolved_at = $from->textOrNull('resolved_at');
        $this->resolved_by = $from->objectOrNull('resolved_by', Sender::class);
        $this->ask_id = $from->textOrNull('ask_id');
        $this->run_id = $from->textOrNull('run_id');
        $this->expires_at = $from->text('expires_at');
        $this->created_at = $from->text('created_at');
        $this->updated_at = $from->text('updated_at');
        $this->outcome = $from->text('outcome');
        $this->priority_applied = $from->textOrNull('priority_applied');
        $this->ignored_tags = $from->objects('ignored_tags', IgnoredTag::class);
        $this->extra = $from->extra();
    }
}
