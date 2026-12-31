<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Management\PanelStore;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Security\LoginCaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\TestCase;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/../examples/Directory.php';

final class SuperAdminTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [SanctumServiceProvider::class, MultiAdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('laravel-vben-multi-admin.panels', __DIR__.'/../stubs/Panels');
        $app['config']->set('laravel-vben-multi-admin.identity_provider', Directory::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->loadMigrationsFrom(__DIR__.'/../vendor/laravel/sanctum/database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['admin']['super_admin_subject'] = 'preview-admin';
        $panels['admin']['permissions']['future.read'] = 'Future';
        $panels['admin']['menus'][] = ['path' => 'future', 'permission' => 'future.read', 'title' => 'Future'];
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        Directory::seed(rootHash: password_hash('test-super', PASSWORD_DEFAULT));
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    public function test_login_puzzle_then_optional_second_factor(): void
    {
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['admin']['login_captcha'] = true;
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $login = '/api/admin/login';
        $auth = ['username' => 'cmsadmin', 'password' => 'test-super'];
        $this->postJson($login, $auth)->assertStatus(428);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        // Only substitute puzzle verification in this in-memory Testbench application.
        $this->app->instance(LoginCaptcha::class, new class extends LoginCaptcha
        {
            protected function verifyPuzzle(string $proof, Request $r, string $panel): bool
            {
                return $proof === str_repeat('a', 48);
            }
        });
        $start = $auth + ['captcha_token' => str_repeat('a', 48)];
        $this->postJson($login, ['captcha_token' => str_repeat('b', 48)] + $start)->assertStatus(428);
        $token = $this->postJson($login, $start)->assertOk()->json('token');
        $this->withToken($token)->postJson('/api/admin/logout', [])->assertOk();
        $google = new Google2FA;
        $secret = $google->generateSecretKey(32);
        DB::table('vma_factors')->update(['secret' => encrypt($secret, false)]);
        $this->postJson($login, ['password' => 'incorrect'] + $start)->assertUnauthorized()->assertJsonMissingPath('otp_challenge');
        $response = $this->postJson($login, $start)->assertOk()->assertJsonMissingPath('token');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $ticket = $response->json('otp_challenge');
        $this->assertSame(64, strlen($ticket));
        $this->assertDatabaseHas('vma_events', ['reason' => 'otp_required', 'endpoint' => 'login']);
        $second = $auth + ['captcha_token' => $ticket, 'otp' => $google->oathTotp($secret, intdiv(now()->timestamp, 30))];
        $this->postJson($login, ['username' => 'admin'] + $second)->assertStatus(428);
        $this->postJson($login, $second)->assertOk()->assertJsonStructure(['token']);
        $this->postJson($login, $second)->assertStatus(428);
        $fresh = $this->postJson($login, $start)->assertOk()->json('otp_challenge');
        $this->travel(61)->seconds();
        $this->postJson($login, ['captcha_token' => $fresh] + $second)->assertStatus(428);
        $events = DB::table('vma_events')->get()->toJson();
        $this->assertStringNotContainsString($ticket, $events);
        $this->assertStringNotContainsString($start['captcha_token'], $events);
    }

    public function test_root_is_independent_of_roles_and_normal_users_are_not(): void
    {
        $this->assertDatabaseMissing('vma_user_roles', ['account' => '1']);
        $this->assertDatabaseHas('preview_accounts', ['id' => 2, 'username' => 'admin']);
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/admin/permissions')->assertOk()->assertJsonFragment(['admin.future.read'])->assertJsonFragment(['admin.manage.users.edit']);
        $this->getJson('/api/admin/menus')->assertOk()->assertJsonCount(2);
        $this->getJson('/api/admin/manage/users/read')->assertOk()->assertJsonPath('items.0.super_admin', true)->assertJsonPath('items.0.editable', false)->assertJsonPath('items.1.super_admin', false);
        $this->getJson('/api/admin/manage/brand/read')->assertOk();
        $this->assertTrue(json_decode(DB::table('vma_events')->latest('id')->value('details'), true)['super_admin']);
        DB::table('preview_accounts')->where('id', 1)->update(['username' => 'different']);
        $this->getJson('/api/admin/permissions')->assertExactJson([]);
        $this->getJson('/api/admin/manage/users/read')->assertForbidden();
        DB::table('preview_accounts')->where('id', 2)->update(['username' => 'cmsadmin', 'password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $other = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-second'])->assertOk()->json('token');
        $this->withToken($other)->getJson('/api/admin/menus')->assertJsonCount(1);
        DB::table('vma_user_roles')->where('account', '2')->delete();
        $this->getJson('/api/admin/permissions')->assertExactJson([]);
        $this->getJson('/api/admin/manage/users/read')->assertForbidden();
    }

    public function test_log_sources_and_role_grants_are_independent(): void
    {
        $login = '/api/admin/login';
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $normal = $this->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $this->postJson($login, ['username' => 'admin', 'password' => 'incorrect'])->assertUnauthorized();
        $url = '/api/admin/logs/';
        $role = DB::table('vma_user_roles')->where('account', '2')->value('role_id');
        $this->withToken($normal)->getJson($url.'login')->assertForbidden();
        $this->getJson('/api/admin/me')->assertJsonCount(0, 'log_sources')
            ->assertJsonMissingPath('labels.zh-CN.menu.panel_audit_admin');
        $this->postJson('/api/admin/manage/roles/logs', [])->assertForbidden();
        $this->withToken($root)->getJson($url.'login?subject=x')->assertStatus(422);
        $this->getJson($url.'login?days=365')->assertStatus(422);
        $this->getJson($url.'login?source=other')->assertStatus(422);
        $this->getJson($url.'login?ip=invalid')->assertStatus(422);
        $this->getJson($url.'operation?start_time=2025-01-01%2000:00:00&end_time=2026-01-01%2000:00:00')->assertStatus(422);
        $failed = $this->getJson($url.'login?username=admin&account=2&result=denied')->assertOk()->assertJsonPath('total', 1)->assertJsonMissingPath('items.0.details')->json('items.0');
        $this->assertNull($failed['account']);
        $this->assertSame('2', $failed['target_account']);
        $detail = $this->getJson($url.'login?trace='.$failed['trace'])->assertOk()->json('items.0');
        $this->assertSame('2', $detail['context']['target_account']);
        $this->assertStringNotContainsString('incorrect', json_encode($detail));
        $this->getJson('/api/admin/me')->assertJsonCount(1, 'log_sources')->assertJsonPath('log_sources.0.id', 'admin');
        $this->getJson('/api/admin/manage/roles/read')->assertJsonCount(2, 'logChoices');
        $this->getJson($url.'login?source=merchant')->assertStatus(422);
        $registry = app(Registry::class);
        $panels = $registry->all();
        foreach (['merchant' => 2, 'funder' => 4] as $source => $type) {
            $panels[$source] = ['id' => $source, 'user_type' => $type];
            $panels['admin']['log_sources'][$source] = ['id' => $source, 'name' => $source];
        }
        $panels['admin']['permissions'] += Catalog::logGrants($panels['admin']['log_sources']);
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $original = config('app.name');
        config(['app.name' => 'ShopOne']);
        app('translator')->addLines([
            'panels.shopone.admin.menu.dashboard' => '首页示例',
            'panels.shopone.admin.permission.workspace_read' => '首页权限示例',
            'panels.shopone.merchant.name' => '店铺',
            'panels.shopone.merchant.menu.dashboard' => '隐藏菜单',
            'panels.shoptwo.merchant.name' => '商家',
        ], 'zh_CN');
        app('translator')->addLines(['panels.shopone.merchant.name' => 'Shop'], 'en');
        $this->getJson('/api/admin/me')->assertOk()
            ->assertJsonPath('labels.zh-CN.menu.dashboard', '首页示例')
            ->assertJsonPath('labels.zh-CN.permission.workspace_read', '首页权限示例')
            ->assertJsonPath('labels.zh-CN.menu.panel_audit_merchant', '店铺日志')
            ->assertJsonPath('labels.en-US.permission.audit_merchant_login', 'Shop Login Logs')
            ->assertJsonPath('labels.en-US.menu.audit_merchant_operation', 'Shop Operation Logs');
        config(['app.name' => 'ShopTwo']);
        $this->getJson('/api/admin/me')->assertJsonPath('labels.zh-CN.menu.panel_audit_merchant', '商家日志')
            ->assertJsonMissingPath('labels.zh-CN.menu.dashboard');
        config(['app.name' => $original]);
        foreach (['admin', 'merchant', 'funder'] as $source) {
            foreach (['login', 'operation'] as $kind) {
                $this->getJson($url.$kind.'?source='.$source)->assertOk();
            }
        }
        foreach (['merchant', 'funder'] as $source) {
            $trace = (string) Str::uuid();
            DB::table('vma_events')->insert(['trace' => $trace, 'username' => 'alice', 'account' => '2', 'subject' => 'shop', 'panel' => $source, 'endpoint' => 'login', 'ip' => '192.0.2.51', 'method' => 'POST', 'reason' => 'ok', 'status' => 200, 'created_at' => now()->utc()]);
        }
        $target = $url.'login?source=merchant';
        $this->getJson($target.'&username=alice&ip=192.0.2.51')->assertJsonPath('total', 1)->assertJsonPath('items.0.panel', 'merchant')->assertJsonPath('items.0.ip', '192.0.2.*');
        $this->getJson($target.'&trace='.$trace)->assertJsonPath('total', 0);
        $this->getJson($url.'operation?source=merchant')->assertJsonPath('total', 0);
        $this->getJson($url.'operation?endpoint=logs&method=GET')->assertJsonPath('items.0.endpoint', 'logs/operation');
        $read = '/api/admin/manage/roles/read';
        $write = '/api/admin/manage/roles/logs';
        $config = $this->getJson($read)->assertJsonCount(6, 'logChoices')->json();
        $input = ['id' => $role, 'reason' => 'test', 'version' => $config['version']];
        $this->postJson($write, $input + ['permissions' => ['manage.users.edit']])->assertForbidden();
        $payload = $input + ['permissions' => ['audit.merchant.login']];
        $this->postJson($write, $payload)->assertOk();
        $this->postJson($write, $payload)->assertStatus(409);
        $this->withToken($normal)->getJson($target)->assertOk()->assertJsonPath('total', 1);
        $this->getJson($url.'login?source=funder&trace='.$trace)->assertForbidden();
        $this->getJson($url.'operation?source=merchant')->assertForbidden();
        $this->getJson($url.'login')->assertForbidden();
        $this->getJson($read)->assertOk()->assertJsonMissingPath('logChoices');
        $input['version'] = $this->withToken($root)->getJson($read)->json('version');
        $this->postJson($write, $input + ['permissions' => []])->assertOk();
        $this->withToken($normal)->getJson($target)->assertForbidden();
        $this->getJson($read)->assertOk();
        $this->assertDatabaseHas('vma_events', ['permission' => 'admin.manage.roles.logs', 'status' => 200]);
    }

    public function test_legacy_accounts_respect_identity_migration_and_dates(): void
    {
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($token);
        $base = ['panel' => 'admin', 'account' => '2', 'subject' => 'preview-admin', 'method' => 'POST', 'status' => 200, 'reason' => 'ok', 'created_at' => now()->utc()->subMinutes(3)];
        foreach (['login', 'local/account-migration', 'login'] as $action) {
            DB::table('vma_events')->insert($base + ['trace' => (string) Str::uuid(), 'endpoint' => $action]);
        }
        $url = '/api/admin/logs/login?account=2';
        $this->getJson($url)->assertOk()->assertJsonPath('total', 2)->assertJsonPath('items.0.username', 'admin')->assertJsonPath('items.0.historical_name', true)->assertJsonPath('items.1.username', null);
        $range = http_build_query(['username' => 'admin', 'start_time' => now()->utc()->subMinutes(5)->toDateTimeString(), 'end_time' => now()->utc()->toDateTimeString()]);
        $this->getJson($url.'&'.$range)->assertOk()->assertJsonPath('total', 1);
        $this->getJson($url.'&'.$range.'&days=7')->assertStatus(422);
    }

    public function test_central_catalog_is_bound_to_target_actor_and_revision(): void
    {
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['shop'] = ['id' => 'shop', 'user_type' => 20, 'name' => 'Shop', 'permissions' => ['workspace.read' => 'permission.workspace_read'],
            'menus' => [['path' => 'workspace', 'title' => 'menu.dashboard', 'permission' => 'workspace.read']]];
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        PanelStore::sync($panels);
        $root = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $role = DB::table('vma_user_roles')->where('account', '2')->value('role_id');
        DB::table('vma_role_permissions')->where('role_id', $role)->delete();
        DB::table('vma_role_permissions')->insert(['role_id' => $role, 'permission' => 'admin.manage.menus.read']);
        $second = $this->postJson('/api/admin/login', ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $url = '/api/admin/manage/';
        $this->withToken($second)->getJson($url.'menus/read')->assertOk()->assertJsonCount(1, 'panels');
        $this->getJson($url.'menus/read?target_panel=shop')->assertForbidden();
        $this->withToken($root)->getJson($url.'menus/read?target_panel=unknown')->assertForbidden();
        $this->getJson($url.'users/read?target_panel=shop')->assertStatus(422);
        $version = $this->getJson($url.'menus/read?target_panel=shop')->assertOk()->assertJsonCount(2, 'panels')->json('version');
        $data = ['target_panel' => 'shop', 'id' => 'workspace', 'label' => 'menu.dashboard', 'position' => 0, 'active' => false, 'reason' => '菜单维护', 'version' => $version];
        $this->postJson($url.'menus/edit', ['target_panel' => 'admin'] + $data)->assertStatus(409);
        $this->postJson($url.'menus/edit', ['permission' => 'manage.roles.edit'] + $data)->assertStatus(422);
        $this->postJson($url.'menus/edit', $data)->assertOk();
        $this->postJson($url.'menus/edit', $data)->assertStatus(409);
        $this->assertSame([], Catalog::resolve($panels['shop'], Catalog::scope('shop', 'subject-a'))['menus']);
        $this->getJson('/api/admin/menus')->assertJsonPath('0.path', '/admin/workspace');
        $version = $this->getJson($url.'permissions/read?target_panel=shop')->assertOk()->json('version');
        $this->postJson($url.'permissions/edit', ['target_panel' => 'shop', 'id' => 'workspace.read', 'label' => 'permission.workspace_read', 'active' => false, 'version' => $version, 'reason' => '停用'])->assertOk();
        PanelStore::sync($panels);
        $this->assertSame([], Catalog::resolve($panels['shop'], Catalog::scope('shop', 'subject-b'))['permissions']);
        $this->getJson('/api/admin/permissions')->assertJsonFragment(['admin.workspace.read']);
        $this->assertDatabaseHas('vma_events', ['panel' => 'admin', 'permission' => 'admin.manage.permissions.edit', 'status' => 200]);
    }

    public function test_menu_reordering_cannot_mix_groups_or_change_bindings(): void
    {
        $root = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $url = '/api/admin/manage/menus/';
        $version = $this->withToken($root)->getJson($url.'read')->assertOk()->json('version');
        $order = ['_/system/dictionary', '_/system/settings'];
        $data = ['id' => $order[0], 'position' => 0, 'active' => true, 'version' => $version, 'label' => 'menu.dictionary', 'reason' => '调整菜单'];
        $this->postJson($url.'edit', $data + ['order' => [$order[0], 'workspace']])->assertStatus(422);
        $this->postJson($url.'edit', $data + ['order' => $order])->assertOk();
        $nav = collect($this->getJson('/api/admin/me')->json('navigation'))->pluck('id')->all();
        $this->assertLessThan(array_search('settings', $nav), array_search('dictionary', $nav));
    }

    public function test_list_exports_recheck_scope_limit_fields_and_record_selection(): void
    {
        $login = '/api/admin/login';
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($root);
        $users = '/api/admin/manage/users/read?';
        $logs = '/api/admin/logs/login?';
        foreach ([$users, $logs, '/api/admin/manage/roles/read?'] as $url) {
            $this->getJson($url.'page_size=10')->assertOk()->assertJsonPath('page_size', 10)->assertJsonPath('can_export', true);
            $this->getJson($url.'page_size=999')->assertStatus(422);
            $this->getJson($url.'page_size=10&export_ids='.implode(',', range(1, 11)))->assertStatus(422);
        }
        $this->getJson($users.'active=0')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($users.'active=3')->assertStatus(422);
        $this->getJson($users.'active=0&export_ids=1')->assertStatus(409);
        $this->getJson($users.'export_ids=2,1')->assertOk()->assertJsonPath('items.0.id', 2)
            ->assertJsonMissingPath('items.0.email')->assertJsonMissingPath('choices')->assertJsonMissingPath('version');
        $trace = $this->getJson($logs.'page_size=20')->json('items.0.trace');
        $this->getJson($logs.'export_ids='.$trace)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonMissingPath('items.0.trace')->assertJsonMissingPath('items.0.context')
            ->assertJsonMissingPath('items.0.details');
        $audit = DB::table('vma_events')->latest('id')->first();
        $this->assertSame('current_page', json_decode($audit->details, true)['export']);
        $this->assertStringNotContainsString($trace, $audit->details);
        $this->getJson('/api/admin/manage/menus/read?export_ids=workspace')->assertOk()->assertJsonCount(1, 'items')->assertJsonMissingPath('panels');
        $this->getJson('/api/admin/manage/permissions/read?export_ids=workspace.read')->assertOk()->assertJsonCount(1, 'items');
        $this->getJson('/api/admin/manage/roles/read?export_ids=1')->assertOk()->assertJsonMissingPath('items.0.permissions');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $role = DB::table('vma_user_roles')->where('account', '2')->value('role_id');
        foreach (['admin.manage.users.read', 'admin.audit.admin.login'] as $key) {
            DB::table('vma_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission' => $key]);
        }
        $normal = $this->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $this->withToken($normal)->getJson($users.'page=1')->assertOk()->assertJsonPath('can_export', false);
        $this->getJson($users.'export_ids=1')->assertForbidden();
        $this->getJson($logs.'page=1')->assertOk()->assertJsonPath('can_export', false);
        $this->getJson($logs.'export_ids='.$trace)->assertForbidden();
    }

    public function test_root_visibility_applies_before_totals_trace_export_and_object_history(): void
    {
        $login = '/api/admin/login';
        $root = $this->postJson($login, ['username'=>'cmsadmin','password'=>'test-super'])->assertOk()->json('token');
        $role = DB::table('vma_user_roles')->where('account','2')->value('role_id');
        foreach (['login','operation'] as $type) {
            DB::table('vma_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission'=>'admin.audit.admin.'.$type]);
        }
        DB::table('preview_accounts')->where('id',2)->update(['password'=>password_hash('test-second',PASSWORD_DEFAULT)]);
        $normal = $this->postJson($login,['username'=>'admin','password'=>'test-second'])->assertOk()->json('token');
        $this->postJson($login,['username'=>'cmsadmin','password'=>'bad'])->assertUnauthorized();
        $base='/api/admin/logs/';
        $this->withToken($root)->getJson($base.'login?root_only=1')->assertOk()->assertJsonPath('total',2);
        $trace=DB::table('vma_events')->where('account','1')->value('trace');
        $this->withToken($normal)->getJson($base.'login?trace='.$trace)->assertOk()->assertJsonPath('total',0);
        $this->getJson($base.'login?username=cmsadmin')->assertJsonPath('total',0);
        $this->getJson($base.'login?root_only=1')->assertForbidden();
        $this->getJson($base.'login?export_ids='.$trace)->assertForbidden();
        $this->getJson($base.'login')->assertJsonPath('total',1);
        foreach (['1','2','2'] as $account) {
            $event=['panel'=>'admin','subject'=>'preview-admin','account'=>$account,'username'=>$account==='1'?'cmsadmin':'admin',
                'trace'=>(string) Str::uuid(),'endpoint'=>'manage/roles/edit','method'=>'POST'];
            app(\Chencongbao\LaravelVbenMultiAdmin\Logging\ActivityLogService::class)->record($event,
                ['target'=>31,'before'=>['active'=>true],'after'=>['active'=>false,'password'=>'hidden-marker']],hrtime(true),200,'ok');
        }
        $row=DB::table('vma_events')->latest('id')->first();
        $this->assertSame('manage.roles.edit',$row->event);
        $this->assertStringNotContainsString('hidden-marker',$row->details);
        $url=$base.'operation?trace='.$row->trace;
        $this->getJson($url,['Accept-Language'=>'zh-CN'])->assertOk()->assertJsonCount(1,'items.0.timeline')
            ->assertJsonPath('items.0.table_label','角色')->assertJsonPath('items.0.changes.0.field','启用状态')
            ->assertJsonPath('items.0.changes.0.after','禁用')->assertJsonMissing(['username'=>'cmsadmin']);
        $this->withToken($root)->getJson($url,['Accept-Language'=>'en-US'])->assertOk()->assertJsonCount(2,'items.0.timeline')
            ->assertJsonPath('items.0.changes.0.after','Disabled')->assertJsonPath('items.0.table_label','Roles');
        $this->getJson($url.'&root_only=1')->assertJsonPath('total',0);
    }

    public function test_column_settings_do_not_transfer_between_accounts(): void
    {
        $login = '/api/admin/login';
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $other = $this->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $path = '/api/admin/preferences/columns';
        $data = ['page_key' => 'profile.devices', 'revision' => 0, 'columns' => [['field' => 'client', 'visible' => true, 'width' => 185]]];
        $this->withToken($root)->postJson($path.'/save', $data)->assertOk();
        $this->withToken($other)->getJson($path.'?page_key=profile.devices')->assertJsonCount(0, 'columns');
        $data['columns'][0]['width'] = 310;
        $this->postJson($path.'/save', $data)->assertOk();
        $this->getJson($path.'?page_key=profile.devices')->assertJsonPath('columns.0.width', 310);
        $this->withToken($root)->getJson($path.'?page_key=profile.devices')->assertJsonPath('columns.0.width', 185);
    }
}
