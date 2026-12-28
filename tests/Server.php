<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

/** Starts `play.php` and stops it when nobody holds this object any more. */
final class Server
{
    /** `127.0.0.1:<port>` */
    public readonly string $host;

    private readonly string $log;

    /** @var resource */
    private $process;

    /**
     * @param  string|list<string|int|array{spaces: int}>  $answer  What every connection gets: text, pauses in
     *                                                              milliseconds, and any number of spaces.
     * @param  bool  $read  Whether the request is read before the answer.
     * @param  string|null  $certificate  A file with a certificate and its key, to speak TLS.
     * @param  string|null  $first  What the first connection gets instead.
     * @param  bool  $hold  Whether a connection stays open and silent after its answer, as when the way to the server broke.
     */
    public function __construct(string|array $answer, bool $read = true, ?string $certificate = null, ?string $first = null, bool $hold = false)
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'beepy');
        $steps = array_map(
            static fn(string|int|array $step): array => match (true) {
                is_int($step) => ['sleep_ms' => $step],
                is_string($step) => ['send' => base64_encode($step)],
                default => $step,
            },
            (array) $answer,
        );
        $play = json_encode(['steps' => $steps, 'read' => $read, 'certificate' => $certificate, 'log' => $this->log, 'first' => $first === null ? null : base64_encode($first), 'hold' => $hold], JSON_THROW_ON_ERROR);
        $process = proc_open([PHP_BINARY, __DIR__ . '/play.php', $play], [1 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('the server did not start');
        }
        $this->process = $process;
        $this->host = trim((string) fgets($pipes[1]));
    }

    public function __destruct()
    {
        proc_terminate($this->process);
        proc_close($this->process);
        unlink($this->log);
    }

    /** An answer in full. */
    public static function answer(string $body, string $status = '200 OK', string ...$headers): string
    {
        return implode("\r\n", ["HTTP/1.1 {$status}", ...array_values($headers), 'Content-Length: ' . strlen($body), '', $body]);
    }

    /** @return list<string> The requests that came, each with its body. */
    public function requests(): array
    {
        $lines = file($this->log, FILE_IGNORE_NEW_LINES);

        return array_map(static fn(string $line): string => base64_decode($line), $lines === false ? [] : $lines);
    }
}
