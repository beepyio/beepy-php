<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Exception\NetworkException;
use Beepy\Model\Ask;
use Beepy\WaitResult;

/**
 * Waits until an ask is answered, over as many calls as it takes.
 *
 * @internal
 */
final readonly class Wait
{
    /** The time limit of one wait call. The API holds it for up to 20 seconds. */
    public const float CALL_S = 35.0;

    /** The time limit of the read after the last wait call, so that a wait ends soon after its time is up. */
    private const float LAST_READ_S = 10.0;

    private const int PAUSE_S = 1;

    private const int BUSY_PAUSE_S = 5;

    /**
     * @param  \Closure(float): Ask  $wait  One wait call with its time limit.
     * @param  \Closure(float): Ask  $get  One read with its time limit. It decides when the time is up.
     */
    public function __construct(private Clock $clock, private \Closure $wait, private \Closure $get) {}

    public function untilAnswered(float $timeout, bool $replayed): WaitResult
    {
        $deadline = $this->clock->now() + $timeout;
        while (($left = $deadline - $this->clock->now()) > 0) {
            try {
                $ask = ($this->wait)(min(self::CALL_S, $left));
                if ($ask->status !== 'pending') {
                    return new WaitResult($ask, $ask->status, $replayed);
                }
                $pause = max(self::PAUSE_S, $ask->retry_after_s ?? 0);
            } catch (ApiException|NetworkException $error) {
                if (! self::isBusy($error)) {
                    throw $error;
                }
                $pause = self::BUSY_PAUSE_S;
            }
            $this->clock->sleep(max(0.0, min((float) $pause, $deadline - $this->clock->now())));
        }
        $ask = ($this->get)(self::LAST_READ_S);

        return new WaitResult($ask, $ask->status === 'pending' ? 'open' : $ask->status, $replayed);
    }

    /** Whether the ask may still get its answer although this call failed. */
    private static function isBusy(ApiException|NetworkException $error): bool
    {
        return $error instanceof NetworkException
            ? $error->reason !== 'redirect'
            : $error->status === 429 || $error->status >= 500;
    }
}
