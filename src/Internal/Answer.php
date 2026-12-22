<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Model\Ask;
use Beepy\Model\Page;
use Beepy\Model\Problem;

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

    /** Whether this is the stored answer of an earlier call with the same idempotency key. */
    public function isReplayed(): bool
    {
        return strtolower($this->header('Idempotent-Replayed') ?? '') === 'true';
    }

    /** The `Retry-After` header when it is a whole number. */
    public function retryAfter(): ?int
    {
        $text = $this->header('Retry-After') ?? '';

        return preg_match('/^[0-9]{1,15}$/D', $text) === 1 ? (int) $text : null;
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

    /** The ask a `2xx` answer to a wait call holds. When it has no `retry_after_s`, that is the `Retry-After` header. */
    public function waitedAsk(): Ask
    {
        return $this->object(function (Fields $from): Ask {
            $seconds = $this->retryAfter();
            if ($seconds > 0) {
                $from->fill('retry_after_s', $seconds);
            }

            return new Ask($from);
        });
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

    /**
     * No other try can mend an answer that cannot be read: the work may be done.
     *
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
        throw new ApiException($this->status, "http_{$this->status}", null, $this->header('X-Request-Id'));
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
        $isProblem = $data instanceof \stdClass && is_string($data->code ?? null) && is_string($data->title ?? null);

        return $isProblem ? new Problem(new Fields($data, strict: false)) : null;
    }
}
