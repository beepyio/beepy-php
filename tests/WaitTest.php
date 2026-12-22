<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Exception\NetworkException;
use Beepy\Internal\Answer;
use Beepy\Internal\Clock;
use Beepy\Internal\Wait;
use Beepy\Model\Ask;
use PHPUnit\Framework\TestCase;

/** The time limit of each call in a wait, which nobody outside can see. */
final class WaitTest extends TestCase
{
    public function test_a_wait_call_never_gets_more_time_than_the_wait_has_left(): void
    {
        $clock = new class implements Clock {
            public float $time = 100;

            public function now(): float
            {
                return $this->time;
            }

            public function sleep(float $seconds): void
            {
                $this->time += $seconds;
            }
        };
        $limits = [];
        $ask = (new Answer(200, [], '{"status": "pending", "retry_after_s": 2}'))->read(Ask::class);
        $wait = new Wait($clock, function (float $limit) use (&$limits, $clock, $ask): Ask {
            $limits[] = $limit;
            $clock->time += min($limit, 20);

            return $limit > 30 ? $ask : throw new NetworkException('https://api.beepy.io', 'timeout');
        }, function (float $limit) use (&$limits, $ask): Ask {
            $limits[] = $limit;

            return $ask;
        });

        self::assertSame('open', $wait->untilAnswered(60, false)->end);
        self::assertSame([35.0, 35.0, 16.0, 10.0], $limits); // the last one is the read when the time is up
        self::assertSame(160.0, $clock->time);
    }
}
