<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use Beepy\Beepy;
use Beepy\Exception\BeepyException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\NetworkException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The options of the client, and that nothing it can be printed as holds the key. */
final class ClientTest extends TestCase
{
    private const string KEY = 'bpy_test_example';

    protected function tearDown(): void
    {
        putenv('BEEPY_API_KEY');
        putenv('BEEPY_API_URL');
        unset($_ENV['BEEPY_API_KEY'], $_ENV['BEEPY_API_URL']);
    }

    /** @return iterable<array{string}> */
    public static function badAddresses(): iterable
    {
        yield from array_map(static fn(string $url): array => [$url], [
            '', ' ', 'api.beepy.io', '//api.beepy.io', 'https://', 'https:///v1', 'ftp://api.beepy.io', 'file:///etc/hosts',
            'http://api.beepy.io', 'http://127.0.0.1.example.com', 'http://localhost.example.com', 'http://127.0.0.2',
            'https://user@api.beepy.io', 'https://user:password@api.beepy.io', 'https://@api.beepy.io',
            'http://localhost@example.com', 'http://localhost:80@example.com', 'http://localhost\\@example.com',
            'https://api.beepy.io?', 'https://api.beepy.io/?a=1', 'https://api.beepy.io#', 'https://api.beepy.io/#a',
            "https://api.beepy.io\n", ' https://api.beepy.io', "https://api.beepy.io/\r\nx-other: 1", "https://api.beepy.io\0",
            'https://api.beepy.io:0', 'https://api.beepy.io:65536', 'https://api.beepy.io:', 'https://api.beepy.io:a',
            'https://api%2ebeepy.io', 'https://bücher.example', 'https://[::1', 'https://a,b',
        ]);
    }

    #[DataProvider('badAddresses')]
    public function test_a_bad_address_is_refused(string $url): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('baseUrl');
        new Beepy(self::KEY, baseUrl: $url);
    }

    /** @return iterable<array{string, string}> */
    public static function goodAddresses(): iterable
    {
        yield ['https://api.beepy.io', 'https://api.beepy.io'];
        yield ['https://api.beepy.io///', 'https://api.beepy.io'];
        yield ['https://proxy.example:8443/beepy/', 'https://proxy.example:8443/beepy'];
        yield ['HTTPS://API.beepy.io', 'HTTPS://API.beepy.io'];
        yield ['http://localhost:8080', 'http://localhost:8080'];
        yield ['http://127.0.0.1', 'http://127.0.0.1'];
        yield ['http://[::1]:8080', 'http://[::1]:8080'];
    }

    #[DataProvider('goodAddresses')]
    public function test_slashes_at_the_end_of_the_address_are_cut(string $url, string $used): void
    {
        self::assertSame(['baseUrl' => $used], (new Beepy(self::KEY, baseUrl: $url))->__debugInfo());
    }

    /** @return iterable<array{string}> */
    public static function badKeys(): iterable
    {
        yield from [[''], [" \r\n\t"], ['bpy_test example'], ["bpy_test\nexample"], ["bpy_test_example\0"], ['bpy_test_exämple'], ["\u{a0}bpy_test"]];
    }

    #[DataProvider('badKeys')]
    public function test_a_bad_key_is_refused_and_not_quoted(string $key): void
    {
        try {
            new Beepy($key);
            self::fail('the key was taken');
        } catch (ConfigException $error) {
            self::assertStringContainsString('apiKey', $error->getMessage());
            self::assertStringNotContainsString('bpy_', Printed::error($error));
        }
    }

    /** @return iterable<array{float}> */
    public static function badTimeLimits(): iterable
    {
        yield from [[0.0], [-1.0], [NAN], [INF], [-INF]];
    }

    #[DataProvider('badTimeLimits')]
    public function test_a_time_limit_is_a_number_above_0(float $timeout): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('timeout');
        new Beepy(self::KEY, timeout: $timeout);
    }

    public function test_the_environment_is_read_only_when_asked(): void
    {
        putenv('BEEPY_API_KEY= ' . self::KEY . "\n");
        putenv('BEEPY_API_URL=https://other.example/');
        self::assertSame(['baseUrl' => 'https://other.example'], Beepy::fromEnv()->__debugInfo());
        self::assertSame(['baseUrl' => 'https://api.beepy.io'], (new Beepy(self::KEY))->__debugInfo());

        putenv('BEEPY_API_URL='); // empty counts as not set
        self::assertSame(['baseUrl' => 'https://api.beepy.io'], Beepy::fromEnv()->__debugInfo());
    }

    public function test_the_environment_may_stand_in_the_env_array(): void
    {
        $_ENV['BEEPY_API_KEY'] = self::KEY;
        $_ENV['BEEPY_API_URL'] = 'https://first.example';
        self::assertSame(['baseUrl' => 'https://first.example'], Beepy::fromEnv()->__debugInfo());

        putenv('BEEPY_API_URL=https://second.example');
        self::assertSame(['baseUrl' => 'https://second.example'], Beepy::fromEnv()->__debugInfo());
    }

    public function test_an_environment_without_a_key_names_the_variable(): void
    {
        putenv('BEEPY_API_KEY= ');
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('BEEPY_API_KEY');
        Beepy::fromEnv();
    }

    public function test_the_key_is_in_nothing_the_client_is_printed_as(): void
    {
        $client = new Beepy(self::KEY);
        foreach ([$client, $client->posts(), $client->asks(), $client->key()] as $object) {
            ob_start();
            var_dump($object, (array) $object);
            print_r($object);
            print_r((array) $object);
            var_export($client->__debugInfo());
            $printed = ob_get_clean() . json_encode($object, JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString(self::KEY, $printed);
        }
    }

    public function test_the_client_cannot_be_written_to_a_queue_or_a_cache(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('not allowed');
        serialize(new Beepy(self::KEY));
    }

    public function test_the_key_is_in_no_trace(): void
    {
        $heard = [];
        $calls = [
            fn() => new Beepy(self::KEY, baseUrl: 'nowhere'),
            fn() => new Beepy(self::KEY, userAgent: "a\nb"),
            fn() => new Beepy(self::KEY, timeout: 0),
            fn() => new Beepy(self::KEY . "\0"),
            fn() => new Beepy('https://api.beepy.io', self::KEY),
            fn() => new Beepy('other', 'https://user:' . self::KEY . '@api.beepy.io'),
            function (): void {
                putenv('BEEPY_API_KEY=' . self::KEY);
                putenv('BEEPY_API_URL=nowhere');
                Beepy::fromEnv();
            },
            fn() => (new Beepy(self::KEY))->posts()->get(''),
            fn() => (new Beepy(self::KEY, 'http://127.0.0.1:1', maxTries: 1))->posts()->create(['title' => 'Deploy finished']),
        ];
        foreach ($calls as $call) {
            try {
                $call();
            } catch (BeepyException $error) {
                $heard[] = $error::class;
                self::assertNotSame([], $error->getTrace()[0]['args'] ?? [], 'this PHP keeps no arguments in a trace');
                self::assertStringNotContainsString(self::KEY, $error . Printed::error($error));
            }
        }
        self::assertSame([...array_fill(0, 8, ConfigException::class), NetworkException::class], $heard);
    }
}
