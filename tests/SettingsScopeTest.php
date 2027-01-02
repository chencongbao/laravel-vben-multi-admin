<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\Brand;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase;

final class SettingsScopeTest extends TestCase
{
    private const ADMIN = ['id' => 'admin', 'name' => 'Admin', 'require_totp' => false];

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['app.name' => ' OldName ', 'laravel-vben-multi-admin.panels' => __DIR__.'/PolicyPanels']);
        foreach (['000007_add_brands', '000008_add_login_policies'] as $migration) {
            (require __DIR__.'/../database/migrations/2026_12_31_'.$migration.'.php')->up();
        }
    }

    public function test_panel_identity_is_independent_of_display_name(): void
    {
        $scope = LoginPolicy::scope('admin');
        config(['app.name' => 'Renamed']);
        self::assertSame($scope, LoginPolicy::scope('admin'));
        self::assertNotSame($scope, LoginPolicy::scope('studio'));
    }

    public function test_upgrade_preserves_verified_rows_and_never_imports_unrelated_settings(): void
    {
        $legacy = Catalog::scope('admin', 'oldname');
        $version = (string) Str::uuid();
        $policy = ['enabled' => true, 'require_totp' => true, 'mode' => 'fixed', 'types' => ['ROTATE']];
        foreach (['vma_brands' => ['title' => 'Custom'], 'vma_login_policies' => $policy] as $table => $data) {
            DB::table($table)->insert(['scope' => $legacy, 'version' => $version, 'content' => json_encode($data)]);
        }
        DB::table('vma_brands')->insert(['scope' => Catalog::scope('studio', 'oldname'), 'version' => $version, 'content' => '{"title":"Other"}']);
        $migration = require __DIR__.'/../database/migrations/2027_01_02_000001_stable_panel_settings.php';
        $migration->up();
        $migration->up();
        config(['app.name' => 'Changed']);
        self::assertSame('Custom', Brand::read(self::ADMIN)['title']);
        self::assertSame('', Brand::read(['id' => 'studio', 'name' => 'Studio'])['title']);
        $current = LoginPolicy::read(self::ADMIN);
        self::assertSame($version, $current['version']);
        foreach ($policy as $key => $value) {
            self::assertSame($value, $current[$key]);
        }
        self::assertDatabaseHas('vma_login_policies', ['scope' => $legacy]);
        self::assertDatabaseCount('vma_brands', 3);
        self::assertDatabaseCount('vma_login_policies', 2);
        DB::table('vma_login_policies')->where('scope', LoginPolicy::scope('admin'))->update(['content' => '{"failures":9}']);
        config(['app.name' => 'OldName']);
        $migration->up();
        self::assertSame(9, LoginPolicy::read(self::ADMIN)['failures']);
    }
}
