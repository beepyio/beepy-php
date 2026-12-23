<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

/** What a crash report could hold. */
final class Printed
{
    /** The error, its public properties, and every argument in its trace down to the test. */
    public static function error(\Throwable $error): string
    {
        $frames = [];
        foreach ($error->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', __NAMESPACE__)) {
                break; // from here on it is the test and its runner
            }
            $frames[] = $frame;
        }

        return $error->getMessage() . print_r(get_object_vars($error), true) . print_r($frames, true);
    }
}
