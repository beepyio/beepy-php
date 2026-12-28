<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Kit;

use Beepy\Beepy;
use Beepy\Exception\ApiException;
use Beepy\Exception\BeepyException;
use Beepy\Exception\ConfigException;
use Beepy\Exception\DetailsException;
use Beepy\Exception\NetworkException;
use Beepy\Exception\WebhookException;
use Beepy\Internal\Answer;
use Beepy\Internal\Clock;
use Beepy\Model\Ask;
use Beepy\Testing\FakeBeepy;
use Beepy\Testing\SentRequest;
use Beepy\Testing\SignedEvent;
use Beepy\Version;
use Beepy\WaitResult;
use Beepy\Webhook;

/**
 * Reads one call per line, passes it to the SDK, and writes back what came. It judges nothing.
 *
 * @phpstan-type Op array{op: string, on?: list<string>, arguments: list<array{name: string, in: string}>, names: array{php: array{access: non-empty-list<string>}}}
 * @phpstan-type Line array{script?: string, read?: string, op?: string, args?: \stdClass}
 * @phpstan-type Call array{id: string, base_url: string, kit_url: string, client: array{api_key: string, timeout_s?: int|float, max_tries?: int, user_agent?: string}, now_ms: int|float, op: string, args: array<string, mixed>}
 */
final class KitDriver
{
    private const array CLIENT_OPTIONS = ['timeout_s' => 'timeout', 'max_tries' => 'maxTries', 'user_agent' => 'userAgent'];

    private const array CALL_OPTIONS = ['timeout_s' => 'timeout', 'idempotency_key' => 'idempotencyKey'];

    /** Properties that are not fields of the API. */
    private const array NOT_THE_APIS = ['extra' => true, 'replayed' => true];

    /** @var array<string, Op> By name. */
    private array $ops = [];

    /** @var array<string, string> The names of the lines and the lists of the test helper, by the kit's. */
    private array $testing = [];

    /** @var array<string, true> The fields that hold a JSON object of any names, as `Type.field`. */
    private array $maps = [];

    public function __construct(string $kitFolder)
    {
        /** @var array{ops: list<Op>, testing: array{script: list<array{name: string, php: string}>, reads: list<array{name: string, php: string}>}} $interface */
        $interface = self::file("{$kitFolder}/interface/interface.json");
        foreach ($interface['ops'] as $op) {
            $this->ops[$op['op']] = $op;
        }
        foreach ([...$interface['testing']['script'], ...$interface['testing']['reads']] as $name) {
            $this->testing[$name['name']] = rtrim($name['php'], '()');
        }
        /** @var array{returned: list<array{name: string, fields: list<array{name: string, type: string}>}>, ours: list<array{name: string, fields: list<array{name: string, type: string}>}>} $models */
        $models = self::file("{$kitFolder}/interface/models.json");
        foreach ([...$models['returned'], ...$models['ours']] as $model) {
            foreach ($model['fields'] as $field) {
                if (str_starts_with($field['type'], 'map<')) {
                    $this->maps["{$model['name']}.{$field['name']}"] = true;
                }
            }
        }
    }

    /**
     * Answers every line with one line.
     *
     * @param  resource  $input
     * @param  resource  $output
     */
    public function run($input, $output): int
    {
        while (($line = fgets($input)) !== false) {
            // Objects of the caller's own data stay objects, so `{}` does not turn into `[]`.
            $message = json_decode($line, false, 512, JSON_THROW_ON_ERROR);
            $message = $message instanceof \stdClass ? get_object_vars($message) : [];
            $answer = ($message['cmd'] ?? null) === 'hello' ? $this->hello() : $this->answer($message);
            fwrite($output, json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
            fflush($output);
        }

        return 0;
    }

    /** @return array<string, mixed> */
    private function hello(): array
    {
        $client = new Beepy('bpy_test_example');
        $built = array_filter($this->ops, static function (array $op) use ($client): bool {
            $access = $op['names']['php']['access'];
            if (($op['on'] ?? []) === ['testing']) {
                return class_exists("Beepy\\Testing\\{$access[0]}");
            }
            foreach ($op['on'] ?? [] as $on) {
                if (! method_exists("Beepy\\Model\\{$on}", $access[0]) && ! method_exists("Beepy\\{$on}", $access[0])) {
                    return false;
                }
            }

            return isset($op['on']) || self::method($client, $access) !== null;
        });

        return ['sdk' => 'php', 'version' => Version::VERSION, 'protocol' => 1, 'ops' => array_keys($built)];
    }

    /**
     * @param  array<array-key, mixed>  $message
     * @return array<string, mixed>
     */
    private function answer(array $message): array
    {
        $retries = [];
        $onRetry = function (BeepyException $error, float $wait, int $nextTry) use (&$retries): void {
            $heard = array_intersect_key($this->error($error), ['type' => 1, 'status' => 1, 'code' => 1, 'reason' => 1]);
            $retries[] = [...$heard, 'wait_s' => $wait, 'next_try' => $nextTry];
        };
        foreach (['client', 'args'] as $name) {
            $message[$name] = $message[$name] instanceof \stdClass ? get_object_vars($message[$name]) : [];
        }
        /** @var Call $message */
        return ['id' => $message['id'], ...$this->outcome(fn(): mixed => $this->call($message, $onRetry)), 'retries' => $retries];
    }

    /**
     * What came of one call.
     *
     * @param  \Closure(): mixed  $call
     * @return array<string, mixed>
     */
    private function outcome(\Closure $call): array
    {
        try {
            $result = $call();
        } catch (\Throwable $error) {
            $extra = match (true) {
                $error instanceof DetailsException => $error->ask->extra,
                $error instanceof ApiException => $error->problem?->extra,
                default => null,
            };

            return ['ok' => false, 'error' => $this->error($error), 'extra_keys' => array_keys($extra ?? [])];
        }
        $holder = $result instanceof WaitResult ? $result->ask : $result;
        $extra = is_object($holder) ? get_object_vars($holder)['extra'] ?? [] : [];

        return [
            'ok' => true,
            'result' => $this->written($result),
            ...(is_object($result) && property_exists($result, 'replayed') ? ['replayed' => $result->replayed] : []),
            'extra_keys' => is_array($extra) ? array_keys($extra) : [],
        ];
    }

    /** @param Call $message */
    private function call(array $message, \Closure $onRetry): mixed
    {
        if ($message['op'] === 'testing.fake') {
            return $this->fake($message['args']['steps']);
        }
        if ($message['op'] === 'testing.signed_event') {
            /** @var array{secret: string, type: string, data: \stdClass} $args */
            $args = $message['args'];
            /** @var array<string, mixed> $data */
            $data = get_object_vars($args['data']);

            return new SignedEvent($args['secret'], $args['type'], $data);
        }
        $options = [];
        foreach (self::CLIENT_OPTIONS as $given => $name) {
            if (array_key_exists($given, $message['client'])) {
                $options[$name] = $message['client'][$given];
            }
        }
        $client = new Beepy($message['client']['api_key'], $message['base_url'], ...$options, onRetry: $onRetry);
        $clock = new KitClock($message['kit_url'], (float) $message['now_ms']);
        self::setClock($client, $clock);

        return $this->callOn($client, $clock, $message['op'], $message['args']);
    }

    /** @param array<string, mixed> $args */
    private function callOn(Beepy $client, ?Clock $clock, string $name, array $args): mixed
    {
        $op = $this->ops[$name] ?? null;
        $on = match (true) {
            $op === null, ! isset($op['on']) => $client,
            $op['on'] === ['Webhook'] && $clock !== null => self::webhook($args, $clock),
            default => self::holder($args),
        };
        $method = $op === null ? null : self::method($on, $op['names']['php']['access']);
        if ($op === null || $method === null) {
            throw new \LogicException("no op {$name}");
        }

        return $method(...self::arguments($op, $args));
    }

    /**
     * A whole test on one fake.
     *
     * @return list<array<string, mixed>> What came of each line.
     */
    private function fake(mixed $lines): array
    {
        $fake = new FakeBeepy();
        $outcomes = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            /** @var Line $line */
            $line = $line instanceof \stdClass ? get_object_vars($line) : [];
            $outcomes[] = $this->outcome(fn(): mixed => $this->line($fake, $line, $outcomes));
        }

        return $outcomes;
    }

    /**
     * @param  Line  $line
     * @param  list<array<string, mixed>>  $outcomes  Of the lines before this one.
     */
    private function line(FakeBeepy $fake, array $line, array $outcomes): mixed
    {
        /** @var array<string, mixed> $args */
        $args = array_map(static fn(mixed $value): mixed => self::filled($value, $outcomes), get_object_vars($line['args'] ?? new \stdClass()));
        if (isset($line['op'])) {
            return $this->callOn($fake->client, null, $line['op'], $args);
        }
        $method = [$fake, $this->testing[$line['script'] ?? $line['read'] ?? ''] ?? ''];
        if (! is_callable($method)) {
            throw new \LogicException('a line that is no line');
        }

        return $method(...array_map(static fn(mixed $value): mixed => $value instanceof \stdClass ? get_object_vars($value) : $value, array_values($args)));
    }

    /**
     * A value, or what an earlier line returned where the value says so.
     *
     * @param  list<array<string, mixed>>  $outcomes
     */
    private static function filled(mixed $value, array $outcomes): mixed
    {
        if (! $value instanceof \stdClass || ! is_int($value->result_of ?? null)) {
            return $value;
        }
        $found = $outcomes[$value->result_of - 1]['result'] ?? null;
        foreach (is_string($value->field ?? null) ? explode('.', $value->field) : [] as $name) {
            $found = $found instanceof \stdClass ? $found->{$name} ?? null : null;
        }

        return $found ?? throw new \LogicException('that line returned nothing');
    }

    /**
     * The ask or the result that a call without a request is made on. The arguments keep what is for the method.
     *
     * @param  array<string, mixed>  $args
     */
    private static function holder(array &$args): Ask|WaitResult
    {
        $result = $args['result'] ?? null;
        $sent = $result instanceof \stdClass ? $result->ask : $args['ask'] ?? null;
        $ask = (new Answer(200, [], json_encode($sent, JSON_THROW_ON_ERROR)))->read(Ask::class);
        unset($args['ask'], $args['result']);
        if (! $result instanceof \stdClass) {
            return $ask;
        }

        return new WaitResult($ask, is_string($result->end) ? $result->end : throw new \LogicException('a result without an end'));
    }

    /**
     * The check that the call is made on. The arguments keep what is for the method.
     *
     * @param  array<string, mixed>  $args
     */
    private static function webhook(array &$args, Clock $clock): Webhook
    {
        ['secret' => $secret, 'tolerance_s' => $tolerance] = $args + ['secret' => null, 'tolerance_s' => null];
        unset($args['secret'], $args['tolerance_s']);
        if (! is_string($secret)) {
            throw new \LogicException('a webhook check without a secret');
        }
        $webhook = is_int($tolerance) || is_float($tolerance) ? new Webhook($secret, tolerance: $tolerance) : new Webhook($secret);
        (function () use ($clock): void {
            $this->now = $clock->now(...);
        })->call($webhook);

        return $webhook;
    }

    /**
     * The method at the end of the way that the kit names. The steps before it are methods without arguments.
     *
     * @param  non-empty-list<string>  $access
     */
    private static function method(object $start, array $access): ?\Closure
    {
        $method = null;
        foreach ($access as $name) {
            $on = $method === null ? $start : $method();
            $method = [$on, $name];
            if (! is_object($on) || ! is_callable($method)) {
                return null;
            }
            $method = $method(...);
        }

        return $method;
    }

    /**
     * The arguments of the method in their order, by name from the first one that is left out, then the options of the
     * call.
     *
     * @param  Op  $op
     * @param  array<string, mixed>  $args
     * @return array<array-key, mixed>
     */
    private static function arguments(array $op, array $args): array
    {
        $arguments = [];
        $inOrder = true;
        foreach ($op['arguments'] as ['name' => $name, 'in' => $in]) {
            if (! array_key_exists($name, $args)) {
                $inOrder = false;

                continue;
            }
            $value = $args[$name];
            $isArray = in_array($in, ['body', 'query'], true) || in_array($name, ['query', 'headers'], true);
            $arguments[$inOrder ? count($arguments) : self::CALL_OPTIONS[$name] ?? $name] = $isArray && $value instanceof \stdClass ? get_object_vars($value) : $value;
            unset($args[$name]);
        }
        foreach ($args as $name => $value) {
            $arguments[self::CALL_OPTIONS[$name] ?? throw new \LogicException("no argument {$name}")] = $value;
        }

        return $arguments;
    }

    /** The hook for the time is not public, so it is reached from inside. */
    private static function setClock(Beepy $client, Clock $clock): void
    {
        (function () use ($clock): void {
            $this->http->clock = $clock;
        })->call($client);
    }

    /** An object with the API's names, from its typed properties and its `extra`. */
    private function written(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->written(...), $value);
        }
        if (! is_object($value) || $value instanceof \stdClass) {
            return $value;
        }
        $type = (new \ReflectionClass($value))->getShortName();
        $properties = get_object_vars($value);
        if ($value instanceof SentRequest && $value->json === []) {
            $properties['json'] = new \stdClass(); // a body is always an object
        }
        $fields = [];
        foreach (array_diff_key($properties, self::NOT_THE_APIS) as $name => $field) {
            $written = $this->written($field);
            $fields[$name] = is_array($written) && isset($this->maps["{$type}.{$name}"]) ? (object) $written : $written;
        }

        return (object) [...$fields, ...(is_array($properties['extra'] ?? null) ? $properties['extra'] : [])];
    }

    /** @return array<string, mixed> */
    private function error(\Throwable $error): array
    {
        $message = $error->getMessage();

        return match (true) {
            // It is an API error too, so it is looked for first.
            $error instanceof DetailsException => [
                'type' => 'details',
                'message' => $message,
                'status' => $error->status,
                'code' => $error->errorCode,
                'request_id' => $error->request_id,
                'ask' => $this->written($error->ask),
            ],
            $error instanceof ApiException => [
                'type' => 'api',
                'message' => $message,
                'status' => $error->status,
                'code' => $error->errorCode,
                'problem' => $this->written($error->problem),
                'request_id' => $error->request_id,
                'retry_after_s' => $error->retry_after_s,
            ],
            $error instanceof NetworkException => ['type' => 'network', 'message' => $message, 'url' => $error->url, 'reason' => $error->reason],
            $error instanceof WebhookException => ['type' => 'webhook', 'message' => $message, 'reason' => $error->reason],
            $error instanceof ConfigException => ['type' => 'config', 'message' => $message],
            $error instanceof \AssertionError => ['type' => 'mistake', 'message' => $message],
            default => ['type' => 'driver', 'message' => $error::class . ": {$message}"],
        };
    }

    private static function file(string $path): mixed
    {
        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }
}
