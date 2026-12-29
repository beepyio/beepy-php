<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The code blocks of the README, unchanged: each runs as a program of its own against the mock API of the shared kit, and
 * PHPStan accepts them at its highest level.
 */
final class ReadmeTest extends TestCase
{
    private const string KEY = 'bpy_test_example';

    private const string SECRET_BYTES = 'example-key-not-a-real-one';

    /** What the webhook block takes from the program around it. */
    private const string RAW_BODY = "\$rawBody = (string) file_get_contents('php://input');\n";

    private static string $folder;

    public static function setUpBeforeClass(): void
    {
        self::$folder = sys_get_temp_dir() . '/beepy-readme-' . bin2hex(random_bytes(6));
        mkdir(self::$folder);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (new \FilesystemIterator(self::$folder) as $file) {
            unlink((string) $file);
        }
        rmdir(self::$folder);
    }

    /** @return array<string, string> The PHP blocks by the heading above them. */
    private static function blocks(): array
    {
        $readme = (string) file_get_contents(__DIR__ . '/../README.md');
        preg_match_all('/^##+ ([^\n]+)\n(?:(?!^##+ ).)*?^```php\n(.*?)^```$/ms', $readme, $found);
        self::assertSame(substr_count($readme, '```php'), count($found[0]), 'a part with two blocks, or a block without a heading');

        return array_combine($found[1], $found[2]);
    }

    /** A program: the block that makes the client, then the one of that part, then what the test adds. */
    private static function program(string $part, string $before = '', string $after = ''): string
    {
        $file = self::$folder . '/' . bin2hex(random_bytes(6)) . '.php';
        $loader = var_export(__DIR__ . '/../vendor/autoload.php', true);
        file_put_contents($file, "<?php\n\ndeclare(strict_types=1);\n\nrequire {$loader};\n\n" . self::blocks()['API key'] . $before . self::blocks()[$part] . $after);

        return $file;
    }

    private static function kit(): string
    {
        $kit = (string) getenv('BEEPY_KIT_DIR');

        return $kit !== '' ? $kit : self::markTestSkipped('needs the kit');
    }

    /** @return array<string, mixed> */
    private static function fixture(string $name): array
    {
        $file = self::kit() . "/fixtures/{$name}.json";
        if (! file_exists($file)) {
            self::markTestSkipped("needs a kit with {$name}");
        }

        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * A `POST` that the mock expects, and its answer.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $respond
     * @return array<string, mixed>
     */
    private static function post(string $path, array $body, array $respond): array
    {
        $key = ['match' => '^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$'];

        return ['request' => ['method' => 'POST', 'path' => $path, 'headers' => ['idempotency-key' => $key], 'json' => $body], 'respond' => $respond];
    }

    /**
     * Runs a program against a mock that expects exactly these requests.
     *
     * @param  list<array<string, mixed>>  $timeline
     * @return array{int, string} The exit code and what it printed.
     */
    private static function play(string $program, array $timeline): array
    {
        $mock = proc_open(['node', __DIR__ . '/mock.mjs', self::kit()], [['pipe', 'r'], ['pipe', 'w']], $pipes);
        self::assertIsResource($mock);
        $userAgent = 'beepy-sdk-php/' . \Beepy\Version::VERSION;
        fwrite($pipes[0], json_encode(['timeline' => $timeline, 'apiKey' => self::KEY, 'userAgent' => $userAgent], JSON_THROW_ON_ERROR) . "\n");
        $url = json_decode((string) fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsString($url);

        $process = proc_open(self::php($program), [1 => ['pipe', 'w'], 2 => ['null']], $output, null, self::environment($url));
        self::assertIsResource($process);
        $printed = (string) stream_get_contents($output[1]);
        $exit = proc_close($process);

        fclose($pipes[0]);
        self::assertSame("[]\n", stream_get_contents($pipes[1]), $printed);
        proc_close($mock);

        return [$exit, $printed];
    }

    /** @return list<string> */
    private static function php(string ...$arguments): array
    {
        return [PHP_BINARY, '-d', 'display_errors=1', '-d', 'html_errors=0', ...array_values($arguments)];
    }

    /** @return array<string, string> */
    private static function environment(string $url): array
    {
        return [...getenv(), 'BEEPY_API_KEY' => self::KEY, 'BEEPY_API_URL' => $url, 'BEEPY_WEBHOOK_SECRET' => 'whsec_' . base64_encode(self::SECRET_BYTES)];
    }

    public function test_every_block_is_tested(): void
    {
        self::assertSame(
            ['API key', 'First post', 'Ask and wait for the answer', 'Show exactly what a yes starts', 'Report a run', 'Check a webhook signature', 'Errors and retries', 'Test your code'],
            array_keys(self::blocks()),
        );
    }

    public function test_first_post(): void
    {
        $timeline = [self::post('/v1/posts', ['title' => 'Deploy finished', 'text' => 'api v2.4.1 is live'], ['status' => 201, 'fixture' => 'post-write-result.created'])];
        $id = self::fixture('post-write-result.created')['id'];
        self::assertSame([0, $id], self::play(self::program('First post', after: 'echo $post->id;'), $timeline));
    }

    /** @return iterable<array{string, string}> */
    public static function answers(): iterable
    {
        yield from [['approve', 'answered true'], ['deny', 'answered false']];
    }

    #[DataProvider('answers')]
    public function test_ask_and_wait_for_the_answer(string $option, string $expected): void
    {
        $ask = self::fixture('ask.answered');
        self::assertIsArray($ask['answer']);
        self::assertIsString($ask['id']);
        $ask['answer']['answers'] = ['confirm' => ['options' => [$option]]];
        $body = [
            'title' => 'Ship v2.4.1 to production?',
            'kind' => 'deploy',
            'expires_in' => 600,
            'questions' => [['key' => 'confirm', 'options' => [
                ['key' => 'approve', 'label' => 'Approve', 'recommended' => true],
                ['key' => 'deny', 'label' => 'Deny'],
            ]]],
        ];
        $timeline = [
            self::post('/v1/asks', $body, ['status' => 201, 'fixture' => 'ask.pending']),
            ['request' => ['method' => 'GET', 'path' => "/v1/asks/{$ask['id']}/wait"], 'respond' => ['status' => 200, 'json' => $ask]],
        ];
        $program = self::program('Ask and wait for the answer', after: 'echo $result->end, " ", var_export($result->approved(), true);');
        self::assertSame([0, $expected], self::play($program, $timeline));
    }

    /** @return iterable<array{array<string, string>, string}> */
    public static function shown(): iterable
    {
        yield 'the same' => [[], '0 answered true'];
        yield 'another command by the time of the answer' => [['runs' => './deploy.sh --env staging'], '0 answered false'];
    }

    /** @param array<string, string> $other */
    #[DataProvider('shown')]
    public function test_show_exactly_what_a_yes_starts(array $other, string $expected): void
    {
        $title = ['title' => 'Deploy to production?'];
        $ask = self::fixture('ask.answered-with-details');
        self::assertIsArray($ask['details']);
        self::assertIsString($ask['id']);
        $body = [
            ...$title,
            'kind' => 'deploy',
            'expires_in' => 600,
            'questions' => [['key' => 'confirm', 'options' => [
                ['key' => 'approve', 'label' => 'Approve', 'recommended' => true],
                ['key' => 'deny', 'label' => 'Deny'],
            ]]],
            'details' => [
                'runs' => './deploy.sh --env production', 'runs_kind' => 'command', 'where' => 'api-prod · /srv/api', 'changes' => '2 tables',
                'permanent' => false, 'tied' => true, 'hidden_parts' => 0,
            ],
        ];
        $timeline = [
            self::post('/v1/asks', $body, ['status' => 201, 'json' => [...self::fixture('ask.with-details'), ...$title]]),
            [
                'request' => ['method' => 'GET', 'path' => "/v1/asks/{$ask['id']}/wait"],
                'respond' => ['status' => 200, 'json' => [...$ask, ...$title, 'details' => [...$ask['details'], ...$other]]],
            ],
        ];
        $program = self::program('Show exactly what a yes starts', after: 'echo $result->end, " ", var_export($result->approvedFor($command, $where), true);');
        self::assertSame($expected, implode(' ', self::play($program, $timeline)));
    }

    public function test_report_a_run(): void
    {
        $id = self::fixture('run.running')['id'];
        self::assertIsString($id);
        $timeline = [
            self::post('/v1/runs', ['run_key' => 'backup:2026-12-22', 'title' => 'Nightly backup', 'step_count' => 3], ['status' => 201, 'fixture' => 'run.running']),
            ['request' => ['method' => 'PATCH', 'path' => "/v1/runs/{$id}", 'json' => ['step_index' => 2, 'step_label' => 'Upload']], 'respond' => ['status' => 202]],
            self::post("/v1/runs/{$id}/end", ['result' => 'succeeded'], ['status' => 200, 'fixture' => 'run.succeeded']),
        ];
        self::assertSame([0, $id], self::play(self::program('Report a run', after: 'echo $run->id;'), $timeline));
    }

    /**
     * @param  array<string, mixed>  $respond
     * @return list<array<string, mixed>>
     */
    private static function deployPost(array $respond): array
    {
        return [self::post('/v1/posts', ['title' => 'Deploy finished'], $respond)];
    }

    public function test_errors_and_retries(): void
    {
        $program = self::program('Errors and retries');
        self::assertSame([0, ''], self::play($program, self::deployPost(['status' => 201, 'fixture' => 'post-write-result.created'])));

        $problem = ['title' => 'Not valid.', 'status' => 422, 'code' => 'validation_failed', 'errors' => [['field' => 'title', 'code' => 'too_long', 'message' => 'Too long.']]];
        [$exit, $printed] = self::play($program, self::deployPost(['status' => 422, 'problem' => $problem]));
        self::assertSame(0, $exit);
        self::assertStringContainsString('[code] => too_long', $printed);

        [$exit, $printed] = self::play($program, self::deployPost(['status' => 403, 'problem' => [...$problem, 'status' => 403, 'code' => 'insufficient_scope']]));
        self::assertSame(255, $exit);
        self::assertStringContainsString('ApiException: insufficient_scope', $printed);
        self::assertStringNotContainsString(self::KEY, $printed);
    }

    /** `getallheaders` is only there behind a web server, so this one runs behind that of PHP. */
    public function test_check_a_webhook_signature(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($listener);
        $host = (string) stream_socket_get_name($listener, false);
        fclose($listener);
        $program = self::program('Check a webhook signature', self::RAW_BODY, 'echo $event->id, " ", $event->type, " ", $event->ask?->status;');
        $server = proc_open(self::php('-S', $host, $program), [2 => ['null']], $pipes, null, self::environment('http://127.0.0.1:1'));
        self::assertIsResource($server);
        try {
            for ($try = 0; $try < 100 && ! ($connection = @stream_socket_client("tcp://{$host}")); $try++) {
                usleep(20_000);
            }
            $body = '{"type":"ask.answered","timestamp":"2026-12-03T04:22:40Z","data":{"ask":{"status":"answered"}}}';
            $time = (string) time();
            $signature = base64_encode(hash_hmac('sha256', "msg_example.{$time}.{$body}", self::SECRET_BYTES, true));
            $send = static fn(string $body): string => (string) file_get_contents("http://{$host}/", false, stream_context_create(['http' => [
                'method' => 'POST',
                'header' => ['Content-Type: application/json', 'webhook-id: msg_example', "webhook-timestamp: {$time}", "webhook-signature: v1,{$signature}"],
                'content' => $body,
                'ignore_errors' => true,
            ]]));
            self::assertSame('msg_example ask.answered answered', $send($body));
            $refused = $send("{$body} ");
            self::assertStringContainsString('WebhookException: the webhook check failed: no_matching_signature', $refused);
            self::assertStringNotContainsString(base64_encode(self::SECRET_BYTES), $refused);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    /** The functions of the block that start with `public` stand in a test class of the reader; here in this one. */
    private static function readersTest(): string
    {
        [$code, $tests] = explode("\npublic function", self::blocks()['Test your code'], 2);
        $loader = var_export(__DIR__ . '/../vendor/autoload.php', true);
        $file = self::$folder . '/DeployTest.php';
        file_put_contents($file, "<?php\n\ndeclare(strict_types=1);\n\nrequire_once {$loader};\n\n{$code}\nfinal class DeployTest extends PHPUnit\Framework\TestCase\n{\npublic function{$tests}}\n");

        return $file;
    }

    /** @return array{int, string} The exit code of PHPUnit and what it prints. */
    private static function runReadersTest(string $file): array
    {
        $process = proc_open(self::php(__DIR__ . '/../vendor/bin/phpunit', '--no-configuration', $file), [1 => ['pipe', 'w']], $pipes, self::$folder);
        self::assertIsResource($process);
        $printed = (string) stream_get_contents($pipes[1]);

        return [proc_close($process), $printed];
    }

    public function test_test_your_code(): void
    {
        [$exit, $printed] = self::runReadersTest(self::readersTest());
        self::assertSame(0, $exit, $printed);
        self::assertStringContainsString('OK (2 tests, 4 assertions)', $printed);
    }

    public function test_a_forgotten_answer_shows_although_the_code_catches_everything(): void
    {
        $file = self::readersTest();
        $code = (string) file_get_contents($file);
        $ask = 'return $beepy->asks()->createAndWait($ask)->approved();';
        self::assertSame([1, 1], [substr_count($code, $ask), substr_count($code, "    \$fake->deny();\n")]);
        file_put_contents($file, str_replace([$ask, "    \$fake->deny();\n"], ["try { {$ask} } catch (\Throwable) { return false; }", ''], $code));
        [$exit, $printed] = self::runReadersTest($file);
        self::assertNotSame(0, $exit, $printed);
        self::assertStringContainsString('Nobody was told how to answer the ask "Ship v2.4.1?".', $printed);
    }

    public function test_phpstan_accepts_every_block(): void
    {
        $files = [];
        foreach (array_keys(self::blocks()) as $part) {
            if ($part === 'Test your code') {
                $files[] = self::readersTest();
            } elseif ($part !== 'API key') {
                $files[] = self::program($part, $part === 'Check a webhook signature' ? self::RAW_BODY : '');
            }
        }
        $command = [PHP_BINARY, __DIR__ . '/../vendor/bin/phpstan', 'analyse', '--no-progress', '--error-format=raw', '--memory-limit=1G', '--configuration', __DIR__ . '/../phpstan.neon.dist', ...$files];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['null']], $pipes);
        self::assertIsResource($process);
        $printed = (string) stream_get_contents($pipes[1]);
        self::assertSame(0, proc_close($process), $printed);
    }
}
