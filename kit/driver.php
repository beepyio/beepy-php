<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

// The driver of the shared SDK kit: `php kit/driver.php`, started by the kit's runner.

use Beepy\Kit\KitDriver;

require __DIR__ . '/../vendor/autoload.php';

ini_set('display_errors', 'stderr'); // nothing but answers on standard output

exit((new KitDriver((string) getenv('BEEPY_KIT_DIR')))->run(STDIN, STDOUT));
