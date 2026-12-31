<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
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
        return Models\WorkspaceSetting::query()->toBase()->where('scope', $this->scope);
    }

    private function entries(): Builder
    {
        return Models\DictionaryEntry::query()->toBase()->where('scope', $this->scope);
    }

    public static function welcome(Context $ctx): ?string
    {
        return (new self($ctx))->settings()->value('welcome');
    }

    // Only active values for use by authorized panel actions.
    public function options(string $category): array
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $category)) {
            throw new Denied('invalid_category', 422);
        }

        return $this->entries()->where('category', $category)->where('active', true)->orderBy('position')->orderBy('code')->pluck('label', 'code')->all();
    }

    public function browse(string $resource, array $data): array
    {
        $settings = $this->settings()->first(['welcome', 'page_size']);
        $size = (int) ($settings->page_size ?? 10);
        if ($resource === 'settings') {
            if ($data) {
                throw new Denied('invalid_fields', 422);
            }

            return ['items' => [['welcome' => $settings->welcome ?? Messages::get('welcome'), 'page_size' => $size]]];
        }
        $query = $this->entries();
        if (isset($data['id'])) {
            $query->where('id', $data['id']);
        }
        if (($q = $data['q'] ?? '') !== '') {
            $pattern = '%'.str_replace('_', '!_', $q).'%';
            $query->where(function (Builder $filter) use ($pattern) {
                foreach (['category', 'code', 'label'] as $column) {
                    $filter->orWhereRaw("$column LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }
        $total = $query->count();
        $items = $query->orderBy('category')->orderBy('position')->orderBy('id')->forPage((int) ($data['page'] ?? 1), $size)->get(['id', 'category', 'code', 'label', 'position', 'active'])->map(fn ($row) => ['id' => (int) $row->id, 'category' => $row->category, 'code' => $row->code, 'label' => $row->label, 'position' => (int) $row->position, 'active' => (bool) $row->active])->all();

        return ['items' => $items, 'total' => $total, 'page_size' => $size];
    }

    public function write(string $action, array $data, array &$meta): void
    {
        if ($action === 'settings/edit') {
            $meta['target'] = 'workspace';
            $old = $this->settings()->lockForUpdate()->first(['welcome', 'page_size']);
            $meta['before'] = ['page_size' => $old->page_size ?? 10, 'welcome' => $old->welcome ?? null];
            $meta['after'] = ['page_size' => $data['page_size'], 'welcome' => $data['welcome']];
            Models\WorkspaceSetting::query()->toBase()->updateOrInsert(['scope' => $this->scope], ['welcome' => $data['welcome'], 'page_size' => $data['page_size']]);

            return;
        }
        $fields = ['label' => $data['label'], 'position' => $data['position'], 'active' => $data['active']];
        $meta['after'] = ['position' => $data['position'], 'active' => $data['active']];
        if ($action === 'dictionary/create') {
            $key = ['category' => $data['category'], 'code' => $data['code']];
            if ($this->entries()->where($key)->exists()) {
                throw new Denied('duplicate_code', 409);
            }
            $meta['after'] += ['label' => $data['label'], 'code' => $data['code']];
            $meta['target'] = Models\DictionaryEntry::query()->toBase()->insertGetId(['scope' => $this->scope] + $key + $fields);

            return;
        }
        if ($action !== 'dictionary/edit') {
            throw new Denied('invalid_action');
        }
        $query = $this->entries()->where('id', $data['id']);
        $old = $query->lockForUpdate()->first(['label', 'position', 'active']);
        if (! $old) {
            throw new Denied('entry_unavailable');
        }
        $meta['before'] = ['position' => (int) $old->position, 'active' => (bool) $old->active];
        $meta['before']['label'] = $old->label;
        $meta['after']['label'] = $data['label'];
        $query->update($fields);
    }
}
