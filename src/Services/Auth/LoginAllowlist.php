<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Symfony\Component\HttpFoundation\IpUtils;

final class LoginAllowlist
{
    public static function normalize(mixed $entries): array
    {
        if (! is_array($entries) || ! array_is_list($entries) || count($entries) > 64) {
            throw new Denied('invalid_fields', 422);
        }
        $values = [];
        foreach ($entries as $value) {
            if (! is_string($value) || strlen($value) > 49) {
                throw new Denied('invalid_fields', 422);
            }
            [$ip,$bits] = array_pad(explode('/', trim($value), 2), 2, null);
            if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! preg_match('/^(0|[1-9][0-9]{0,2})$/D', $bits) || (int) $bits > strlen(inet_pton($ip)) * 8))) {
                throw new Denied('invalid_fields', 422);
            }
            $values[] = inet_ntop(inet_pton($ip)).($bits === null ? '' : '/'.$bits);
        }

        return array_values(array_unique($values));
    }

    public static function allows(mixed $entries, ?string $ip): bool
    {
        if ($entries === null || $entries === []) {
            return true;
        }
        try {
            return filter_var($ip, FILTER_VALIDATE_IP) && IpUtils::checkIp($ip, self::normalize($entries));
        } catch (Denied) {
            return false;
        }
    }
}
