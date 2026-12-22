<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\NetworkException;

/**
 * Sends one request with curl. Nothing is kept between two: no connection, no cookie.
 *
 * @internal
 */
final readonly class Transport
{
    private const int LONGEST_MS = 2_147_483_647;

    /** Printed, exported or written into a trace, it does not show the key. */
    private \SensitiveParameterValue $apiKey;

    public function __construct(private Address $address, #[\SensitiveParameter] string $apiKey)
    {
        $this->apiKey = new \SensitiveParameterValue($apiKey);
    }

    /**
     * @param  non-empty-string  $method
     * @param  non-empty-string  $target  The path and the query.
     * @param  list<string>  $headers
     * @param  non-empty-string|null  $body
     * @param  float  $timeout  Seconds for the whole exchange: connecting, sending and reading.
     */
    public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer
    {
        $received = [];
        $options = [
            CURLOPT_URL => $this->address->url . $target,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false, // a redirect would carry the key to another place
            CURLOPT_TIMEOUT_MS => max(1, (int) ceil(min($timeout * 1000, self::LONGEST_MS))), // 0 would be no limit
            CURLOPT_NOSIGNAL => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $_, string $line) use (&$received): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $received = []; // the head before this one was a proxy's, or said to go on
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[] = [trim($name), trim($value)];
                }

                return strlen($line);
            },
        ];
        if ($this->address->isThisComputer) {
            $options[CURLOPT_PROXY] = ''; // over plain http a proxy could read the key
        }
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
            $headers[] = 'Content-Type: application/json';
        } elseif ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true; // else curl waits for the body that the head speaks of
        } elseif ($method !== 'GET' && $method !== 'DELETE') {
            $options[CURLOPT_POSTFIELDS] = ''; // sends "Content-Length: 0", which some servers ask for
            $headers[] = 'Content-Type:';
        }
        $headers[] = 'Expect:'; // else curl waits a second before it sends a large body

        $curl = curl_init();
        if ($curl === false) {
            throw new NetworkException($this->address->origin, 'curl cannot start');
        }
        curl_setopt_array($curl, $options);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [...$headers, $this->authorization()]);
        $content = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status >= 300 && $status < 400) {
            throw new NetworkException($this->address->origin, 'redirect');
        }
        if (! is_string($content)) {
            throw new NetworkException($this->address->origin, self::reason(curl_errno($curl)));
        }

        return new Answer($status, $received, $content);
    }

    private function authorization(): string
    {
        /** @var string $apiKey */
        $apiKey = $this->apiKey->getValue();

        return "Authorization: Bearer {$apiKey}";
    }

    /** The fixed text of curl for an error. Its longer text can quote what was sent or received. */
    private static function reason(int $error): string
    {
        return $error === CURLE_OPERATION_TIMEDOUT ? 'timeout' : curl_strerror($error) ?? "curl error {$error}";
    }
}
