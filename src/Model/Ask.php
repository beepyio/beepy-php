<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** An ask and, once somebody answered, its answer. */
final readonly class Ask implements FromFields
{
    /** Names the ask. */
    public string $id;

    /** The post that shows this ask. */
    public string $post_id;

    /** Null for the server key of a Connect app. */
    public ?string $channel_id;

    /** The connection it was sent through, if any. */
    public ?string $connection_id;

    /** True when a test key sent it: nobody got it. */
    public ?bool $dry_run;

    /** What it is about, such as `deploy`. */
    public string $kind;

    /** The first line. */
    public string $title;

    /** The text under the title. */
    public ?string $text;

    /** Exactly what a yes starts. Null when the ask was made without. */
    public ?AskDetails $details;

    /** The newer ask that took the place of this one, once it was answered. Then its answer does not count any more. */
    public ?AskChange $changed;

    /** @var list<AskQuestion> One to four questions, answered together. */
    public array $questions;

    /** Your own ID, as you sent it. */
    public ?string $ref;

    /** @var array<string, mixed>|null Your own data, as you sent it. */
    public ?array $metadata;

    /** @var list<string> Short labels to filter by. */
    public array $tags;

    /** What it means: `neutral`, `info`, `success`, `warning` or `error`. */
    public string $tone;

    /** @var list<IgnoredTag>|null The tags that were left out. Only on the ask that `create` returns. */
    public ?array $ignored_tags;

    /** The webhook endpoint that hears about this ask. */
    public ?string $callback_endpoint_id;

    /** `pending`, `answered`, `expired` or `cancelled`. */
    public string $status;

    /** Until when it can be answered. */
    public string $expires_at;

    /** Null until somebody answers. */
    public ?AskAnswer $answer;

    /** When it was canceled. */
    public ?string $cancelled_at;

    /** `sender`, `member`, or `post_deleted`. */
    public ?string $cancelled_by;

    /** How far its escalation has gone. */
    public ?AskEscalation $escalation;

    /** When it was sent. */
    public string $created_at;

    /** While it is pending: the seconds before the next wait call. */
    public ?int $retry_after_s;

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
        $this->post_id = $from->text('post_id');
        $this->channel_id = $from->textOrNull('channel_id');
        $this->connection_id = $from->textOrNull('connection_id');
        $this->dry_run = $from->flagOrNull('dry_run');
        $this->kind = $from->text('kind');
        $this->title = $from->text('title');
        $this->text = $from->textOrNull('text');
        $this->details = $from->wholeOrNull('details', AskDetails::class);
        $this->changed = $from->presentOrNull('changed', AskChange::class);
        $this->questions = $from->objects('questions', AskQuestion::class);
        $this->ref = $from->textOrNull('ref');
        $this->metadata = $from->mapOrNull('metadata');
        $this->tags = $from->texts('tags');
        $this->tone = $from->text('tone');
        $this->ignored_tags = $from->objectsOrNull('ignored_tags', IgnoredTag::class);
        $this->callback_endpoint_id = $from->textOrNull('callback_endpoint_id');
        $this->status = $from->text('status');
        $this->expires_at = $from->text('expires_at');
        $this->answer = $from->objectOrNull('answer', AskAnswer::class);
        $this->cancelled_at = $from->textOrNull('cancelled_at');
        $this->cancelled_by = $from->textOrNull('cancelled_by');
        $this->escalation = $from->objectOrNull('escalation', AskEscalation::class);
        $this->created_at = $from->text('created_at');
        $this->retry_after_s = $from->numberOrNull('retry_after_s');
        $this->extra = $from->extra();
    }

    /**
     * Whether somebody chose exactly this one option. Everything else is false: no answer yet, an ask that expired or was
     * cancelled, another option, this one together with another, or a text.
     *
     * The answer of a stand-in counts, and so does the made-up answer to a test key. Look at `answered_as` and `source` of
     * the answer when they must not.
     *
     * @param  string  $question  The `key` of the question.
     * @param  string  $option  The `key` of the option.
     */
    public function approved(string $question = 'confirm', string $option = 'approve'): bool
    {
        return $this->status === 'answered' && ($this->answer->answers[$question]->options ?? null) === [$option];
    }

    /**
     * Whether `approved()` is true and the ask showed exactly what you are about to start: `runs` and `where`, letter for
     * letter. Every doubt is false: an ask without `details`, a place that only one side names, an ask that a newer one
     * has replaced.
     *
     * Call it right before you start, with what you start then and not with what the ask holds. It does not know whether
     * a yes was used before: start once for each yes.
     *
     * @param  string  $runs  What you are about to start, as you sent it in `details`, with `…` where you hid a secret.
     * @param  string|null  $where  As in `details`. Null when the ask named no place.
     * @param  string  $question  The `key` of the question.
     * @param  string  $option  The `key` of the option.
     */
    public function approvedFor(string $runs, ?string $where = null, string $question = 'confirm', string $option = 'approve'): bool
    {
        return $this->approved($question, $option)
            && $this->changed === null
            && $this->details !== null
            && $runs !== ''
            && $runs === $this->details->runs
            && $where === $this->details->where;
    }
}
