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

    /** What the API takes out of a line of `details`: characters nobody sees, and spaces at its ends. */
    private const string NOT_IN_A_LINE = '/^ | $|[\p{Cc}\p{Cf}\p{Zl}\p{Zp}\x{34F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2065}\x{2800}\x{3164}'
        . '\x{FFA0}\x{FFF0}-\x{FFF8}\x{E0000}-\x{E0FFF}]|(?<!\p{So})[\x{FE00}-\x{FE0F}]/uD';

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

    /**
     * A line of `details` as it will be shown. One that the API would change could not be compared with what comes back,
     * and the ask would be on a phone by then.
     */
    public static function shownLine(string $name, string $value): void
    {
        if ($value === '' || preg_match(self::NOT_IN_A_LINE, $value) !== 0) {
            throw new ConfigException("{$name} must be one line, not empty, without spaces at its ends and characters nobody sees");
        }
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
