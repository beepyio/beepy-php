<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Resource;

use Beepy\Internal\Check;
use Beepy\Internal\Http;
use Beepy\Model\Run;

/** Runs: jobs that report their progress. */
final readonly class Runs
{
    /** @internal */
    public function __construct(private Http $http) {}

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
     * Says that the job is still alive, with nothing new to report.
     *
     * @param  string  $run  The run's ID or its `run_key`.
     */
    public function heartbeat(string $run): void
    {
        $this->http->call('PATCH', self::path($run), body: '{}')->mustBe(202);
    }

    /** @return non-empty-string */
    private static function path(string $run): string
    {
        return '/v1/runs/' . Check::segment('run', $run);
    }
}
