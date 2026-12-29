<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Model\Ask;
use Beepy\Model\AskOption;
use Beepy\Model\AskQuestion;

/**
 * An ask as it was sent, to know it again when it comes back.
 *
 * @internal
 */
final readonly class SentAsk
{
    /** What the API may take out of a title: control characters, marks of the writing direction, and white space. */
    private const string NOT_COMPARED = '/[\x{0}-\x{20}\x{7F}-\x{A0}\x{2000}-\x{200F}\x{2028}-\x{202F}\x{205F}-\x{206F}\x{3000}\x{FEFF}]+/u';

    /** The lines of `details`, and what the API sends back for one that was not sent. */
    public const array DETAILS = [
        'runs' => null, 'runs_kind' => null, 'about' => null, 'where' => null, 'changes' => null, 'checks' => null,
        'permanent' => false, 'tied' => false, 'hidden_parts' => 0, 'replaces' => null,
    ];

    /** Null when PHP cannot read what it wrote, as with some names. Then nothing that comes back is this ask. */
    private ?\stdClass $sent;

    /** @param non-empty-string $body The JSON that is sent. */
    public function __construct(string $body)
    {
        $this->sent = self::object($body);
    }

    /** Refuses `details` with a line that would not come back as it was sent. */
    public function checkDetails(): void
    {
        $details = $this->sent->details ?? null;
        foreach (['about', 'where', 'changes', 'checks'] as $name) {
            $line = $details instanceof \stdClass ? $details->{$name} ?? null : null;
            if (is_string($line)) {
                Check::shownLine("details.{$name}", $line);
            }
        }
    }

    /** Whether this ask is the one that was sent: its title, and the keys of its questions and options in their order. */
    public function is(Ask $ask): bool
    {
        if ($this->sent === null) {
            return false;
        }
        $sent = new Fields($this->sent, strict: false);
        $title = self::comparable($ask->title);

        return $title !== '' && $title === self::comparable($sent->text('title'))
            && $ask->questions !== [] && self::keys($ask->questions) === self::keys($sent->objects('questions', AskQuestion::class));
    }

    /**
     * Whether the ask in this answer shows the `details` that were sent: every line of them, letter for letter, and no
     * known line that was not sent. True when none were sent.
     *
     * @param  string  $body  The JSON that came back. What it says is compared, not what the SDK can read of it.
     */
    public function showsDetails(string $body): bool
    {
        $sent = $this->sent->details ?? null;
        if ($sent === null) {
            return true;
        }
        $shown = self::object($body)->details ?? null;
        if (! $sent instanceof \stdClass || ! $shown instanceof \stdClass) {
            return false;
        }
        $sent = get_object_vars($sent);
        $shown = get_object_vars($shown);
        foreach (array_keys(self::DETAILS + $sent) as $name) {
            if (self::line($name, $sent) !== self::line($name, $shown)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<array-key, mixed> $details */
    private static function line(int|string $name, array $details): mixed
    {
        $value = $details[$name] ?? self::DETAILS[$name] ?? null;

        return match (true) {
            $name === 'replaces' && is_string($value) => strtolower($value), // an ID, which the API writes in small letters
            $name === 'hidden_parts' && is_float($value) && floor($value) === $value && abs($value) < 2 ** 53 => (int) $value, // 1.0 is 1
            default => $value,
        };
    }

    private static function object(string $json): ?\stdClass
    {
        try {
            $object = Json::read($json);
        } catch (\JsonException) {
            return null;
        }

        return $object instanceof \stdClass ? $object : null;
    }

    private static function comparable(string $title): string
    {
        return preg_replace(self::NOT_COMPARED, '', $title) ?? '';
    }

    /**
     * @param  list<AskQuestion>  $questions
     * @return list<array{string, list<string>}>
     */
    private static function keys(array $questions): array
    {
        return array_map(static fn(AskQuestion $question): array => [
            $question->key,
            array_map(static fn(AskOption $option): string => $option->key, $question->options ?? []),
        ], $questions);
    }
}
