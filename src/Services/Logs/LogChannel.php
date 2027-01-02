<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;

enum LogChannel: string
{
    case Login = 'login';
    case Operation = 'operation';

    public const SESSION_ENDPOINTS = ['login', 'logout'];

    public static function forEvent(string $endpoint): self
    {
        return in_array($endpoint, self::SESSION_ENDPOINTS, true) ? self::Login : self::Operation;
    }

    public static function forQuery(string $endpoint): self
    {
        return match ($endpoint) {
            'logs/login' => self::Login,
            'logs/operation' => self::Operation,
            default => throw new Denied('unregistered', 404),
        };
    }
}
