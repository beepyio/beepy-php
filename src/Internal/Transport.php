<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Internal;

use Beepy\Exception\ApiException;
use Beepy\Exception\NetworkException;

/**
 * Sends one request with curl. Nothing is kept between two: no connection, no cookie.
 *
 * @internal
 */
final readonly class Transport
{
    /** No answer of the API comes near it. Without a limit a broken server could fill the memory. */
    public const int LARGEST_BODY = 32 * 1024 * 1024;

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
     *
     * @throws NetworkException
     * @throws ApiException When the body is too large to be an answer of the API, or packed.
     */
    public function exchange(string $method, string $target, array $headers, ?string $body, float $timeout): Answer
    {
        $received = [];
        $isRedirect = false;
        $content = '';
        $isTooLarge = false;
        $options = [
            CURLOPT_URL => $this->address->url . $target,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false, // a redirect would carry the key to another place
            CURLOPT_TIMEOUT_MS => max(1, (int) ceil(min($timeout * 1000, self::LONGEST_MS))), // 0 would be no limit
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SUPPRESS_CONNECT_HEADERS => true, // what a proxy says about the way is not the answer
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $_, string $line) use (&$received, &$isRedirect): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $received = []; // the head before this one only said to go on
                    $isRedirect = preg_match('~^HTTP/[0-9.]+ 3~', $line) === 1;
                    if ($isRedirect) {
                        return 0; // ends the call: nothing after this matters, and it may never come
                    }
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[] = [trim($name), trim($value)];
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $_, string $part) use (&$content, &$isTooLarge): int {
                $isTooLarge = strlen($content) + strlen($part) > self::LARGEST_BODY;
                if ($isTooLarge) {
                    return 0; // ends the call
                }
                $content .= $part;

                return strlen($part);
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
        $isDone = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($isRedirect) {
            throw new NetworkException($this->address->origin, 'redirect');
        }
        $answer = new Answer($status, $received, $content);
        if ($isTooLarge) {
            throw $answer->unreadable();
        }
        if ($isDone === false) {
            throw new NetworkException($this->address->origin, self::reason(curl_errno($curl)));
        }

        if ($content !== '' && ! in_array(strtolower($answer->header('Content-Encoding') ?? ''), ['', 'identity'], true)) {
            throw $answer->unreadable(); // it is packed, which nobody asked for
        }

        return $answer;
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
