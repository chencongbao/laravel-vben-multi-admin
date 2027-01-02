<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class LoginAttempt
{
    public ?Model $candidate = null;

    public bool $blocked = false;

    public array $fields = [];

    public Model $user;

    public string $subject;

    public Factors $factor;

    public int $ttl;

    public array $abilities;

    public function __construct(public readonly Request $request, public readonly array $panel, public array &$event, public array &$details) {}
}
