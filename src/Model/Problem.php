<?php

// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Joystery Ltd

declare(strict_types=1);

namespace Beepy\Model;

use Beepy\Internal\Fields;
use Beepy\Internal\FromFields;

/** What the API says about an error. */
final readonly class Problem implements FromFields
{
    /** A URL that names the kind of error. There may be no page behind it. */
    public string $type;

    /** A short text for developers. */
    public string $title;

    /** The HTTP status. */
    public int $status;

    /** More about this one error. */
    public ?string $detail;

    /** What to tell errors apart by. */
    public string $code;

    /** Names this request when you contact support. */
    public string $request_id;

    /** @var list<FieldError>|null With `validation_failed`: what is wrong with each field. */
    public ?array $errors;

    /** With `limit_exceeded` and `plan_required`: which limit it is. */
    public ?string $limit_key;

    /** How much the limit allows. */
    public ?int $limit;

    /** How much of it is used. */
    public ?int $used;

    /** When the limit starts again. */
    public ?string $resets_at;

    /** The seconds to wait before another try. */
    public ?int $retry_after_s;

    /** With `feature_paused`: what is switched off. */
    public ?string $surface;

    /** With `feature_paused`: `global`, or `workspace` when it is for this workspace only. */
    public ?string $scope;

    /** The ask as it is now, when it could not be cancelled. */
    public ?Ask $ask;

    /** With `upgrade_required`: the Beepy client that is too old. */
    public ?string $platform;

    /** With `upgrade_required`: the lowest version that still works. */
    public ?string $min_version;

    /** With `upgrade_required`: the newest version. */
    public ?string $latest_version;

    /** With `upgrade_required`: where to update. */
    public ?string $store_url;

    /** @var array<string, mixed> Fields the API sent that this release does not know. */
    public array $extra;

    /** @internal */
    public function __construct(Fields $from)
    {
        $this->type = $from->text('type');
        $this->title = $from->text('title');
        $this->status = $from->number('status');
        $this->detail = $from->textOrNull('detail');
        $this->code = $from->text('code');
        $this->request_id = $from->text('request_id');
        $this->errors = $from->objectsOrNull('errors', FieldError::class);
        $this->limit_key = $from->textOrNull('limit_key');
        $this->limit = $from->numberOrNull('limit');
        $this->used = $from->numberOrNull('used');
        $this->resets_at = $from->textOrNull('resets_at');
        $this->retry_after_s = $from->numberOrNull('retry_after_s');
        $this->surface = $from->textOrNull('surface');
        $this->scope = $from->textOrNull('scope');
        $this->ask = $from->objectOrNull('ask', Ask::class);
        $this->platform = $from->textOrNull('platform');
        $this->min_version = $from->textOrNull('min_version');
        $this->latest_version = $from->textOrNull('latest_version');
        $this->store_url = $from->textOrNull('store_url');
        $this->extra = $from->extra();
    }
}
