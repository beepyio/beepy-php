<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

/**
 * A field came with another JSON type than the API promises.
 *
 * @internal
 */
final class WrongType extends \Exception {}
