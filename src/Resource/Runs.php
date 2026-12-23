<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Resource;

use Beepy\Internal\Check;
use Beepy\Internal\Http;
use Beepy\Internal\Json;
use Beepy\Model\Run;

/** Runs: jobs that report their progress. */
final readonly class Runs
{
    /** @internal */
    public function __construct(private Http $http) {}

    /**
     * Starts a run, or finds the one that is running already with the same `run_key`; then `$replayed` is true.
     *
     * The keys of `$run` go to the API as you type them: `run_key` and `title` are required; `channel_id`, `text`, `url`,
     * `priority`, `step_count` and `step_label` are optional.
     *
     * @param  array<string, mixed>  $run
     * @param  string|null  $idempotencyKey  The same key starts the same run only once.
     */
    public function start(array $run, ?string $idempotencyKey = null): Run
    {
        $answer = $this->http->call(
            'POST',
            '/v1/runs',
            body: Json::write((object) $run),
            idempotencyKey: Check::idempotencyKey($idempotencyKey),
        );

        return $answer->written(Run::class, $answer->status === 200 || $answer->isReplayed($idempotencyKey));
    }

    /**
     * One run.
     *
     * @param  string  $run  The run's ID or its `run_key`.
     */
    public function get(string $run): Run
    {
        return $this->http->call('GET', self::path($run))->read(Run::class);
    }

    /**
     * Reports progress.
     *
     * The keys of `$update` go to the API as you type them: `step_index`, `step_count`, `step_label`, `text` and
     * `progress`, from 0 to 100. All are optional.
     *
     * @param  string  $run  The run's ID or its `run_key`.
     * @param  array<string, mixed>  $update
     */
    public function update(string $run, array $update): void
    {
        $this->http->call('PATCH', self::path($run), body: Json::write((object) $update))->mustBe(202);
    }

    /**
     * Says that the job is still alive, with nothing new to report.
     *
     * @param  string  $run  The run's ID or its `run_key`.
     */
    public function heartbeat(string $run): void
    {
        $this->http->call('PATCH', self::path($run), body: '{}')->mustBe(202);
    }

    /**
     * Ends a run.
     *
     * The keys of `$end` go to the API as you type them: `result` is required and is `succeeded`, `failed` or `cancelled`;
     * `text`, `url`, `body`, `body_type` and `language` are optional.
     *
     * @param  string  $run  The run's ID or its `run_key`.
     * @param  array<string, mixed>  $end
     * @param  string|null  $idempotencyKey  The same key ends the run only once.
     */
    public function end(string $run, array $end, ?string $idempotencyKey = null): Run
    {
        $answer = $this->http->call(
            'POST',
            self::path($run) . '/end',
            body: Json::write((object) $end),
            idempotencyKey: Check::idempotencyKey($idempotencyKey),
        );

        return $answer->written(Run::class, $answer->isReplayed($idempotencyKey));
    }

    /** @return non-empty-string */
    private static function path(string $run): string
    {
        return '/v1/runs/' . Check::segment('run', $run);
    }
}
