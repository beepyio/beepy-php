<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Model\Ask;
use Beepy\Model\Page;
use Beepy\Model\Post;
use Beepy\Model\PostWriteResult;
use Beepy\Model\Problem;
use Beepy\Model\Run;
use Beepy\RawResponse;

/**
 * An HTTP answer, whatever its status.
 *
 * @internal
 */
final readonly class Answer
{
    /** @param list<array{string, string}> $headers */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    /** The first header of that name. */
    public function header(string $name): ?string
    {
        foreach ($this->headers as [$found, $value]) {
            if (strcasecmp($found, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Whether this is the stored answer of an earlier call with the same idempotency key.
     *
     * With a key the SDK made there was no earlier call: only an earlier try of this one.
     *
     * @param  string|null  $ownKey  The caller's key, if there is one.
     */
    public function isReplayed(?string $ownKey): bool
    {
        return $ownKey !== null && strtolower($this->header('Idempotent-Replayed') ?? '') === 'true';
    }

    /** The `Retry-After` header when it is a whole number. One too long for PHP is the largest that PHP has. */
    public function retryAfter(): ?int
    {
        $text = $this->header('Retry-After') ?? '';

        if (preg_match('/^[0-9]+$/D', $text) !== 1) {
            return null;
        }

        return strlen(ltrim($text, '0')) > 18 ? PHP_INT_MAX : (int) $text;
    }

    /**
     * The object a `2xx` answer holds.
     *
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @param  bool  ...$ours  What the object holds beside the API's fields.
     * @return T
     */
    public function read(string $class, bool ...$ours): FromFields
    {
        return $this->object(static fn(Fields $from): FromFields => new $class($from, ...$ours));
    }

    /** The ask a `2xx` answer holds. Another ask than the one asked for could pass for its approval, so it is refused. */
    public function ask(string $askId): Ask
    {
        return $this->sameAsk($askId, $this->read(Ask::class));
    }

    /** The same for a wait call. When the ask has no `retry_after_s`, that is the `Retry-After` header. */
    public function waitedAsk(string $askId): Ask
    {
        return $this->sameAsk($askId, $this->object(function (Fields $from): Ask {
            $seconds = $this->retryAfter();
            if ($seconds > 0) {
                $from->fill('retry_after_s', $seconds);
            }

            return new Ask($from);
        }));
    }

    /**
     * What a write made or changed. Without an ID it is no proof that the write was done, and nobody could ask for it
     * again.
     *
     * @template T of Ask|Post|PostWriteResult|Run
     *
     * @param  class-string<T>  $class
     * @param  bool  ...$ours  What the object holds beside the API's fields.
     * @return T
     */
    public function written(string $class, bool ...$ours): Ask|Post|PostWriteResult|Run
    {
        $written = $this->read($class, ...$ours);

        return $written->id !== '' ? $written : throw $this->unreadable();
    }

    /** The ask that a call made. The answer to another ask must never count for it, so another one is refused. */
    public function newAsk(SentAsk $sent, bool $replayed): Ask
    {
        $ask = $this->written(Ask::class, $replayed);

        return $sent->is($ask) ? $ask : throw $this->unreadable();
    }

    private function sameAsk(string $askId, Ask $ask): Ask
    {
        return strcasecmp($ask->id, $askId) === 0 ? $ask : throw $this->unreadable();
    }

    /** The whole of a `2xx` answer. */
    public function raw(): RawResponse
    {
        try {
            $json = $this->body === '' ? null : Json::plain(Json::read($this->body));
        } catch (\JsonException) {
            throw $this->unreadable();
        }
        $headers = [];
        foreach ($this->headers as [$name, $value]) {
            $name = strtolower($name);
            $headers[$name] = isset($headers[$name]) ? "{$headers[$name]}, {$value}" : $value;
        }

        return new RawResponse($this->status, $headers, $json);
    }

    /** For a call that returns nothing: any other `2xx`, such as the page of a proxy, does not say that it was done. */
    public function mustBe(int $status): void
    {
        if ($this->status !== $status) {
            throw $this->unreadable();
        }
    }

    /**
     * The page a `2xx` answer holds.
     *
     * @template T of FromFields
     *
     * @param  class-string<T>  $item
     * @return Page<T>
     */
    public function page(string $item): Page
    {
        return $this->object(static fn(Fields $from): Page => new Page($from, $item));
    }

    /** The error for a `2xx` that is not what the call returns. No other try can mend it: the work may be done. */
    public function unreadable(): ApiException
    {
        return new ApiException($this->status, "http_{$this->status}", null, $this->header('X-Request-Id'));
    }

    /**
     * @template T of object
     *
     * @param  \Closure(Fields): T  $make
     * @return T
     */
    private function object(\Closure $make): object
    {
        try {
            $data = Json::read($this->body);
            if ($data instanceof \stdClass) {
                return $make(new Fields($data));
            }
        } catch (\JsonException|WrongType) {
            // It is not what the call returns.
        }
        throw $this->unreadable();
    }

    /** The error an answer stands for that is not `2xx`. */
    public function error(): ApiException
    {
        $problem = $this->problem();
        $requestId = $this->header('X-Request-Id') ?? $problem?->request_id;
        $wait = $problem?->retry_after_s;

        return new ApiException(
            $this->status,
            $problem === null ? "http_{$this->status}" : $problem->code,
            $problem,
            $requestId === '' ? null : $requestId,
            $this->retryAfter() ?? ($wait !== null && $wait >= 0 ? $wait : null),
        );
    }

    private function problem(): ?Problem
    {
        try {
            $data = Json::read($this->body);
        } catch (\JsonException) {
            return null;
        }
        if (! $data instanceof \stdClass || ! is_string($data->code ?? null) || ! is_string($data->title ?? null)) {
            return null;
        }

        return $data->code === '' ? null : new Problem(new Fields($data, strict: false));
    }
}
