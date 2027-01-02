<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Frontend\Releases;
use Chencongbao\LaravelVbenMultiAdmin\Installation\PanelHealth;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\Brand;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Throwable;

final readonly class ReleaseCenter
{
    public function __construct(private PanelHealth $health) {}

    public function inspect(array $panel): array
    {
        $row = [
            'id' => $panel['id'], 'name' => $panel['name'], 'path' => $panel['path'], 'enabled' => $panel['enabled'],
            'user_type' => $panel['user_type'], 'captcha' => null,
            'menus' => count(PanelStore::menus($panel)), 'permissions' => count($panel['permissions']),
        ];
        try {
            $row['captcha'] = $panel['login_captcha'] && LoginPolicy::read($panel)['enabled'];
            $issues = $this->health->issues($panel);
            $release = new Releases($panel);
            $state = $release->state();
            $brand = Brand::read($panel, true);

            return $row + [
                'brand' => $brand['brand'], 'issues' => array_values(array_unique(array_map(static fn (string $error) => match (true) {
                    str_contains($error, 'frontend') => 'panelFrontend',
                    str_contains($error, 'identity') || str_contains($error, 'identities') => 'panelIdentity',
                    str_contains($error, 'APP_KEY') || str_contains($error, 'audit sink') || str_contains($error, 'Captcha') => 'panelSecurity',
                    default => 'panelCatalog',
                }, $issues))),
                'current' => $state['current'], 'latest' => $state['latest'], 'previous' => $state['previous'],
                'published' => array_reverse(array_keys($state['published'])),
                'history' => array_slice(array_reverse($state['history']), 0, 20),
                'revision' => $release->revision($state),
            ];
        } catch (Throwable) {
            return $row + ['issues' => ['panelUnavailable'], 'published' => [], 'history' => []];
        }
    }
}
