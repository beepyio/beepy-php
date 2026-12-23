<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Internal\Answer;
use Beepy\Internal\Network;
use Beepy\Model\Ask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The answer to another ask must never count for a new one, also when it comes back in the place of the new one. */
final class NewAskTest extends TestCase
{
    private const string TITLE = 'Ship v2.4.1 to production?';

    private const array CONFIRM = ['key' => 'confirm', 'options' => [['key' => 'approve', 'label' => 'Approve'], ['key' => 'deny', 'label' => 'Deny']]];

    private const array NOTE = ['key' => 'note', 'allow_text' => true];

    private const array QUESTIONS = [self::CONFIRM, self::NOTE];

    /**
     * Sends an ask in both ways, and gets it back pending and answered. After that every call says that it was approved.
     *
     * @param  array<string, mixed>  $sent
     * @param  array<string, mixed>  $fields  What the API says of the new ask, beside its ID, status and answer.
     * @return list<string> What came of it, each once: an approval, no approval, or the code of the error.
     */
    private static function outcomes(array $sent, array $fields): array
    {
        $outcomes = [];
        foreach (['pending', 'answered'] as $status) {
            foreach (['create', 'createAndWait'] as $method) {
                $answered = ['id' => 'a', 'status' => 'answered', 'answer' => ['answers' => ['confirm' => ['options' => ['approve']]]]];
                $network = new class ([...$answered, ...$fields, 'status' => $status], $answered) implements Network {
                    /** @var list<string> */
                    public array $methods = [];

                    /**
                     * @param  array<string, mixed>  $created
                     * @param  array<string, mixed>  $read
                     */
                    public function __construct(private readonly array $created, private readonly array $read) {}

                    public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer
                    {
                        $this->methods[] = $method;

                        return $method === 'POST'
                            ? new Answer(201, [], json_encode($this->created, JSON_THROW_ON_ERROR))
                            : new Answer(200, [], json_encode($this->read, JSON_THROW_ON_ERROR));
                    }
                };
                $beepy = new Beepy('bpy_test_example');
                (function () use ($network): void {
                    $this->http->network = $network;
                })->call($beepy);
                try {
                    $result = $beepy->asks()->{$method}($sent);
                    $outcomes[] = ($result instanceof Ask ? $result->id : $result->ask->id) === 'a' ? 'taken' : 'another ID';
                } catch (ApiException $error) {
                    self::assertSame(['POST'], $network->methods, 'it is sent once, and nothing is waited for');
                    self::assertNull($error->problem);
                    $outcomes[] = $error->errorCode;
                }
            }
        }

        return array_values(array_unique($outcomes));
    }

    /** @return iterable<string, array{array<string, mixed>, bool}> */
    public static function answers(): iterable
    {
        $title = ['title' => self::TITLE];
        $same = ['questions' => self::QUESTIONS];
        $confirm = static fn(array ...$options): array => [...$title, 'questions' => [['key' => 'confirm', 'options' => $options], self::NOTE]];
        [$approve, $deny] = self::CONFIRM['options'];

        yield 'the same' => [[...$title, ...$same], true];
        yield 'an empty list of options' => [[...$title, 'questions' => [self::CONFIRM, ['key' => 'note', 'options' => []]]], true];
        yield 'null for no options' => [[...$title, 'questions' => [self::CONFIRM, ['key' => 'note', 'options' => null]]], true];
        yield 'other labels and texts' => [[...$title, 'text' => 'x', 'questions' => [
            ['key' => 'confirm', 'text' => 'x', 'options' => [['key' => 'approve', 'label' => 'Yes'], ['key' => 'deny']]], self::NOTE,
        ]], true];

        yield 'another title' => [['title' => 'Order lunch?', ...$same], false];
        yield 'another number in it' => [['title' => 'Ship v2.4.2 to production?', ...$same], false];
        yield 'another case' => [['title' => 'ship v2.4.1 to production?', ...$same], false];
        yield 'a longer title' => [['title' => self::TITLE . ' No', ...$same], false];
        yield 'no title' => [$same, false];
        yield 'title null' => [['title' => null, ...$same], false];
        yield 'title empty' => [['title' => '', ...$same], false];
        yield 'no questions' => [$title, false];
        yield 'questions null' => [[...$title, 'questions' => null], false];
        yield 'questions empty' => [[...$title, 'questions' => []], false];
        yield 'a question less' => [[...$title, 'questions' => [self::CONFIRM]], false];
        yield 'a question more' => [[...$title, 'questions' => [...self::QUESTIONS, ['key' => 'more']]], false];
        yield 'another order of questions' => [[...$title, 'questions' => [self::NOTE, self::CONFIRM]], false];
        yield 'another question' => [[...$title, 'questions' => [self::CONFIRM, ['key' => 'Note']]], false];
        yield 'another option' => [$confirm($approve, ['key' => 'later']), false];
        yield 'another order of options' => [$confirm($deny, $approve), false];
        yield 'an option less' => [$confirm($approve), false];
        yield 'an option more' => [$confirm($approve, $deny, ['key' => 'later']), false];
        yield 'options that were not sent' => [[...$title, 'questions' => [self::CONFIRM, ['key' => 'note', 'options' => [['key' => 'a']]]]], false];
        yield 'a key with a space' => [[...$title, 'questions' => [[...self::CONFIRM, 'key' => 'confirm '], self::NOTE]], false];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('answers')]
    public function test_a_new_ask_must_be_the_one_that_was_sent(array $fields, bool $isSame): void
    {
        self::assertSame([$isSame ? 'taken' : 'http_201'], self::outcomes(['title' => self::TITLE, 'questions' => self::QUESTIONS], $fields));
    }

    /** The API takes these out of a title or cuts them at its ends. The characters next to them count. */
    public function test_which_characters_of_a_title_do_not_count(): void
    {
        $same = ['questions' => self::QUESTIONS];
        foreach ([0, 0x0A, 0x1F, 0x20, 0x7F, 0x85, 0xA0, 0x2000, 0x200F, 0x2028, 0x202F, 0x205F, 0x206F, 0x3000, 0xFEFF] as $code) {
            $char = mb_chr($code, 'UTF-8');
            self::assertSame(['taken'], self::outcomes(['title' => "{$char}Ship{$char}it?{$char}", ...$same], ['title' => 'Shipit?', ...$same]), dechex($code));
            self::assertSame(['taken'], self::outcomes(['title' => 'Shipit?', ...$same], ['title' => "Ship{$char}it?", ...$same]), dechex($code));
        }
        foreach ([0x21, 0x7E, 0xA1, 0xAD, 0x1FFF, 0x2010, 0x2027, 0x2030, 0x205E, 0x2070, 0x2FFF, 0x3001, 0xFEFE, 0xFF00] as $code) {
            $char = mb_chr($code, 'UTF-8');
            self::assertSame(['http_201'], self::outcomes(['title' => "Ship{$char}it?", ...$same], ['title' => 'Shipit?', ...$same]), dechex($code));
            self::assertSame(['http_201'], self::outcomes(['title' => 'Shipit?', ...$same], ['title' => "Ship{$char}it?", ...$same]), dechex($code));
        }
        self::assertSame(['taken'], self::outcomes(['title' => '发布吗?', ...$same], ['title' => '发布吗?', ...$same]));
        self::assertSame(['http_201'], self::outcomes(['title' => '发布吗?', ...$same], ['title' => '吃饭吗?', ...$same]));
    }

    /** With nothing to compare, nothing says that it is the same. */
    public function test_an_ask_that_says_nothing_is_never_the_same(): void
    {
        $same = ['questions' => self::QUESTIONS];
        foreach ([['title' => '', ...$same], ['title' => " \u{200B}", ...$same], $same, ['title' => self::TITLE, 'questions' => []], ['title' => self::TITLE]] as $ask) {
            self::assertSame(['http_201'], self::outcomes($ask, $ask));
        }
    }

    /** What counts is the JSON that was sent, whatever it was made of. */
    public function test_an_ask_may_be_made_of_objects(): void
    {
        $title = new class implements \JsonSerializable {
            public function jsonSerialize(): string
            {
                return 'Ship it?';
            }
        };
        $sent = ['title' => $title, 'questions' => [(object) self::CONFIRM, (object) self::NOTE]];
        self::assertSame(['taken'], self::outcomes($sent, ['title' => 'Ship it?', 'questions' => self::QUESTIONS]));
        self::assertSame(['http_201'], self::outcomes($sent, ['title' => 'Order lunch?', 'questions' => self::QUESTIONS]));
    }

    /** The API refuses such an ask. If something else takes it, that must not surface as an error of PHP. */
    public function test_a_field_of_a_wrong_type_is_no_other_error(): void
    {
        $same = ['title' => self::TITLE, 'questions' => self::QUESTIONS];
        foreach ([['title' => 5], ['questions' => 'confirm'], ['questions' => ['confirm']], ['questions' => [['key' => 5]]], ['questions' => [['key' => 'confirm', 'options' => 'approve'], self::NOTE]]] as $wrong) {
            self::assertSame(['http_201'], self::outcomes([...$same, ...$wrong], $same));
        }
    }

    /** PHP cannot read such a name back as an object. That must not surface as an error of its own after the ask was sent. */
    public function test_a_name_that_php_cannot_read_back_is_no_other_error(): void
    {
        $ask = ['title' => self::TITLE, 'questions' => self::QUESTIONS];
        self::assertContains(self::outcomes([...$ask, 'metadata' => ["\0x" => 1]], $ask), [['taken'], ['http_201']]);
    }
}
