<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

/**
 * Reads the fields of one JSON object. A field that is missing or null reads as null, or as the empty value of its type.
 * One of another type is an error when reading strictly, as for the result of a call. In what the API says about an error
 * it reads as missing.
 *
 * @internal
 */
final class Fields
{
    /** @var array<array-key, mixed> */
    private array $data;

    /** @var array<string, true> */
    private array $known = [];

    public function __construct(\stdClass $data, private readonly bool $strict = true)
    {
        $this->data = get_object_vars($data);
    }

    /** Gives a field a value when the API sent none. */
    public function fill(string $name, mixed $value): void
    {
        $this->data[$name] ??= $value;
    }

    public function text(string $name): string
    {
        return $this->textOrNull($name) ?? '';
    }

    public function textOrNull(string $name): ?string
    {
        $value = $this->take($name);

        return is_string($value) ? $value : $this->nothing($value);
    }

    public function number(string $name): int
    {
        return $this->numberOrNull($name) ?? 0;
    }

    public function numberOrNull(string $name): ?int
    {
        $value = $this->take($name);
        if (is_float($value) && floor($value) === $value && abs($value) < 2 ** 63) {
            $value = (int) $value; // JSON has one kind of number: 3.0 is 3
        }

        return is_int($value) ? $value : $this->nothing($value);
    }

    public function flag(string $name): bool
    {
        return $this->flagOrNull($name) ?? false;
    }

    public function flagOrNull(string $name): ?bool
    {
        $value = $this->take($name);

        return is_bool($value) ? $value : $this->nothing($value);
    }

    /** @return list<string> */
    public function texts(string $name): array
    {
        return $this->textsOrNull($name) ?? [];
    }

    /** @return list<string>|null */
    public function textsOrNull(string $name): ?array
    {
        $value = $this->take($name);
        if (! is_array($value)) {
            return $this->nothing($value);
        }
        $texts = array_filter($value, is_string(...));

        // A list without its bad entry would say something the API did not.
        return count($texts) === count($value) ? array_values($texts) : $this->nothing($value);
    }

    /**
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public function object(string $name, string $class): FromFields
    {
        return $this->objectOrNull($name, $class) ?? new $class(new self(new \stdClass(), $this->strict));
    }

    /**
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public function objectOrNull(string $name, string $class): ?FromFields
    {
        $value = $this->take($name);

        return $value instanceof \stdClass ? new $class(new self($value, $this->strict)) : $this->nothing($value);
    }

    /**
     * An object that counts as a whole: when a part of it is of another type, it reads as missing too, and never as an
     * object without that part.
     *
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public function wholeOrNull(string $name, string $class): ?FromFields
    {
        $value = $this->take($name);
        try {
            return $value instanceof \stdClass ? new $class(new self($value)) : $this->nothing($value);
        } catch (WrongType) {
            return $this->nothing($value);
        }
    }

    /**
     * An object that says something by being there. One that cannot be read is there too, without what it holds.
     *
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public function presentOrNull(string $name, string $class): ?FromFields
    {
        return isset($this->data[$name]) ? $this->object($name, $class) : $this->objectOrNull($name, $class);
    }

    /**
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return list<T>
     */
    public function objects(string $name, string $class): array
    {
        return $this->objectsOrNull($name, $class) ?? [];
    }

    /**
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return list<T>|null
     */
    public function objectsOrNull(string $name, string $class): ?array
    {
        $value = $this->take($name);
        $objects = is_array($value) ? $this->each($value, $class) : null;

        return $objects === null ? $this->nothing($value) : array_values($objects);
    }

    /**
     * An object whose names are data, such as the answers of an ask by question.
     *
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return array<string, T>
     */
    public function objectsByName(string $name, string $class): array
    {
        $value = $this->take($name);
        $objects = $value instanceof \stdClass ? $this->each(get_object_vars($value), $class) : null;
        if ($objects === null) {
            $this->nothing($value);
        }

        /** @var array<string, T> */
        return $objects ?? [];
    }

    /**
     * An object of any content.
     *
     * @return array<string, mixed>|null
     */
    public function mapOrNull(string $name): ?array
    {
        $value = $this->take($name);

        /** @var array<string, mixed>|null */
        return $value instanceof \stdClass ? Json::plain($value) : $this->nothing($value);
    }

    /**
     * The fields nobody asked for: the API may add one at any time. Ask for it last.
     *
     * @return array<string, mixed>
     */
    public function extra(): array
    {
        /** @var array<string, mixed> */
        return array_map(Json::plain(...), array_diff_key($this->data, $this->known));
    }

    private function take(string $name): mixed
    {
        $this->known[$name] = true;

        return $this->data[$name] ?? null;
    }

    /** What a value reads as when its type is not the one expected. */
    private function nothing(mixed $value): null
    {
        if ($this->strict && $value !== null) {
            throw new WrongType();
        }

        return null;
    }

    /**
     * @template T of FromFields
     *
     * @param  array<array-key, mixed>  $values
     * @param  class-string<T>  $class
     * @return array<array-key, T>|null Null when an entry is no object.
     */
    private function each(array $values, string $class): ?array
    {
        $objects = [];
        foreach ($values as $name => $value) {
            if (! $value instanceof \stdClass) {
                return null;
            }
            $objects[$name] = new $class(new self($value, $this->strict));
        }

        return $objects;
    }
}
