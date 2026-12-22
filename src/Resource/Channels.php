<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Resource;

use Beepy\Internal\Check;
use Beepy\Internal\Http;
use Beepy\Model\Channel;
use Beepy\Model\Page;

/** The channels this key reaches. */
final readonly class Channels
{
    /** @internal */
    public function __construct(private Http $http) {}

    /**
     * One page of channels. Give the page's `next_cursor` as `cursor` for the next one.
     *
     * @param  array<string, mixed>  $filters  `type`, `limit` and `cursor`.
     * @return Page<Channel>
     */
    public function list(array $filters = []): Page
    {
        return $this->http->call('GET', '/v1/channels', query: $filters)->page(Channel::class);
    }

    /** One channel. */
    public function get(string $channelId): Channel
    {
        return $this->http->call('GET', '/v1/channels/' . Check::segment('channelId', $channelId))->read(Channel::class);
    }
}
