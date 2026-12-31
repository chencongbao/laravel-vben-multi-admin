<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AuditSink;
use Chencongbao\LaravelVbenMultiAdmin\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\TestCase;

require_once __DIR__.'/../examples/Directory.php';

final class ManagementTest extends TestCase
{
    private string $base = '/api/console/manage/';

    private string $token;

    protected function getPackageProviders($app)
    {
        return [SanctumServiceProvider::class, MultiAdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('laravel-vben-multi-admin.panels', __DIR__.'/Fixtures');
        $app['config']->set('laravel-vben-multi-admin.identity_provider', Directory::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->loadMigrationsFrom(__DIR__.'/../vendor/laravel/sanctum/database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        Directory::seed(['console' => 1, 'studio' => 2]);
        putenv('VMA_PREVIEW_PASSWORD=preview-only');
        $this->token = $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'preview-only'])->assertOk()->json('token');
        $this->withToken($this->token);
    }

    protected function tearDown(): void
    {
        putenv('VMA_PREVIEW_PASSWORD');
        $this->app->detectEnvironment(fn () => 'testing');
        parent::tearDown();
    }

    private function read(string $kind): array
    {
        return $this->getJson($this->base.$kind.'/read')->assertOk()->json();
    }

    private function save(string $action, array $data, int $status = 200): void
    {
        $payload = $data + ['version' => $this->read(explode('/', $action)[0])['version'], 'reason' => '岗位配置'];
        $this->postJson($this->base.$action, $payload)->assertStatus($status);
    }

    private function create(): void
    {
        $this->save('users/create', ['username' => 'reader', 'label' => '查询员', 'password' => 'demo-pass-123456']);
        $this->save('roles/create', ['code' => 'viewer', 'label' => '查询角色']);
    }

    public function test_panel_translation_coverage(): void
    {
        $root = __DIR__.'/../frontend/apps/web-antd/src/locales/';
        foreach (['menu', 'business', 'captcha', 'permissions'] as $name) {
            $zh = json_decode(file_get_contents($root."zh-CN/$name.json"), true, flags: JSON_THROW_ON_ERROR);
            $en = json_decode(file_get_contents($root."en-US/$name.json"), true, flags: JSON_THROW_ON_ERROR);
            $this->assertEqualsCanonicalizing(array_keys(Arr::dot($zh)), array_keys(Arr::dot($en)));
        }
        foreach (Catalog::definitions() as $key) {
            $this->assertArrayHasKey(substr($key, strlen('permission.')), $en);
        }
    }

    public function test_error_language_is_request_scoped(): void
    {
        foreach (['en-US' => 'Check your input', 'zh-CN' => '请检查输入内容', 'xx' => '请检查输入内容'] as $locale => $message) {
            $this->withHeader('Accept-Language', $locale)->postJson($this->base.'menus/edit', [])->assertStatus(422)->assertJsonPath('message', $message)->assertHeader('Content-Language', $locale === 'en-US' ? 'en-US' : 'zh-CN');
        }
    }

    public function test_menu_key_round_trip(): void
    {
        $data = ['id' => 'reports', 'active' => true, 'position' => 0];
        foreach (['业务报表', 'menu.', 'menu.a.b', 'auth.login'] as $invalid) {
            $this->save('menus/edit', $data + ['label' => $invalid], 422);
        }
        $this->save('menus/edit', $data + ['label' => 'menu.reports']);
        $this->getJson('/api/console/menus')->assertOk()->assertJsonFragment(['title' => 'menu.reports']);
    }

    public function test_grant_revoke_and_audit(): void
    {
        $this->create();
        $this->save('roles/grant', ['id' => 3, 'permissions' => ['reports.read']]);
        $this->save('users/assign', ['id' => 3, 'roles' => [3]]);
        $reader = $this->postJson('/api/console/login', ['username' => 'reader', 'password' => 'demo-pass-123456'])->assertOk()->json('token');
        $this->withToken($reader)->getJson('/api/console/menus')->assertExactJson([['title' => '报表', 'path' => '/console/reports']]);
        foreach (['users', 'roles', 'permissions', 'menus'] as $resource) {
            $this->getJson($this->base.$resource.'/read')->assertForbidden();
        }
        $this->postJson($this->base.'roles/create', [])->assertForbidden();
        $this->withToken($this->token);
        $this->save('menus/edit', ['id' => 'reports', 'position' => 0, 'label' => 'menu.reports', 'active' => false]);
        $this->withToken($reader)->getJson('/api/console/menus')->assertExactJson([]);
        $this->getJson('/api/console/permissions')->assertExactJson(['console.reports.read']);
        $this->withToken($this->token);
        $this->save('permissions/edit', ['id' => 'reports.read', 'label' => '报表', 'active' => false]);
        $this->withToken($reader)->getJson('/api/console/permissions')->assertExactJson([]);
        $this->withToken($this->token);
        $this->save('users/edit', ['id' => 3, 'label' => '查询员', 'active' => false]);
        $this->withToken($reader)->getJson('/api/console/me')->assertUnauthorized();
        $events = DB::table('vma_events')->get()->toJson();
        $this->assertStringNotContainsString('demo-pass', $events);
        $this->assertStringNotContainsString($reader, $events);
        $this->assertDatabaseHas('vma_events', ['permission' => 'console.manage.roles.grant', 'status' => 200]);
    }

    public function test_isolation_whitelist_and_stale_form(): void
    {
        DB::table('preview_accounts')->insert(['username' => 'outside', 'user_type' => 1, 'label' => 'private', 'subject' => 'other']);
        $this->assertSame(1, $this->read('users')['total']);
        $this->assertSame(1, $this->read('roles')['total']);
        $this->getJson($this->base.'users/read?subject=other')->assertStatus(422);
        $this->getJson('/api/studio/manage/users/read')->assertUnauthorized();
        foreach ([1, 2, 3, 999] as $id) {
            $this->save('users/edit', ['id' => $id, 'label' => 'changed', 'active' => false], 403);
        }
        $this->save('users/edit', ['id' => 3, 'label' => 'changed', 'active' => false, 'subject' => 'x'], 422);
        $this->save('menus/edit', ['id' => 'reports', 'position' => 1, 'label' => 'menu.test', 'active' => true, 'path' => 'admin'], 422);
        $v = $this->read('roles')['version'];
        $this->create();
        $this->save('roles/edit', ['id' => 3, 'label' => 'old', 'active' => false, 'version' => $v], 409);
        $this->assertDatabaseMissing('preview_accounts', ['label' => 'changed']);
        $this->assertDatabaseHas('vma_roles', ['id' => 3, 'active' => true]);
    }

    public function test_mixed_target_self_elevation_and_unknown_grants_are_denied(): void
    {
        $this->create();
        $this->save('roles/grant', ['id' => 1, 'permissions' => []], 403);
        $this->save('roles/grant', ['id' => 3, 'permissions' => ['workspace.read', 'manage.roles.grant']], 403);
        $this->save('roles/grant', ['id' => 3, 'permissions' => ['studio.reports.read']], 403);
        $this->save('roles/grant', ['id' => 3, 'permissions' => [['key' => 'workspace.read']]], 422);
        $this->save('users/assign', ['id' => 3, 'roles' => [3, 2]], 403);
        $this->save('users/assign', ['id' => 1, 'roles' => [3]], 403);
        $this->save('permissions/edit', ['id' => 'manage.users.edit', 'label' => 'change', 'active' => true], 403);
        $this->assertDatabaseMissing('vma_user_roles', ['account' => '3']);
        $this->assertDatabaseMissing('vma_role_permissions', ['role_id' => 3]);
        $this->assertDatabaseHas('vma_events', ['reason' => 'delegation_denied']);
    }

    public function test_revocation_and_audit_outage(): void
    {
        $data = ['version' => $this->read('roles')['version'], 'code' => 'helper', 'label' => '助手', 'reason' => '创建'];
        DB::table('vma_roles')->where('id', 1)->update(['active' => false]);
        $this->postJson($this->base.'roles/create', $data)->assertForbidden();
        DB::table('vma_roles')->where('id', 1)->update(['active' => true]);
        DB::statement("CREATE TRIGGER fail_events BEFORE INSERT ON vma_events BEGIN SELECT RAISE(ABORT, 'offline'); END");
        $this->postJson($this->base.'roles/create', $data)->assertStatus(503);
        $this->assertDatabaseMissing('vma_roles', ['code' => 'helper']);
    }

    public function test_role_menu_filter_never_grants_permission(): void
    {
        $this->create();
        $this->save('roles/grant', ['id' => 3, 'permissions' => ['workspace.read']]);
        $this->save('roles/menus', ['id' => 3, 'menus' => ['invalid']], 403);
        $this->save('roles/menus', ['id' => 3, 'menus' => ['reports']]);
        $this->save('users/assign', ['id' => 3, 'roles' => [3]]);
        $reader = $this->postJson('/api/console/login', ['username' => 'reader', 'password' => 'demo-pass-123456'])->assertOk()->json('token');
        $this->withToken($reader)->getJson('/api/console/menus')->assertExactJson([]);
        $this->getJson('/api/console/permissions')->assertExactJson(['console.workspace.read']);
        $this->withToken($this->token);
        $this->save('roles/menus', ['id' => 3, 'menus' => ['workspace']]);
        $this->withToken($reader)->getJson('/api/console/menus')->assertJsonPath('0.path', '/console/workspace');
    }

    public function test_list_id_filters_are_exact_and_combine_with_search(): void
    {
        foreach (['users', 'roles', 'permissions', 'menus'] as $resource) {
            $url = $this->base.$resource.'/read';
            $id = $this->getJson($url)->assertOk()->json('items.0.id');
            $this->assertNotNull($id);
            $this->getJson($url.'?id='.rawurlencode($id))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $id);
            $this->getJson($url.'?id='.rawurlencode($id).'&q=absentxyz')->assertOk()->assertJsonPath('total', 0);
        }
        $this->getJson($this->base.'users/read?id=1abc')->assertStatus(422);
    }

    public function test_reject_unexpected_fields_and_apply_login_limit(): void
    {
        $this->save('users/assign', ['id' => 1, 'roles' => [], 'roles.*' => 'x'], 422);
        $this->save('roles/edit', ['id' => 1, 'label' => 'ok', 'active' => 'false'], 422);
        $this->getJson($this->base.'roles/read?q=prev')->assertOk()->assertJsonPath('total', 1);
        $this->getJson($this->base.'users/read?q=absent')->assertOk()->assertJsonPath('total', 0);
        for ($i = 0; $i < 9; $i++) {
            $this->postJson('/api/console/login', ['username' => 'reader', 'password' => 'wrong'])->assertUnauthorized();
        }
        $this->postJson('/api/console/login', ['username' => 'reader', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_independent_audit_sink_failure_rolls_back(): void
    {
        $version = $this->read('roles')['version'];
        $this->app->instance(AuditSink::class, new class implements AuditSink
        {
            public function append(array $record): void
            {
                throw new \RuntimeException('offline');
            }
        });
        $this->postJson($this->base.'roles/create', ['version' => $version, 'code' => 'test', 'label' => 'test', 'reason' => 'test'])->assertStatus(503);
        $this->assertDatabaseMissing('vma_roles', ['code' => 'test']);
    }

    public function test_production_requires_independent_audit_and_trace_matches(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->getJson($this->base.'users/read')->assertStatus(503);
        $sink = new class implements AuditSink
        {
            public array $events = [];

            public function append(array $record): void
            {
                $this->events[] = $record;
            }
        };
        $this->app->instance(AuditSink::class, $sink);
        $response = $this->getJson($this->base.'users/read?q=console')->assertOk();
        $this->assertSame($response->headers->get('X-Request-Id'), $sink->events[0]['trace']);
        $this->assertSame('prepared', $sink->events[0]['phase']);
        $this->assertDatabaseHas('vma_events', ['trace' => $sink->events[0]['trace'], 'status' => 200]);
        $this->getJson($this->base.'users/read?panel=studio')->assertStatus(422);
        $this->assertSame('denied', $sink->events[1]['phase']);
    }

    public function test_scope_isolation_for_role_and_menu_overrides(): void
    {
        $foreign = DB::table('vma_roles')->insertGetId(['code' => 'outside', 'panel' => 'console', 'subject' => 'outside', 'managed' => true]);
        $this->save('roles/edit', ['id' => $foreign, 'active' => false, 'label' => 'changed'], 403);
        $this->save('menus/edit', ['id' => 'reports', 'label' => 'menu.restricted', 'active' => false, 'position' => 0]);
        $this->save('permissions/edit', ['id' => 'reports.read', 'active' => false, 'label' => 'disabled']);
        $other = $this->postJson('/api/studio/login', ['username' => 'studio', 'password' => 'preview-only'])->assertOk()->json('token');
        $this->withToken($other)->getJson('/api/studio/menus')->assertJsonPath('1.title', '报表');
        $this->getJson('/api/studio/permissions')->assertJsonFragment(['studio.reports.read']);
        $this->assertDatabaseHas('vma_roles', ['id' => $foreign, 'active' => true]);
    }

    public function test_secondary_panel_cannot_administer_catalog_and_database_rejects_cross_panel_menu(): void
    {
        $token = $this->postJson('/api/studio/login', ['username' => 'studio', 'password' => 'preview-only'])->assertOk()->json('token');
        foreach (['menus', 'permissions'] as $kind) {
            $this->withToken($token)->getJson('/api/studio/manage/'.$kind.'/read')->assertForbidden();
            $this->postJson('/api/studio/manage/'.$kind.'/edit', [])->assertForbidden();
        }
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->expectException(QueryException::class);
        DB::table('vma_role_menus')->insert(['panel_id' => 'studio', 'role_id' => 1, 'menu' => 'workspace']);
    }

    public function test_column_preferences_are_scoped_validated_and_versioned(): void
    {
        $path = '/api/console/preferences/columns';
        $payload = ['page_key' => 'users', 'revision' => 0, 'columns' => [
            ['field' => 'code', 'visible' => true, 'width' => 266],
            ['field' => 'label', 'visible' => false],
        ]];
        $this->postJson($path.'/save', $payload)->assertOk()->assertJsonPath('revision', 1);
        $this->getJson($path.'?page_key=users')->assertJsonPath('columns', $payload['columns']);
        $this->getJson($path.'?page_key=roles')->assertJsonCount(0, 'columns');
        $this->postJson($path.'/save', $payload)->assertStatus(409);
        foreach (['account', 'subject', 'panel'] as $key) {
            $this->postJson($path.'/save', [$key => 'other'] + $payload)->assertStatus(422);
        }
        foreach ([
            [['field' => 'password', 'visible' => true]],
            [['field' => 'code', 'visible' => false]],
            [['field' => 'code', 'visible' => true, 'width' => 801]],
            [['field' => 'code', 'visible' => true, 'html' => 'x']],
            [['field' => 'code', 'visible' => true], ['field' => 'code', 'visible' => true]],
        ] as $columns) {
            $this->postJson($path.'/save', ['columns' => $columns] + $payload)->assertStatus(422);
        }
        $this->getJson($path.'?page_key=menus.studio')->assertForbidden();
        $this->getJson($path.'?page_key=audit.admin.login')->assertForbidden();
        $this->withToken($this->token)->getJson('/api/studio/preferences/columns?page_key=users')->assertUnauthorized();
        $this->postJson($path.'/save', ['revision' => 1, 'columns' => []] + $payload)->assertOk()->assertJsonPath('revision', 2);
    }
}
