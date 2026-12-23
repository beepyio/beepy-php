<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ConfigException;

/** @internal */
final class Json
{
    /**
     * The body of a request.
     *
     * @return non-empty-string
     */
    public static function write(mixed $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        } catch (\JsonException $error) {
            throw new ConfigException("the body cannot be written as JSON: {$error->getMessage()}");
        }
    }

    /**
     * What a JSON text holds. Objects stay objects here, so that `{}` and `[]` can be told apart.
     *
     * @throws \JsonException
     */
    public static function read(string $text): mixed
    {
        return json_decode($text, false, 512, JSON_THROW_ON_ERROR);
    }

    /** The same value with arrays in the place of objects, as the caller gets it. */
    public static function plain(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }

        return is_array($value) ? array_map(self::plain(...), $value) : $value;
    }
}
