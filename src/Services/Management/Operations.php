<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Database\Query\Builder;

final class Operations
{
    private string $scope;

    public function __construct(Context $ctx)
    {
        $this->scope = Catalog::scope($ctx->panel, $ctx->subject);
    }

    private function settings(): Builder
    {
        return Models\Management\WorkspaceSetting::query()->toBase()->where('scope', $this->scope);
    }

    public static function welcome(Context $ctx): ?string
    {
        return (new self($ctx))->settings()->value('welcome');
    }

    public function browse(array $data): array
    {
        $settings = $this->settings()->first(['welcome', 'page_size']);
        $size = (int) ($settings->page_size ?? 10);
        if ($data) {
            throw new Denied('invalid_fields', 422);
        }

        return ['items' => [['welcome' => $settings->welcome ?? Messages::get('welcome'), 'page_size' => $size]]];
    }

    public function write(array $data, array &$meta): void
    {

        $meta['target'] = 'workspace';
        $old = $this->settings()->lockForUpdate()->first(['welcome', 'page_size']);
        $meta['before'] = ['page_size' => $old->page_size ?? 10, 'welcome' => $old->welcome ?? null];
        $data['page_size'] ??= $old->page_size ?? 10;
        $meta['after'] = ['page_size' => $data['page_size'], 'welcome' => $data['welcome']];
        Models\Management\WorkspaceSetting::query()->toBase()->updateOrInsert(['scope' => $this->scope], ['welcome' => $data['welcome'], 'page_size' => $data['page_size']]);
    }
}
