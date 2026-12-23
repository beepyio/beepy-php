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

    /** @param non-empty-string $body The JSON that was sent. */
    public function __construct(private string $body) {}

    /** Whether this ask is the one that was sent: its title, and the keys of its questions and options in their order. */
    public function is(Ask $ask): bool
    {
        try {
            $sent = Json::read($this->body);
        } catch (\JsonException) {
            return false; // PHP writes some names that it cannot read
        }
        if (! $sent instanceof \stdClass) {
            return false;
        }
        $sent = new Fields($sent, strict: false);
        $title = self::comparable($ask->title);

        return $title !== '' && $title === self::comparable($sent->text('title'))
            && $ask->questions !== [] && self::keys($ask->questions) === self::keys($sent->objects('questions', AskQuestion::class));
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
