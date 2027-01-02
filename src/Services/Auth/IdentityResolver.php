<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelIdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Contracts\Container\Container;

final readonly class IdentityResolver
{
    public function __construct(private Container $container) {}

    public function forPanel(array $panel): IdentityProvider
    {
        $class = $panel['auth']['provider'] ?? IdentityProvider::class;
        $identity = $this->container->make($class);
        if (! $identity instanceof $class || ($identity instanceof PanelIdentityProvider && ! $identity->supportsPanel($panel['id'], $panel['user_type']))) {
            throw new Denied('panel_mismatch', 403);
        }

        return $identity;
    }
}
