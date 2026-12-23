<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Exception;

/** A bad option or argument. It is thrown before any request is sent. */
final class ConfigException extends \InvalidArgumentException implements BeepyException {}
