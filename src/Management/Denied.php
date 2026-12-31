<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

final class Denied extends \RuntimeException
{
    public function __construct(string $reason, int $status = 403)
    {
        parent::__construct($reason, $status);
    }
}
