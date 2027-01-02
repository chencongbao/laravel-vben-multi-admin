<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelLabels;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\BrandTranslations;
use Orchestra\Testbench\TestCase;

final class LocalesTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [MultiAdminServiceProvider::class];
    }

    private function thirdLanguage(): Locales
    {
        $catalog = json_decode(file_get_contents(__DIR__.'/../resources/locales.json'), true, flags: JSON_THROW_ON_ERROR);
        $catalog['languages']['fr-FR'] = ['label' => 'Français', 'laravel' => 'fr', 'ant' => 'fr_FR'];
        $registry = new Locales($catalog);
        app()->instance(Locales::class, $registry);

        return $registry;
    }

    public function test_negotiation_is_limited_to_registered_panel_languages(): void
    {
        $registry = $this->thirdLanguage();
        $panel = ['locales' => ['fr-FR', 'en-US'], 'default_locale' => 'fr-FR'];
        self::assertSame('en-US', $registry->negotiate('zh-CN,en-GB;q=0.8,fr;q=0.1', $panel));
        self::assertSame('fr-FR', $registry->negotiate('zz,en;q=0', $panel));
        self::assertSame('fr-FR', $registry->negotiate('fr_CA', []));
        self::assertSame(['en-US', 'fr-FR', 'zh-CN'], array_keys($registry->chain('en-US', $panel)));
        self::assertSame('zh-CN', $registry->negotiate('../../bad', []));
        $this->expectException(\LogicException::class);
        $registry->preferred(['locales' => ['en-US'], 'default_locale' => 'fr-FR']);
    }

    public function test_third_language_uses_its_own_messages_and_safe_fallback(): void
    {
        $this->thirdLanguage();
        app('translator')->addLines(['messages.forbidden' => 'Interdit'], 'fr-FR', 'multi-admin');
        request()->headers->set('Accept-Language', 'fr');
        self::assertSame('Interdit', Messages::error(403));
        self::assertSame(Messages::get('locked', [], 'zh-CN'), Messages::error(423));
        config(['app.name' => 'Example']);
        app('translator')->addLines(['panels.example.console.menu.dashboard' => 'Accueil'], 'fr');
        $panel = ['id' => 'console', 'locales' => ['fr-FR']];
        $labels = PanelLabels::messages($panel, []);
        self::assertSame(['fr-FR'], array_keys($labels));
        self::assertSame('Accueil', $labels['fr-FR']['menu']['dashboard']);
    }

    public function test_legacy_brand_edits_keep_translations_and_reject_disabled_languages(): void
    {
        $this->thirdLanguage();
        $legacy = ['brand' => '名称', 'brand_en' => 'Name'];
        $stored = BrandTranslations::merge([], [], $legacy + ['translations' => ['fr-FR' => ['brand' => 'Nom']]]);
        $edited = BrandTranslations::merge([], ['translations' => $stored], ['brand_en' => 'Updated'] + $legacy);
        self::assertSame('Nom', $edited['fr-FR']['brand']);
        self::assertSame('Updated', $edited['en-US']['brand']);
        $this->expectException(Denied::class);
        BrandTranslations::merge(['locales' => ['en-US']], [], ['translations' => ['fr-FR' => ['title' => 'Other']]]);
    }

    public function test_brand_read_only_includes_permitted_fields_and_languages(): void
    {
        $this->thirdLanguage();
        $panel = ['id' => 'demo', 'locales' => ['fr-FR']];
        $stored = ['title_en' => 'Hidden', 'translations' => ['fr-FR' => ['title' => 'Portail', 'secret' => 'Hidden']]];
        $texts = BrandTranslations::read($panel, $stored, true);
        self::assertSame(['fr-FR' => ['brand' => '', 'title' => 'Portail', 'subtitle' => '']], $texts);
    }

    public function test_unknown_brand_fields_are_rejected(): void
    {
        $this->expectException(Denied::class);
        BrandTranslations::merge([], [], ['translations' => ['en-US' => ['other' => 'invalid']]]);
    }
}
