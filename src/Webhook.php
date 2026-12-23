<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy;

use Beepy\Exception\ConfigException;
use Beepy\Exception\WebhookException;
use Beepy\Internal\Check;
use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;
use Beepy\Internal\Json;
use Beepy\Internal\WrongType;
use Beepy\Model\Ask;
use Beepy\Model\Run;

/** Checks the webhook events of one endpoint. It needs no API key and sends nothing. */
final class Webhook
{
    /** Printed, exported or written into a trace, it does not show the secret. */
    private readonly \SensitiveParameterValue $secret;

    private readonly float $tolerance;

    /** @var \Closure(): float The time of day in seconds since 1970. A test puts its own in the place of this one. */
    private \Closure $now;

    /**
     * Makes a check with the signing secret of the endpoint.
     *
     * @param  string|false  $secret  With or without `whsec_` in front. `false` is what `getenv` gives for a variable
     *                                that is not set; it is refused like an empty secret.
     * @param  float  $tolerance  How many seconds the time of an event may be from the clock of this computer, earlier
     *                            or later. It keeps out an event that somebody caught and sends again.
     *
     * @throws WebhookException With `bad_secret`, when the secret is missing, empty or not base64.
     * @throws ConfigException When the tolerance is not a number above 0.
     */
    public function __construct(#[\SensitiveParameter] string|false $secret, float $tolerance = 300.0)
    {
        $this->now = static fn(): float => microtime(true);
        $this->tolerance = Check::seconds('tolerance', $tolerance);
        $secret = trim((string) $secret, Check::WHITE_SPACE);
        $bytes = self::decoded(str_starts_with($secret, 'whsec_') ? substr($secret, strlen('whsec_')) : $secret);
        $this->secret = new \SensitiveParameterValue($bytes ?? throw new WebhookException('bad_secret'));
    }

    /**
     * The event of a webhook request. An exception means that nothing in the request can be trusted.
     *
     * Beepy may send an event more than once: skip one whose `$id` you have already handled.
     *
     * @param  string  $payload  The raw body as it was received, such as `file_get_contents('php://input')`. JSON that was
     *                           parsed and written again does not match.
     * @param  array<array-key, mixed>  $headers  Those of the request, such as `getallheaders()`, with their names in any
     *                                            case. A value may be a list; of a header that came twice the first counts.
     *
     * @throws WebhookException
     */
    public function verify(string $payload, array $headers): WebhookEvent
    {
        $id = self::header($headers, 'webhook-id');
        $timestamp = self::header($headers, 'webhook-timestamp');
        $signatures = self::header($headers, 'webhook-signature');
        if ($id === '' || $timestamp === '' || $signatures === '') {
            throw new WebhookException('missing_header');
        }
        if (preg_match('/^[0-9]{1,15}$/D', $timestamp) !== 1) {
            throw new WebhookException('bad_timestamp');
        }
        if (abs(($this->now)() - (int) $timestamp) > $this->tolerance) {
            throw new WebhookException('timestamp_out_of_tolerance');
        }
        if (! self::isIn($signatures, $this->signature($id, $timestamp, $payload))) {
            throw new WebhookException('no_matching_signature');
        }

        return self::event($id, $payload);
    }

    /** @return array<string, float> */
    public function __debugInfo(): array
    {
        return ['tolerance' => $this->tolerance];
    }

    /**
     * The bytes of the signature that an event must have.
     *
     * @internal
     */
    public function signature(string $id, string $timestamp, string $payload): string
    {
        /** @var string $secret */
        $secret = $this->secret->getValue();

        return hash_hmac('sha256', "{$id}.{$timestamp}.{$payload}", $secret, true);
    }

    /** Whether one entry is that signature. There are two while the secret of an endpoint is changed. */
    private static function isIn(string $signatures, string $expected): bool
    {
        foreach (explode(' ', $signatures) as $entry) {
            if (str_starts_with($entry, 'v1,') && hash_equals($expected, self::decoded(substr($entry, strlen('v1,'))) ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first header of that name, or an empty text.
     *
     * @param  array<array-key, mixed>  $headers
     */
    private static function header(array $headers, string $name): string
    {
        foreach ($headers as $found => $value) {
            if (strcasecmp((string) $found, $name) === 0) {
                $value = is_array($value) ? $value[0] ?? null : $value;

                return is_string($value) ? $value : '';
            }
        }

        return '';
    }

    /** The bytes that base64 stands for. Null when it is something else, or nothing. */
    private static function decoded(#[\SensitiveParameter] string $base64): ?string
    {
        // PHP alone would also take white space inside it, and one without its `=`.
        $isBase64 = $base64 !== '' && strlen($base64) % 4 === 0 && preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $base64) === 1;

        return $isBase64 ? (string) base64_decode($base64, true) : null;
    }

    /** The event in a body whose signature is good. Only its type decides whether it is one. */
    private static function event(string $id, string $payload): WebhookEvent
    {
        try {
            $body = Json::read($payload);
        } catch (\JsonException) {
            $body = null;
        }
        if (! $body instanceof \stdClass || ! is_string($body->type ?? null)) {
            throw new WebhookException('bad_payload');
        }
        $data = $body->data ?? null;
        $fields = new Fields($body, strict: false);

        return new WebhookEvent(
            $id,
            $body->type,
            $fields->text('timestamp'),
            $fields->mapOrNull('data') ?? [],
            self::part($data, 'ask', Ask::class),
            self::part($data, 'run', Run::class),
        );
    }

    /**
     * An object inside an event. One that cannot be read in full is none: a part of it could say something else.
     *
     * @template T of FromFields
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private static function part(mixed $data, string $name, string $class): ?FromFields
    {
        try {
            return $data instanceof \stdClass ? (new Fields($data))->objectOrNull($name, $class) : null;
        } catch (WrongType) {
            return null;
        }
    }
}
