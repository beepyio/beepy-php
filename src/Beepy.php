<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy;

use Beepy\Exception\BeepyException;
use Beepy\Exception\ConfigException;
use Beepy\Internal\Address;
use Beepy\Internal\Check;
use Beepy\Internal\Http;
use Beepy\Internal\Transport;
use Beepy\Resource\Asks;
use Beepy\Resource\Channels;
use Beepy\Resource\Key;
use Beepy\Resource\Posts;
use Beepy\Resource\Runs;

/** The Beepy API with one key. It keeps no connection open. */
final class Beepy
{
    private const string BASE_URL = 'https://api.beepy.io';

    private readonly Address $address;

    private readonly Http $http;

    /**
     * Makes a client.
     *
     * @param  string  $apiKey  An API key from the web dashboard. Keep it out of your code: `fromEnv` reads it from the
     *                          environment.
     * @param  string  $baseUrl  The API address. Only change it for tests.
     * @param  float  $timeout  The time limit of one call, in seconds.
     * @param  int  $maxTries  How often a call is tried in all.
     * @param  string|null  $userAgent  A product token that stands in front of the SDK's own, such as `my-app/1.0`.
     * @param  (callable(BeepyException, float, int): mixed)|null  $onRetry  Hears every retry before its wait: the
     *                                                                       error, the wait in seconds, and the number
     *                                                                       of the next try.
     *
     * @throws ConfigException
     */
    public function __construct(
        #[\SensitiveParameter]
        string $apiKey,
        string $baseUrl = self::BASE_URL,
        float $timeout = 15.0,
        int $maxTries = 3,
        ?string $userAgent = null,
        ?callable $onRetry = null,
    ) {
        $apiKey = Check::apiKey($apiKey);
        $this->address = new Address($baseUrl);
        $own = 'beepy-sdk-php/' . Version::VERSION . ' php/' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $this->http = new Http(
            new Transport($this->address, $apiKey),
            $userAgent === null ? $own : Check::headerText('userAgent', $userAgent) . " {$own}",
            Check::seconds('timeout', $timeout),
            max(1, $maxTries),
            $onRetry === null ? null : $onRetry(...),
        );
    }

    /**
     * A client with the key in `BEEPY_API_KEY` and, when it is set, the API address in `BEEPY_API_URL`.
     *
     * @throws ConfigException
     */
    public static function fromEnv(): self
    {
        return new self(
            self::fromEnvironment('BEEPY_API_KEY') ?? throw new ConfigException('the environment variable BEEPY_API_KEY is not set'),
            self::fromEnvironment('BEEPY_API_URL') ?? self::BASE_URL,
        );
    }

    /** The key itself: what it may do, and how to revoke it. */
    public function key(): Key
    {
        return new Key($this->http);
    }

    /** Send, read, resolve and retract posts. */
    public function posts(): Posts
    {
        return new Posts($this->http);
    }

    /** Send asks and wait for their answers. */
    public function asks(): Asks
    {
        return new Asks($this->http);
    }

    /** Report the progress of a job. */
    public function runs(): Runs
    {
        return new Runs($this->http);
    }

    /** The channels this key reaches. */
    public function channels(): Channels
    {
        return new Channels($this->http);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->address->url];
    }

    /** What `getenv()` or `$_ENV` holds, without white space around it. */
    private static function fromEnvironment(string $name): ?string
    {
        foreach ([getenv($name), $_ENV[$name] ?? null] as $value) {
            if (is_string($value) && trim($value, Check::WHITE_SPACE) !== '') {
                return trim($value, Check::WHITE_SPACE);
            }
        }

        return null;
    }
}
