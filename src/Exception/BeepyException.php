<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Exception;

/** Every exception of this package has it, so one `catch` gets them all. */
interface BeepyException extends \Throwable {}
