<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

/**
 * An object that is made from the fields the API sent.
 *
 * @internal
 */
interface FromFields
{
    public function __construct(Fields $from);
}
