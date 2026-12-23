<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ConfigException;

/**
 * Looks at options and arguments before any request. No error here quotes a value.
 *
 * @internal
 */
final class Check
{
    public const string WHITE_SPACE = " \t\n\r\v\f";

    /** The API key without white space around it. */
    public static function apiKey(#[\SensitiveParameter] string $apiKey): string
    {
        $apiKey = trim($apiKey, self::WHITE_SPACE);
        if ($apiKey === '') {
            throw new ConfigException('apiKey must not be empty');
        }
        if (preg_match('/[^\x21-\x7e]/', $apiKey) === 1) {
            throw new ConfigException('apiKey holds a character that an API key never has, such as a space or a line break');
        }

        return $apiKey;
    }

    /** An ID or a run key as one part of a path. */
    public static function segment(string $name, string $value): string
    {
        if ($value === '') {
            throw new ConfigException("{$name} must not be empty");
        }
        if ($value === '.' || $value === '..') {
            throw new ConfigException("{$name} must not be . or .., which a server may read as another path");
        }

        return rawurlencode($value);
    }

    /**
     * A method as `request` takes it.
     *
     * @return non-empty-string
     */
    public static function method(string $method): string
    {
        if (preg_match('/^[A-Z]+$/D', $method) !== 1) {
            throw new ConfigException('method must be written in capital letters, such as GET');
        }

        return $method;
    }

    /**
     * A path as `request` takes it. It stands right behind the API address, so it must not be able to change where the
     * key goes.
     *
     * @return non-empty-string
     */
    public static function path(string $path): string
    {
        if (preg_match('~^/v1/[\x21-\x7e]*$~D', $path) !== 1 || strpbrk($path, '?#\\') !== false) {
            throw new ConfigException('path must start with /v1/ and be percent-encoded, without ?, # or \\; a query goes into query');
        }
        foreach (explode('/', str_ireplace('%2e', '.', $path)) as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new ConfigException('path must not have a segment . or .., which a server may read as another path');
            }
        }

        return $path;
    }

    /** A value that a header can carry. */
    public static function headerText(string $name, string $value): string
    {
        if (trim($value, self::WHITE_SPACE) === '') {
            throw new ConfigException("{$name} must not be empty");
        }
        if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value) === 1) {
            throw new ConfigException("{$name} holds a character that a header cannot carry, such as a line break");
        }

        return $value;
    }

    /** A time limit. */
    public static function seconds(string $name, float $value): float
    {
        if (! is_finite($value) || $value <= 0) {
            throw new ConfigException("{$name} must be a number of seconds above 0");
        }

        return $value;
    }

    /** The caller's idempotency key as it is, or a new random one. It stays the same on every try of the call. */
    public static function idempotencyKey(?string $key): string
    {
        return $key === null ? self::uuid() : self::headerText('idempotencyKey', $key);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40); // version 4: random
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
