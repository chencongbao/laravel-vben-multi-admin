<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;

interface Action
{
    // Top-level input whitelist. Use array:key1,key2 for nested data.
    public function rules(): array;

    public function allows(Context $context, array $validated): bool;

    // Apply the subject scope before querying and return only public fields.
    public function execute(Context $context, array $validated): array;
}
