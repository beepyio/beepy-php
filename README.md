<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/beepyio/beepy-php/main/.github/assets/beepy-php-banner-dark.svg">
    <img alt="beepy. and the PHP logo, then the command composer require beepyio/beepy" src="https://raw.githubusercontent.com/beepyio/beepy-php/main/.github/assets/beepy-php-banner-light.svg" width="560">
  </picture>
</p>

<p align="center">
  <strong>Get a ping on your phone when your PHP app needs you.</strong><br>
  Send posts and asks to yourself and your team in the Beepy mobile app.
</p>

<p align="center">
  <a href="https://packagist.org/packages/beepyio/beepy"><img alt="packagist version" src="https://img.shields.io/packagist/v/beepyio/beepy?label=packagist&color=264D83&style=flat-square&labelColor=13253D"></a>
  <a href="https://github.com/beepyio/beepy-php/actions/workflows/ci.yml"><img alt="CI" src="https://github.com/beepyio/beepy-php/actions/workflows/ci.yml/badge.svg?branch=main"></a>
  <a href="https://github.com/beepyio/beepy-php/blob/main/LICENSE"><img alt="License: MIT" src="https://img.shields.io/badge/license-MIT-545B65?style=flat-square&labelColor=13253D"></a>
</p>

<p align="center">
  <a href="https://docs.beepy.io/sdks/php">Docs</a> ·
  <a href="https://docs.beepy.io/api">API reference</a> ·
  <a href="https://app.beepy.io">Web dashboard</a> ·
  <a href="https://beepy.io/support">Support</a>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/beepyio/beepy-php/main/.github/assets/beepy-sdk-ask-story-dark.png">
    <img alt="An ask in Beepy: Ship v2.4.1 to production? Approve: approved by Dana Whitfield after 42s, the deploy runs. Deny: denied by Dana Whitfield after 1m 5s, nothing is deployed." src="https://raw.githubusercontent.com/beepyio/beepy-php/main/.github/assets/beepy-sdk-ask-story-light.png" width="584">
  </picture>
</p>

## Install

```sh
composer require beepyio/beepy
```

You need PHP 8.3 or newer and the **Beepy mobile app** on your phone ([App Store](https://apps.apple.com/app/beepy/id6846029689) · [Google Play](https://play.google.com/store/apps/details?id=io.beepy.app)). In a Laravel app, use [`beepyio/beepy-laravel`](https://github.com/beepyio/beepy-laravel).

## API key

Make a key in the [web dashboard](https://app.beepy.io), in the channel's settings under **Credentials**. Keep it in the environment variable `BEEPY_API_KEY`, never in code. To send an ask and wait for its answer, the key needs the permissions `asks:write` and `own:read`.

```php
use Beepy\Beepy;
use Beepy\Webhook;

$beepy = Beepy::fromEnv();
```

## First post

```php
$post = $beepy->posts()->create(['title' => 'Deploy finished', 'text' => 'api v2.4.1 is live']);
```

It reaches your Beepy workspace, not your own app's users. To reach your app's own users, with their consent, there is [Beepy Connect](https://docs.beepy.io/connect). A key for several channels and no default channel also needs `channel_id`. Array keys go to the API as you type them, so check their spelling.

## Ask and wait for the answer

```php
$result = $beepy->asks()->createAndWait([
    'title' => 'Ship v2.4.1 to production?',
    'kind' => 'deploy',
    'expires_in' => 600,
    'questions' => [['key' => 'confirm', 'options' => [
        ['key' => 'approve', 'label' => 'Approve', 'recommended' => true],
        ['key' => 'deny', 'label' => 'Deny'],
    ]]],
], timeout: 600);
if ($result->approved()) { /* deploy */ }
```

Asks need a paid plan (Pro or higher).

`approved()` is true only for **Approve**. Deny, no answer, an expired or canceled ask: all false. Always call it, never `if ($result)`: PHP takes every object as true, even after a Deny. A stand-in's answer and a test key's answer count too: check `answered_as` and `source` in `$result->ask->answer` when they must not. An idempotency key of your own belongs to one ask: a used one returns the old ask with its old answer. Wait for an answer in a script or a worker, not inside a web request.

### Show exactly what a yes starts

With `details` the ask shows what will run, letter for letter, and where. `approvedFor()` is true only for a yes to exactly that:

```php
$command = './deploy.sh --env production';
$where = 'api-prod · /srv/api';

$result = $beepy->asks()->createAndWait([
    'title' => 'Deploy to production?',
    'kind' => 'deploy',
    'expires_in' => 600,
    'questions' => [['key' => 'confirm', 'options' => [
        ['key' => 'approve', 'label' => 'Approve', 'recommended' => true],
        ['key' => 'deny', 'label' => 'Deny'],
    ]]],
    'details' => [
        'runs' => $command,
        'runs_kind' => 'command',
        'where' => $where,
        'changes' => '2 tables',
        'permanent' => false,
        'tied' => true,
        'hidden_parts' => 0,
    ],
], timeout: 600);
if ($result->approvedFor($command, $where)) { /* start exactly this command, once */ }
```

- **Compare with what you are about to start**, right before you start it, not with what the ask holds. When the command has changed since, ask again, with the ID of the old ask in `replaces` of the `details`. The old ask then has `changed`, and `approvedFor()` is false for it.
- **Every doubt is a no:** an ask without `details`, one more space, a `where` that only one side names.
- **`'tied' => true` is your promise** that you start only what `runs` and `where` show, once. Beepy cannot check it, and the SDK does not know whether a yes was used before.
- **Hide secrets yourself:** put `…` in the place of each and count them in `hidden_parts`, then compare with that same text. Never hide what a shell acts on. Beepy refuses the keys it recognizes, but no filter finds every secret.
- `text` cannot be sent with `details`: Beepy writes it, for apps that do not show the details yet.

When Beepy does not show exactly the `details` you sent, for example an API that does not know them yet, `create` and `createAndWait` cancel the ask and throw a `DetailsException` (its `$errorCode` is `details_not_shown`). Its `$ask` is the ask after the cancel; if that is still `pending`, the cancel failed and the ask may be open in Beepy.

## Report a run

Report a job's progress, from start to end. Like asks, runs need a paid plan (Pro or higher). Use `$run->id`, as here: a key for several channels cannot use the `run_key` in its place.

```php
$run = $beepy->runs()->start(['run_key' => 'backup:2026-12-22', 'title' => 'Nightly backup', 'step_count' => 3]);
$beepy->runs()->update($run->id, ['step_index' => 2, 'step_label' => 'Upload']);
$beepy->runs()->end($run->id, ['result' => 'succeeded']);
```

## Check a webhook signature

Beepy signs every webhook event. Check the raw body before you parse it. An event can arrive more than once: skip a `webhook-id` you have already handled. `$rawBody` is what `file_get_contents('php://input')` returns.

```php
$event = (new Webhook(getenv('BEEPY_WEBHOOK_SECRET')))->verify($rawBody, getallheaders());  // throws WebhookException
```

## Errors and retries

Calls are tried up to 3 times with the same idempotency key when another try can help. A quota and other `4xx` errors come back at once. When the API sends no response, as after a timeout, the error is a `NetworkException`.

```php
use Beepy\Exception\ApiException;

try {
    $beepy->posts()->create(['title' => 'Deploy finished']);
} catch (ApiException $error) {
    if ($error->errorCode === 'validation_failed') {
        print_r($error->problem?->errors);
    } else {
        throw $error;
    }
}
```

## Test your code

Test your code with no network, no API key and no real wait. Give it `$fake->client` and say what the person answers. Here with PHPUnit; the two `test…` methods go into your test class.

```php
use Beepy\Beepy;
use Beepy\Testing\FakeBeepy;

function deploy(Beepy $beepy, string $version): bool
{
    $options = [['key' => 'approve', 'label' => 'Approve'], ['key' => 'deny', 'label' => 'Deny']];
    $ask = ['title' => "Ship {$version}?", 'questions' => [['key' => 'confirm', 'options' => $options]]];
    return $beepy->asks()->createAndWait($ask)->approved();
}

public function testApproved(): void
{
    $fake = new FakeBeepy();
    $fake->approve();
    $this->assertTrue(deploy($fake->client, 'v2.4.1'));
    $this->assertSame('Ship v2.4.1?', $fake->sentAsks()[0]['title']);
}

public function testDenied(): void
{
    $fake = new FakeBeepy();
    $fake->deny();
    $this->assertFalse(deploy($fake->client, 'v2.4.1'));
    $this->assertCount(1, $fake->sentAsks());
}
```

An ask without an answer in the script fails the test. If your code catches that error, the last line of `testDenied` still reports it. A line of the script that no ask took is not reported, so check `$fake->sentAsks()` too. There are also `expire()`, `noAnswer()`, `fail($status, $code)` and `noNetwork()`.

To try the real API, use a test key (`bpy_test_…`) with `test_outcome`.

## Versions and support

PHP 8.3, 8.4, 8.5 and 8.6. An old version is dropped only in a minor release. While the version starts with 0, a minor release may also change a name; the changelog says when.

- **Docs:** [PHP](https://docs.beepy.io/sdks/php) · [API reference](https://docs.beepy.io/api) · [Webhooks](https://docs.beepy.io/api/webhooks)
- **Help:** [Beepy support](https://beepy.io/support) for your account or delivery; [issues](https://github.com/beepyio/beepy-php/issues) for a bug in this SDK.
- **Security:** report problems privately, as [`SECURITY.md`](https://github.com/beepyio/beepy-php/blob/main/SECURITY.md) describes.
- **Privacy and terms:** [Privacy Policy](https://beepy.io/privacy) · [Terms of Service](https://beepy.io/terms)
- **License:** [MIT](https://github.com/beepyio/beepy-php/blob/main/LICENSE). The Beepy name and logos are trademarks of Joystery Ltd and are not covered by it. PHP logo by Colin Viebrock, [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Beepy is not affiliated with the PHP project.
