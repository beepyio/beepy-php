<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Testing;

use Beepy\Exception\ConfigException;
use Beepy\Exception\WebhookException;
use Beepy\Internal\Json;
use Beepy\Webhook;

/**
 * A webhook event with a real signature, for the test of your endpoint. Each new one has its own `webhook-id`; send the
 * same one twice to see that your endpoint skips an event it has already handled.
 */
final readonly class SignedEvent
{
    /** The raw body. */
    public string $payload;

    /** @var array<string, string> `webhook-id`, `webhook-timestamp` and `webhook-signature`. */
    public array $headers;

    /**
     * Makes an event that happened now.
     *
     * @param  string|false  $secret  The signing secret that your endpoint uses in the test. Make one up.
     * @param  string  $type  Such as `ask.answered`.
     * @param  array<string, mixed>  $data  What the event is about, such as `['ask' => ['id' => ..., 'status' => 'answered']]`.
     *
     * @throws WebhookException With `bad_secret`, when the secret is missing, empty or not base64.
     * @throws ConfigException When the data cannot be written as JSON.
     */
    public function __construct(#[\SensitiveParameter] string|false $secret, string $type, array $data)
    {
        $webhook = new Webhook($secret);
        $id = 'msg_' . bin2hex(random_bytes(12));
        $now = time();
        $this->payload = Json::write(['type' => $type, 'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $now), 'data' => (object) $data]);
        $this->headers = [
            'webhook-id' => $id,
            'webhook-timestamp' => (string) $now,
            'webhook-signature' => 'v1,' . base64_encode($webhook->signature($id, (string) $now, $this->payload)),
        ];
    }
}
