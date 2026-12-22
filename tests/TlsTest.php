<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\NetworkException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** HTTPS and proxies: the mock of the kit speaks plain HTTP and stands on this computer, so this is seen here only. */
final class TlsTest extends TestCase
{
    private const string KEY = 'bpy_test_example';

    private const array PROXY_VARIABLES = ['http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY'];

    private static string $certificate = '';

    public static function setUpBeforeClass(): void
    {
        self::$certificate = (string) tempnam(sys_get_temp_dir(), 'beepy');
        $command = ['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=127.0.0.1',
            '-addext', 'subjectAltName=IP:127.0.0.1', '-keyout', self::$certificate . '.key', '-out', self::$certificate];
        $openssl = proc_open($command, [2 => ['file', '/dev/null', 'w']], $_);
        if ($openssl === false || proc_close($openssl) !== 0) {
            self::markTestSkipped('needs the openssl command');
        }
        file_put_contents(self::$certificate, file_get_contents(self::$certificate . '.key'), FILE_APPEND);
        unlink(self::$certificate . '.key');
    }

    public static function tearDownAfterClass(): void
    {
        unlink(self::$certificate);
    }

    protected function tearDown(): void
    {
        array_map(putenv(...), self::PROXY_VARIABLES);
    }

    /** A call in a PHP of its own, which trusts the certificate and no other: that setting cannot be changed later. */
    private static function callThatTrusts(string $baseUrl): string
    {
        $code = 'require $argv[1]; try { echo (new Beepy\Beepy("bpy_test_example", $argv[2], maxTries: 1))->key()->get()->id; }'
            . ' catch (Beepy\Exception\NetworkException $error) { echo $error->reason; }';
        $command = [PHP_BINARY, '-d', 'openssl.cafile=' . self::$certificate, '-r', $code, '--', __DIR__ . '/../vendor/autoload.php', $baseUrl];
        $php = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($php);

        return (string) stream_get_contents($pipes[1]);
    }

    public function test_a_trusted_certificate(): void
    {
        $server = new Server(Server::answer('{"id": "key"}'), certificate: self::$certificate);
        self::assertSame('key', self::callThatTrusts("https://{$server->host}"));
        self::assertStringContainsString('Authorization: Bearer ' . self::KEY . "\r\n", $server->requests()[0]);
    }

    public function test_a_certificate_of_another_host(): void
    {
        $server = new Server(Server::answer('{"id": "key"}'), certificate: self::$certificate);
        $url = str_replace('127.0.0.1', 'localhost', "https://{$server->host}");
        self::assertSame(curl_strerror(CURLE_SSL_PEER_CERTIFICATE), self::callThatTrusts($url));
        self::assertSame('', implode('', $server->requests()));
    }

    public function test_a_certificate_nobody_knows(): void
    {
        $server = new Server(Server::answer('{"id": "key"}'), certificate: self::$certificate);
        self::assertSame(curl_strerror(CURLE_SSL_PEER_CERTIFICATE), self::reasonOf("https://{$server->host}"));
        self::assertSame('', implode('', $server->requests()));
    }

    /** @return iterable<array{string}> */
    public static function thisComputer(): iterable
    {
        foreach (['http', 'https'] as $scheme) {
            foreach (['127.0.0.1', 'localhost', 'LOCALHOST', '[::1]'] as $host) {
                yield ["{$scheme}://{$host}:1"];
            }
        }
    }

    #[DataProvider('thisComputer')]
    public function test_no_proxy_hears_of_a_call_to_this_computer(string $baseUrl): void
    {
        $proxy = $this->proxy(Server::answer(''));
        self::assertSame(curl_strerror(CURLE_COULDNT_CONNECT), self::reasonOf($baseUrl));
        self::assertSame([], $proxy->requests());
    }

    public function test_a_proxy_on_the_way_to_the_api_never_sees_the_key(): void
    {
        $proxy = $this->proxy(Server::answer('', '407 Who are you'));
        self::assertNotSame('redirect', self::reasonOf('https://api.example.invalid'));
        self::assertCount(1, $proxy->requests());
        self::assertStringStartsWith('CONNECT api.example.invalid:443 ', $proxy->requests()[0]);
        self::assertStringNotContainsString(self::KEY, $proxy->requests()[0]);
    }

    public function test_what_a_proxy_says_about_the_way_is_not_the_answer(): void
    {
        $proxy = $this->proxy(Server::answer('', '302 Sign in first', 'Location: http://127.0.0.1/'));
        self::assertNotSame('redirect', self::reasonOf('https://api.example.invalid'));
        self::assertCount(1, $proxy->requests());
    }

    private function proxy(string $answer): Server
    {
        $proxy = new Server($answer);
        foreach (self::PROXY_VARIABLES as $name) {
            putenv("{$name}=http://{$proxy->host}");
        }
        putenv('no_proxy');
        putenv('NO_PROXY');

        return $proxy;
    }

    private static function reasonOf(string $baseUrl): string
    {
        try {
            (new Beepy(self::KEY, $baseUrl, maxTries: 1))->key()->get();
        } catch (NetworkException $error) {
            self::assertSame(strtolower($baseUrl), $error->url);

            return $error->reason;
        }
        self::fail('the call did not fail');
    }
}
