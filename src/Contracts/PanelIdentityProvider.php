<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

interface PanelIdentityProvider extends IdentityProvider
{
    public function supportsPanel(string $panel, int $type): bool;
}
