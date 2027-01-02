<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Security;

use LogicException;

class SecurityProfile
{
    private const LIMITS = ['login' => 10, 'api' => 240, 'factor' => 8, 'captcha' => 30];

    public const PROTECTION = ['enabled' => false, 'allowlist_exempt' => true, 'threshold' => 10, 'minutes' => 10, 'durations' => [30, 360, 1440]];

    private const AUDIT = ['login_export' => true, 'operation_export' => true, 'full_ip' => true];

    protected static function defaults(): array
    {
        return [];
    }

    public static function allowsLoginFrom(string $panelId, string $ip): bool
    {
        return true;
    }

    final public static function load(string $file): array
    {
        $config = is_file($file) ? require $file : [];
        if (! is_array($config)) {
            throw new LogicException("Invalid security configuration: $file");
        }
        $class = array_key_exists('profile', $config) ? $config['profile'] : self::class;
        if (! is_string($class) || ! is_a($class, self::class, true)) {
            throw new LogicException("Invalid security profile: $file");
        }
        unset($config['profile']);
        $settings = ['limits' => self::LIMITS, 'protection' => self::PROTECTION, 'audit' => self::AUDIT];
        foreach ([$class::defaults(), $config] as $source) {
            foreach ($source as $group => $values) {
                if (! isset($settings[$group]) || ! is_array($values) || array_diff_key($values, $settings[$group])) {
                    throw new LogicException("Unknown security setting: $file");
                }
                $settings[$group] = $values + $settings[$group];
            }
        }
        foreach ($settings['limits'] as $key => $limit) {
            if (! is_int($limit) || $limit < 1 || $limit > self::LIMITS[$key]) {
                throw new LogicException("Invalid security limit: $file");
            }
        }
        $policy = $settings['protection'];
        $durations = $policy['durations'];
        if (! is_bool($policy['enabled']) || ! is_bool($policy['allowlist_exempt']) ||
            ! is_int($policy['threshold']) || $policy['threshold'] < 2 || $policy['threshold'] > 100 ||
            ! is_int($policy['minutes']) || $policy['minutes'] < 1 || $policy['minutes'] > 1440 ||
            ! is_array($durations) || ! array_is_list($durations) || count($durations) !== 3 ||
            array_filter($durations, static fn ($v) => ! is_int($v) || $v < 0 || $v > 525600) ||
            count(array_filter($settings['audit'], 'is_bool')) !== count(self::AUDIT)) {
            throw new LogicException("Invalid security policy: $file");
        }

        return ['profile' => $class] + $settings;
    }
}
