<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ConfigException;

/**
 * The API address. The key goes to its host, so everything two programs could read in two ways is refused.
 *
 * @internal
 */
final readonly class Address
{
    private const string URL = '~^(https?)://([a-z0-9._-]+|\[[0-9a-f:.]+\])(?::([0-9]{1,5}))?(/[^?#\\\\]*)?$~iD';

    private const array THIS_COMPUTER = ['127.0.0.1', 'localhost', '[::1]'];

    /** The address without slashes at its end. */
    public string $url;

    /** Only the scheme and the host, with the port. */
    public string $origin;

    public bool $isThisComputer;

    public function __construct(#[\SensitiveParameter] string $url)
    {
        $isUrl = preg_match('/[^\x21-\x7e]/', $url) === 0 && preg_match(self::URL, $url, $parts) === 1;
        $port = $isUrl && ($parts[3] ?? '') !== '' ? (int) $parts[3] : null;
        if (! $isUrl || $port === 0 || $port > 65535) {
            throw new ConfigException('baseUrl must be a URL such as https://api.beepy.io, without user name, password, query or fragment');
        }
        $scheme = strtolower($parts[1]);
        $host = strtolower($parts[2]);
        $this->isThisComputer = in_array($host, self::THIS_COMPUTER, true);
        if ($scheme === 'http' && ! $this->isThisComputer) {
            throw new ConfigException('baseUrl must use https; plain http is only for 127.0.0.1, localhost and [::1]');
        }
        $this->url = rtrim($url, '/');
        $this->origin = "{$scheme}://{$host}" . ($port === null ? '' : ":{$port}");
    }
}
