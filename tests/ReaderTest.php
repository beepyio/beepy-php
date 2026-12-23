<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Exception\ApiException;
use Beepy\Internal\Answer;
use Beepy\Model\Ask;
use Beepy\Model\KeyInfo;
use Beepy\Model\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The two sides of the tolerant reader: what is let through, and what is never guessed. */
final class ReaderTest extends TestCase
{
    /** @param array<string, mixed> $fields */
    private static function ask(array $fields): Ask
    {
        return (new Answer(200, [], json_encode($fields, JSON_THROW_ON_ERROR)))->read(Ask::class);
    }

    public function test_missing_fields_read_as_empty(): void
    {
        $post = (new Answer(200, [], '{"title": null}'))->read(Post::class);
        self::assertSame(['', '', 0, [], [], null, []], [$post->id, $post->title, $post->revision, $post->tags, $post->links, $post->text, $post->extra]);
        self::assertSame(['', null], [$post->sender->name, $post->sender->id]);
        self::assertSame([], self::ask(['answer' => new \stdClass()])->answer?->answers);
    }

    /** @return iterable<array{string, int|null}> */
    public static function numbers(): iterable
    {
        yield from [['3.0', 3], ['3e0', 3], ['-3.0', -3], ['-0.0', 0], ['1e3', 1000], ['9223372036854775807', PHP_INT_MAX]];
        yield from [['3.5', null], ['1e30', null], ['9223372036854775808', null], ['-1e30', null], ['"3"', null]];
    }

    #[DataProvider('numbers')]
    public function test_a_whole_number_may_be_written_with_a_point(string $number, ?int $read): void
    {
        $answer = new Answer(200, [], "{\"retry_after_s\": {$number}, \"metadata\": {\"n\": {$number}}}");
        try {
            $ask = $answer->read(Ask::class);
            self::assertSame($read, $ask->retry_after_s);
            self::assertSame(json_decode($number), $ask->metadata['n'] ?? null); // the caller's own stays as it is
        } catch (ApiException $error) {
            self::assertSame([null, 'http_200'], [$read, $error->errorCode]);
        }
    }

    /** @return iterable<array{array<string, mixed>}> */
    public static function wrongTypes(): iterable
    {
        yield 'a number for a text' => [['title' => 7]];
        yield 'a text for a number' => [['retry_after_s' => '5']];
        yield 'a part of a number' => [['retry_after_s' => 1.5]];
        yield 'a number for a yes or no' => [['dry_run' => 1]];
        yield 'an object for a list' => [['tags' => new \stdClass()]];
        yield 'a list for an object' => [['answer' => []]];
        yield 'a list for a map' => [['metadata' => []]];
        yield 'a list for a map of objects' => [['answer' => ['answers' => []]]];
        yield 'null in a list of texts' => [['tags' => ['a', null]]];
        yield 'null in a list of objects' => [['questions' => [null]]];
        yield 'a text in a list of objects' => [['questions' => ['confirm']]];
        yield 'null in a map of objects' => [['answer' => ['answers' => ['confirm' => null]]]];
        yield 'null among the chosen options' => [['answer' => ['answers' => ['confirm' => ['options' => ['approve', null]]]]]];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('wrongTypes')]
    public function test_a_field_of_another_type_is_an_error(array $fields): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('http_200');
        self::ask($fields);
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('wrongTypes')]
    public function test_in_a_problem_it_is_passed_over(array $fields): void
    {
        $body = json_encode(['code' => 'conflict', 'title' => 'No.', 'ask' => $fields, ...$fields, 'errors' => [null]] + ['title' => 'No.'], JSON_THROW_ON_ERROR);
        $body = str_replace('"title":7,"ask"', '"title":"No.","ask"', $body);
        $error = (new Answer(409, [], $body))->error();
        if ($error->problem !== null) { // one case takes the title away, and with it the problem
            self::assertSame('conflict', $error->errorCode);
            self::assertNull($error->problem->errors);
            self::assertInstanceOf(Ask::class, $error->problem->ask);
        } else {
            self::assertSame('http_409', $error->errorCode);
        }
    }

    public function test_the_callers_own_data_comes_back_as_arrays(): void
    {
        $ask = self::ask(['metadata' => ['build' => ['id' => 7, 'tags' => ['a']], '0' => 'zero'], 'mood' => ['level' => 3]]);
        self::assertSame(['build' => ['id' => 7, 'tags' => ['a']], 0 => 'zero'], $ask->metadata);
        self::assertSame(['mood' => ['level' => 3]], $ask->extra);
    }

    /** @return iterable<array{string}> */
    public static function noObjects(): iterable
    {
        yield from [[''], ['null'], ['[]'], ['7'], ['"text"'], ['<html>'], ['{'], [str_repeat('[', 600)]];
    }

    #[DataProvider('noObjects')]
    public function test_an_answer_that_is_no_object_is_final(string $body): void
    {
        try {
            (new Answer(201, [['x-request-id', 'req_1']], $body))->read(KeyInfo::class);
            self::fail('it was read');
        } catch (ApiException $error) {
            self::assertSame(['http_201', 201, null, 'req_1'], [$error->errorCode, $error->status, $error->problem, $error->request_id]);
        }
        self::assertSame('http_500', (new Answer(500, [], $body))->error()->errorCode);
    }

    public function test_a_negative_wait_of_a_problem_does_not_count(): void
    {
        $error = (new Answer(429, [], '{"code": "rate_limited", "title": "Slow down.", "retry_after_s": -5, "request_id": ""}'))->error();
        self::assertSame([null, null, -5], [$error->retry_after_s, $error->request_id, $error->problem?->retry_after_s]);
    }

    public function test_the_retry_after_header_stands_in_for_a_wait_the_ask_does_not_name(): void
    {
        $read = static fn(string $header, string $body): ?int => (new Answer(200, [['Retry-After', $header]], $body))->waitedAsk('')->retry_after_s;
        self::assertSame([3, 7, null, 3], [$read('3', '{}'), $read('3', '{"retry_after_s": 7}'), $read('0', '{}'), $read('3', '{"retry_after_s": null}')]);
    }
}
