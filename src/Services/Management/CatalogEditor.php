<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Illuminate\Support\Facades\DB;

final class CatalogEditor
{
    public function __construct(private readonly ManagementAccess $access) {}

    public function settings(string $resource, array $data): void
    {
        $item = $this->access->panel['catalog'][$resource][$data['id']] ?? null;
        if (! $item || ($resource === 'permissions' && ($item['reserved'] || (! $this->access->superAdmin && ! in_array($data['id'], $this->access->ordinary, true))))) {
            throw new Denied('unmanaged_definition');
        }
        if ($this->access->remote !== null && $resource === 'permissions' && ! preg_match('/^permission\.[a-zA-Z][a-zA-Z0-9_-]*$/D', $data['label'])) {
            throw new Denied('invalid_fields', 422);
        }
        if ($resource === 'menus' && $data['id'] === '_/access/menus' && ! $data['active']) {
            throw new Denied('unmanaged_definition');
        }
        $this->access->meta['before'] = $item;
        $this->access->meta['after'] = ['label' => $data['label'], 'active' => $data['active'], 'position' => $data['position'] ?? 0];
        if (isset($data['order'])) {
            $siblings = array_keys(array_filter($this->access->panel['catalog']['menus'], fn ($m) => $m['group'] === $item['group']));
            if (array_diff($data['order'], $siblings) || array_diff($siblings, $data['order']) || ($data['order'][$data['position']] ?? null) !== $data['id']) {
                throw new Denied('invalid_fields', 422);
            }
            $this->access->meta['before']['order'] = $siblings;
            foreach ($data['order'] as $position => $code) {
                if ($this->access->remote !== null) {
                    Models\Management\Menu::query()->toBase()->where(['panel_id' => $this->access->remote, 'code' => $code])->update(['position' => $position, 'customized' => true]);
                } else {
                    $menu = $this->access->panel['catalog']['menus'][$code];
                    DB::table('vma_settings')->updateOrInsert(['scope' => $this->access->scope, 'resource' => 'menus', 'item' => $code],
                        ['position' => $position, 'label' => $menu['label'], 'active' => $menu['active']]);
                }
            }
        }
        if ($this->access->remote !== null) {
            $query = DB::table('vma_'.$resource)->where(['panel_id' => $this->access->remote, 'code' => $data['id']]);
            if (! $query->exists()) {
                throw new Denied('unmanaged_definition');
            }
            $query->update($this->access->meta['after'] + ['customized' => true]);
            if (isset($data['order'])) {
                $this->access->meta['after']['order'] = $data['order'];
            }

            return;
        }
        DB::table('vma_settings')->updateOrInsert(['scope' => $this->access->scope, 'resource' => $resource, 'item' => $data['id']], $this->access->meta['after']);
        if (isset($data['order'])) {
            $this->access->meta['after']['order'] = $data['order'];
        }
    }
}
