<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use LogicException;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class Locales
{
    private readonly array $catalog;

    public function __construct(?array $catalog = null)
    {
        $catalog ??= json_decode(file_get_contents(__DIR__.'/../../resources/locales.json'), true, 16, JSON_THROW_ON_ERROR);
        $this->catalog = $catalog;
        $aliases = [];
        foreach ($catalog['languages'] as $code => $language) {
            if (isset($language['legacy'])) {
                $alias = $language['legacy'];
                if (! in_array($alias, ['', '_en'], true) || isset($aliases[$alias])) {
                    throw new LogicException('Invalid legacy language mapping');
                }
                $aliases[$alias] = true;
            }
            if (! preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $code)
                || ! preg_match('/^[A-Za-z0-9_-]+$/D', $language['laravel'])
                || ! preg_match('/^[A-Za-z0-9_]+$/D', $language['ant'])
                || ! is_string($language['label']) || trim($language['label']) === '') {
                throw new LogicException('Invalid locale definition');
            }
        }
        if (! isset($catalog['languages'][$catalog['fallback']])) {
            throw new LogicException('Missing fallback locale');
        }
    }

    public function fallback(): string
    {
        return $this->catalog['fallback'];
    }

    public function available(array $panel): array
    {
        $languages = $this->catalog['languages'];
        $enabled = $panel['locales'] ?? array_keys($languages);
        if (! is_array($enabled) || ! $enabled || ! array_is_list($enabled) || array_diff($enabled, array_keys($languages))) {
            throw new LogicException('Unknown panel locale');
        }

        return array_intersect_key($languages, array_flip($enabled));
    }

    public function preferred(array $panel): string
    {
        $available = $this->available($panel);
        $default = $panel['default_locale'] ?? array_key_first($available);
        if (! isset($available[$default])) {
            throw new LogicException('Panel default locale must be enabled');
        }

        return $default;
    }

    public function currentPanel(): array
    {
        $id = request()->route('panelId');

        return is_string($id) ? (app(Registry::class)->all()[$id] ?? []) : [];
    }

    public function negotiate(string $header, array $panel): string
    {
        $available = $this->available($panel);
        foreach (AcceptHeader::fromString($header)->all() as $item) {
            if ($item->getQuality() <= 0) {
                continue;
            }
            $requested = strtolower(str_replace('_', '-', $item->getValue()));
            foreach (array_keys($available) as $code) {
                if (strtolower($code) === $requested) {
                    return $code;
                }
            }
            foreach (array_keys($available) as $code) {
                if (explode('-', $code)[0] === explode('-', $requested)[0]) {
                    return $code;
                }
            }
        }

        return $this->preferred($panel);
    }

    public function chain(string $code, array $panel): array
    {
        $languages = $this->catalog['languages'];
        $chain = [];
        foreach ([$code, $this->preferred($panel), $this->fallback()] as $candidate) {
            if (isset($languages[$candidate])) {
                $chain[$candidate] = $languages[$candidate];
            }
        }

        return $chain;
    }
}
