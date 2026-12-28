<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Resource;

use Beepy\Internal\Check;
use Beepy\Internal\Http;
use Beepy\Internal\Json;
use Beepy\Model\Page;
use Beepy\Model\Post;
use Beepy\Model\PostWriteResult;

/** Posts: messages to a channel. */
final readonly class Posts
{
    /** @internal */
    public function __construct(private Http $http) {}

    /**
     * Sends a post. With the `collapse_key` of an open post it updates that post instead.
     *
     * The keys of `$post` go to the API as you type them: `title` is required; `text`, `channel_id`, `priority`, `url`,
     * `links`, `event`, `tags`, `tone`, `collapse_key`, `expires_in`, `body`, `body_type` and `language` are optional.
     *
     * - `channel_id` may be left out when the key has a default channel or only one channel.
     * - `priority` is `low`, `normal` or `urgent`: how loud the post is. `tone` is what it means, and never changes the
     *   delivery.
     * - `links` are arrays with `url` and, if you like, `label`.
     * - `body` is data shown with the post: a text, or anything that can be written as JSON.
     * - `expires_in` is for how many seconds the push may still be delivered.
     *
     * @param  array<string, mixed>  $post
     * @param  string|null  $idempotencyKey  The same key sends the same post only once. Without one, every call sends.
     */
    public function create(array $post, ?string $idempotencyKey = null): PostWriteResult
    {
        $answer = $this->http->call(
            'POST',
            '/v1/posts',
            body: Json::write((object) Json::withLists($post, 'tags', 'links')),
            idempotencyKey: Check::idempotencyKey($idempotencyKey),
        );

        return $answer->written(PostWriteResult::class, $answer->isReplayed($idempotencyKey));
    }

    /** One post. */
    public function get(string $postId): Post
    {
        return $this->http->call('GET', '/v1/posts/' . Check::segment('postId', $postId))->read(Post::class);
    }

    /**
     * One page of posts. Give the page's `next_cursor` as `cursor` for the next one.
     *
     * @param  array<string, mixed>  $filters  `channel_id`, `status`, `sender`, `collapse_key`, `tag` (a list), `tone`,
     *                                         `limit` and `cursor`.
     * @return Page<Post>
     */
    public function list(array $filters = []): Page
    {
        return $this->http->call('GET', '/v1/posts', query: $filters)->page(Post::class);
    }

    /** Closes a post as handled. An ask on it that is still pending is cancelled. */
    public function resolve(string $postId): Post
    {
        return $this->http->call('POST', '/v1/posts/' . Check::segment('postId', $postId) . '/resolve')->written(Post::class);
    }

    /** Takes a post back: it leaves every list. An ask on it that is still pending is cancelled. */
    public function retract(string $postId): void
    {
        $this->http->call('DELETE', '/v1/posts/' . Check::segment('postId', $postId))->mustBe(204);
    }
}
