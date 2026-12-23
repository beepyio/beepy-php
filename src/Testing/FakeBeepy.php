<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Testing;

use Beepy\Beepy;

/**
 * Beepy for your own tests: no network, no API key and no real wait.
 *
 * Give `$client` to your code in the place of the real client. Before your code runs, say what happens, line by line: each
 * of `approve`, `deny`, `answer`, `expire` and `noAnswer` is for one ask, in the order they are sent. Then look at what was
 * sent. Posts and runs need no line.
 *
 * A line that no ask took is not reported. Look at `sentAsks` too, so that code which sends no ask fails the test.
 *
 * The fake does not check what the API checks. Only an ask without a title or without questions is an error here too, an
 * `ApiException` with another code than the real one.
 *
 * When a line is wrong or missing, the call throws an `\AssertionError`, and so does every later use of the fake. Make a new
 * fake for each test.
 */
final readonly class FakeBeepy
{
    /** The client for your code. It is the normal one; only its network and its clock are not real. */
    public Beepy $client;

    private FakeApi $api;

    /** Makes a fake. It takes no API key and reads none from the environment. */
    public function __construct()
    {
        $this->api = $api = new FakeApi();
        $this->client = new Beepy('bpy_test_fake', FakeApi::URL);
        (function () use ($api): void {
            $this->http->network = $api;
            $this->http->clock = $api;
        })->call($this->client);
    }

    /** The person approves: the answer to the question `confirm` is `approve`. */
    public function approve(): void
    {
        $this->api->answerLine('approve()', ['confirm' => 'approve']);
    }

    /** The person denies: the answer to the question `confirm` is `deny`. */
    public function deny(): void
    {
        $this->api->answerLine('deny()', ['confirm' => 'deny']);
    }

    /**
     * The person answers something else.
     *
     * @param  array<array-key, string>  $answers  For every question of the ask, by its `key`: the `key` of an option, or a
     *                                             text where the question allows one.
     */
    public function answer(array $answers): void
    {
        $this->api->answerLine('answer(...)', $answers);
    }

    /** Nobody answers, and the ask expires. */
    public function expire(): void
    {
        $this->api->expireLine();
    }

    /** Nobody has answered when the wait ends. The ask stays open. */
    public function noAnswer(): void
    {
        $this->api->noAnswerLine();
    }

    /**
     * The API answers with an error, from here to the end of the test. Lines for asks that stand before this one still count.
     *
     * @param  int  $status  From 400 to 599.
     * @param  string  $code  Such as `limit_exceeded`.
     */
    public function fail(int $status, string $code): void
    {
        $this->api->failLine($status, $code);
    }

    /** There is no network, from here to the end of the test. Lines for asks that stand before this one still count. */
    public function noNetwork(): void
    {
        $this->api->noNetworkLine();
    }

    /**
     * Every call that sent something, in order. A call is in it once, however often it was tried, and also when it failed.
     * Calls that only read are not in it.
     *
     * @return list<SentRequest>
     */
    public function sent(): array
    {
        return $this->api->sent();
    }

    /**
     * What `posts()->create()` sent.
     *
     * @return list<array<string, mixed>>
     */
    public function sentPosts(): array
    {
        return $this->api->sentTo('/v1/posts');
    }

    /**
     * What `asks()->create()` and `asks()->createAndWait()` sent.
     *
     * @return list<array<string, mixed>>
     */
    public function sentAsks(): array
    {
        return $this->api->sentTo('/v1/asks');
    }
}
