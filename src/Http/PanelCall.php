<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Http\Request;

final readonly class PanelCall
{
    public function __construct(
        public Request $request,
        public string $endpoint,
        public VerifiedSession $session,
        public PanelAccess $access,
        public Registry $registry,
        public IdentityProvider $identity,
    ) {}
}
