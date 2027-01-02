<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Devices;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Laravel\Sanctum\PersonalAccessToken;

final readonly class VerifiedSession
{
    public function __construct(
        public string $scope,
        public Factors $factor,
        public Devices $device,
        public PersonalAccessToken $token,
        public bool $superAdmin,
    ) {}
}
