<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Resource;

use Beepy\Internal\Http;
use Beepy\Model\KeyInfo;

/** The API key of this client. */
final readonly class Key
{
    /** @internal */
    public function __construct(private Http $http) {}

    /** What this key is, what it may do, and how much of its limits is used. */
    public function get(): KeyInfo
    {
        return $this->http->call('GET', '/v1/key')->read(KeyInfo::class);
    }

    /** Revokes this key for good. Every later call with it fails. */
    public function revoke(): void
    {
        $this->http->call('POST', '/v1/key/revoke', keyGoneIsDone: true);
    }
}
