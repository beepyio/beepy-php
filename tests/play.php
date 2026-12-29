<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

// The program behind `Server`. It plays the same steps on every connection, or `first` on the first one:
// php play.php '{"steps": [{"send": "<base64>"}, {"sleep_ms": 50}], "read": true, "certificate": null, "log": "<file>", "first": null, "hold": false}'

/** @var array{steps: list<array{send?: string, sleep_ms?: int<0, max>, spaces?: int<0, max>}>, read: bool, certificate: string|null, log: string, first: string|null, hold: bool} $play */
$play = json_decode($argv[1] ?? '', true, 512, JSON_THROW_ON_ERROR);
$context = stream_context_create(['ssl' => ['local_cert' => $play['certificate'] ?? '']]);
$listener = stream_socket_server('tcp://127.0.0.1:0', flags: STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, context: $context);
if ($listener === false) {
    exit(1);
}
echo stream_socket_get_name($listener, false), "\n";
$held = [];

while ($connection = @stream_socket_accept($listener, 30)) {
    if ($play['certificate'] !== null && @stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
        fclose($connection); // the client refused the certificate

        continue;
    }
    if ($play['read']) {
        $request = '';
        $length = null; // of the whole request, known once its head is there
        while (($length === null || strlen($request) < $length) && ($more = fread($connection, 65_536)) !== false && $more !== '') {
            $request .= $more;
            $head = strpos($request, "\r\n\r\n");
            if ($length === null && $head !== false) {
                $length = $head + 4 + (preg_match('/^content-length: ([0-9]+)/im', $request, $found) === 1 ? (int) $found[1] : 0);
            }
        }
        file_put_contents($play['log'], base64_encode($request) . "\n", FILE_APPEND);
    }
    $steps = $play['first'] === null ? $play['steps'] : [['send' => $play['first']]];
    $play['first'] = null;
    foreach ($steps as $step) {
        usleep(($step['sleep_ms'] ?? 0) * 1000);
        if (@fwrite($connection, base64_decode($step['send'] ?? '') . str_repeat(' ', $step['spaces'] ?? 0)) === false) {
            break; // the client went away, as it should after a time-out
        }
    }
    if ($play['hold']) {
        $held[] = $connection; // open, and nobody reads from it or writes to it any more

        continue;
    }
    fclose($connection);
}
