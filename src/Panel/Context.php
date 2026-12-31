<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

final readonly class Context
{
    public function __construct(
        public string $panel,
        public string $account,
        public string $subject,
        public array $permissions,
    ) {}
}
