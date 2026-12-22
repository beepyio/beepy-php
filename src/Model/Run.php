<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** A run: a job that reports its progress. */
final readonly class Run implements FromFields
{
    public string $id;

    /** The post that shows this run. */
    public string $post_id;

    public string $channel_id;

    /** Your own ID of the run. */
    public string $run_key;

    /** True when a test key started it: nobody got it. */
    public ?bool $dry_run;

    public string $title;

    /** `running`, `succeeded`, `failed`, `cancelled` or `stale`. */
    public string $status;

    /** Grows with every update. */
    public int $seq;

    public ?int $step_index;

    public ?int $step_count;

    public ?string $step_label;

    /** From 0 to 100. */
    public ?int $progress;

    public ?string $result_text;

    public string $started_at;

    public ?string $last_update_at;

    public ?string $ended_at;

    /** @var array<string, mixed> Fields the API sent that this release does not know. */
    public array $extra;

    /** @internal */
    public function __construct(
        Fields $from,
        /**
         * True when `start` found the run running already, or when this is the stored answer of an earlier call with the
         * same idempotency key of your own. With such a key, a call that needed a second try may read as true although
         * it was the first call.
         */
        public bool $replayed = false,
    ) {
        $this->id = $from->text('id');
        $this->post_id = $from->text('post_id');
        $this->channel_id = $from->text('channel_id');
        $this->run_key = $from->text('run_key');
        $this->dry_run = $from->flagOrNull('dry_run');
        $this->title = $from->text('title');
        $this->status = $from->text('status');
        $this->seq = $from->number('seq');
        $this->step_index = $from->numberOrNull('step_index');
        $this->step_count = $from->numberOrNull('step_count');
        $this->step_label = $from->textOrNull('step_label');
        $this->progress = $from->numberOrNull('progress');
        $this->result_text = $from->textOrNull('result_text');
        $this->started_at = $from->text('started_at');
        $this->last_update_at = $from->textOrNull('last_update_at');
        $this->ended_at = $from->textOrNull('ended_at');
        $this->extra = $from->extra();
    }
}
