<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginCaptcha;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\ActivityLogService;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PanelStore;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\RoleLinks;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\PanelMailer;
use Illuminate\Database\QueryException;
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

    public function test_combined_protection_save_is_atomic_and_does_not_require_an_ip_on_save(): void
    {
        $auth = ['username' => 'cmsadmin', 'password' => 'test-super'];
        $token = $this->postJson('/api/admin/login', $auth)->assertOk()->json('token');
        $policy = $this->withToken($token)->getJson('/api/admin/manage/protection/read')->assertOk()->json('policies.admin');
        unset($policy['mandatory']);
        $path = '/api/admin/manage/protection/edit';
        $body = ['panel_id' => 'admin', 'single_session' => true, 'require_totp' => true] + $policy;
        $this->postJson($path, ['policy_version' => 'outdated'] + $body)->assertStatus(409);
        $this->assertDatabaseCount('vma_login_protection', 0);
        $this->postJson($path, ['panel_id' => 'unknown'] + $body)->assertForbidden();
        $this->postJson($path, $body)->assertOk()->assertJsonPath('require_totp', true)->assertJsonPath('single_session', true);
        $this->assertDatabaseCount('vma_login_policies', 1);
        $this->flushHeaders();
        $this->postJson('/api/admin/login', $auth)->assertForbidden()->assertJsonPath('code', 'binding_ip_required');
    }

    public function test_session_controls_revoke_only_after_success_and_ip_changes_persist(): void
    {
        $auth = ['username' => 'cmsadmin', 'password' => 'test-super'];
        $login = fn () => $this->postJson('/api/admin/login', $auth)->assertOk()->json('token');
        $first = $login();
        $second = $login();
        $this->withToken($first)->getJson('/api/admin/me')->assertOk();
        $policy = $this->getJson('/api/admin/manage/protection/read')->assertOk()->json('policies.admin');
        $this->assertFalse($policy['single_session']);
        $this->assertFalse($policy['bind_ip']);
        unset($policy['mandatory']);
        $path = '/api/admin/manage/protection/edit';
        $body = ['panel_id' => 'admin', 'single_session' => true, 'bind_ip' => true] + $policy;
        $this->postJson($path, ['bind_ip' => 'false'] + $body)->assertStatus(422);
        $this->postJson($path, $body)->assertOk();
        $this->postJson('/api/admin/login', ['password' => 'incorrect'] + $auth)->assertUnauthorized();
        $this->withToken($second)->getJson('/api/admin/me')->assertOk();
        $latest = $login();
        $this->withToken($first)->getJson('/api/admin/me')->assertUnauthorized()->assertJsonPath('code', 'session_replaced');
        $this->withToken($second)->getJson('/api/admin/me')->assertUnauthorized();
        $this->withToken($latest)->getJson('/api/admin/me')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.2'])->getJson('/api/admin/me')->assertUnauthorized()->assertJsonPath('code', 'session_ip_changed');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->getJson('/api/admin/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('vma_devices', 0);
        foreach (['session_replaced', 'session_ip_changed'] as $reason) {
            $this->assertDatabaseHas('vma_events', ['reason' => $reason, 'panel' => 'admin']);
        }
    }

    public function test_release_operations_are_cli_only_even_for_super_admin(): void
    {
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/admin/me')->assertOk()->assertJsonPath('super_admin', true);
        $this->get('/admin/_/panels')->assertNotFound();
        $this->getJson('/api/admin/manage/panels/read')->assertNotFound();
        foreach (['publish', 'rollback'] as $action) {
            $this->postJson('/api/admin/manage/panels/'.$action, ['target' => 'admin'])->assertNotFound();
        }
        $this->getJson('/api/admin/manage/users/read')->assertOk();
    }

    public function test_audit_profile_only_restricts_authorized_source(): void
    {
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['admin']['security']['audit'] = ['full_ip' => false, 'login_export' => false, 'operation_export' => true];
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($token);
        $trace = $this->getJson('/api/admin/logs/login')->assertOk()->assertJsonPath('can_export', false)->json('items.0.trace');
        $this->getJson('/api/admin/logs/login?export_ids='.$trace)->assertForbidden();
        $this->getJson('/api/admin/logs/login?full_ip=1')->assertForbidden();
        $this->getJson('/api/admin/logs/operation')->assertOk()->assertJsonPath('can_export', true);
        $this->postJson('/api/admin/blacklist/block', ['ip' => '192.0.2.74', 'panels' => ['admin'], 'reason' => 'review'])->assertOk();
        $this->getJson('/api/admin/blacklist/read')->assertOk()->assertJsonPath('items.0.ip', '192.0.2.*');
    }

    public function test_login_ip_status_is_scoped_batched_and_permission_checked(): void
    {
        $login = '/api/admin/login';
        $logs = '/api/admin/logs/login';
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $normal = $this->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        $grant = fn ($key) => RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.'.$key]);
        $grant('audit.admin.login');
        foreach ([1, 2, 3, 4, 5, 6, 7, 7] as $n) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$n"])->postJson($login, ['username' => 'admin', 'password' => 'bad'])->assertUnauthorized();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $insert = fn ($n, $values = []) => DB::table('vma_login_blacklists')->insert($values + [
            'panel_id' => 'admin', 'ip' => "192.0.2.$n", 'type' => 'manual', 'blocked_at' => now('UTC')->subHour(), 'reason' => 'manual test',
        ]);
        $insert(1, ['panel_id' => 'merchant']);
        $insert(2, ['expires_at' => now('UTC')->subMinute()]);
        $insert(3, ['released_at' => now('UTC')]);
        $insert(4, ['type' => 'auto', 'reason' => 'login_failure_limit', 'expires_at' => now('UTC')->addHour()]);
        $insert(5, ['panel_id' => '*', 'reason' => 'private']);
        $insert(6);
        $insert(6, ['type' => 'auto']);
        $insert(7);
        $this->withToken($normal)->getJson($logs)->assertOk()->assertJsonMissingPath('items.0.ip_block')->assertJsonMissingPath('items.0.can_block');
        $grant('manage.blacklist.read');
        $masked = $this->getJson($logs)->assertOk()->json('items');
        $this->assertSame('192.0.2.*', $masked[0]['ip']);
        $this->assertSame(['type' => 'manual'], $masked[3]['ip_block']);
        $this->assertFalse($masked[7]['can_block']);
        $grant('manage.blacklist.block');
        $this->getJson($logs)->assertJsonPath('items.7.can_block', true);
        DB::enableQueryLog();
        $items = collect($this->withToken($root)->getJson($logs.'?full_ip=1')->assertOk()->json('items'));
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'vma_login_blacklists')));
        DB::disableQueryLog();
        $this->assertSame('manual', $items[0]['ip_block']['type']);
        $this->assertSame($items[0]['ip_block'], $items[1]['ip_block']);
        $byIp = $items->keyBy('ip');
        $this->assertFalse($byIp['127.0.0.1']['can_block']);
        foreach ([1, 2, 3] as $n) {
            $this->assertTrue($byIp["192.0.2.$n"]['can_block']);
        }
        $this->assertSame('auto', $byIp['192.0.2.4']['ip_block']['type']);
        $this->assertNotNull($byIp['192.0.2.4']['ip_block']['expires_at']);
        $this->assertSame('private', $byIp['192.0.2.5']['ip_block']['reason']);
        $this->assertSame('manual', $byIp['192.0.2.6']['ip_block']['type']);
        $this->assertFalse($byIp['192.0.2.6']['can_block']);
    }

    public function test_blacklist_scope_and_atomic_release(): void
    {
        $login = '/api/admin/login';
        $url = '/api/admin/blacklist/';
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $normal = $this->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        $this->withToken($normal)->getJson($url.'read')->assertForbidden();
        foreach (['audit.admin.login', 'manage.blacklist.read', 'manage.blacklist.block', 'manage.blacklist.batch', 'manage.blacklist.release'] as $key) {
            RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.'.$key]);
        }
        $ip = '192.0.2.41';
        $payload = ['panels' => ['admin'], 'ip' => $ip, 'reason' => 'review'];
        $this->postJson($url.'block', $payload)->assertForbidden();
        $this->getJson('/api/admin/logs/login?full_ip=1')->assertForbidden();
        $this->postJson($url.'block', ['log_id' => 1, 'source' => 'admin', 'panels' => ['admin'], 'reason' => 'test'])->assertForbidden();
        $this->withToken($root)->postJson($url.'block', ['ip' => '127.0.0.1'] + $payload, ['Accept-Language' => 'zh-CN'])
            ->assertStatus(422)->assertJsonPath('code', 'self_block')->assertJsonPath('message', '不能拉黑当前登录 IP');
        $this->postJson($url.'block', ['log_id' => 1, 'source' => 'admin', 'panels' => ['admin'], 'reason' => 'review'], ['Accept-Language' => 'en-US'])
            ->assertStatus(422)->assertJsonPath('message', 'You cannot block your current IP address.');
        $this->assertDatabaseCount('vma_login_blacklists', 0);
        $this->postJson($url.'block', ['panels' => ['unknown']] + $payload)->assertForbidden();
        $this->postJson($url.'block', $payload)->assertOk();
        $this->postJson($url.'block', $payload, ['Accept-Language' => 'zh-CN'])->assertStatus(409)->assertJsonPath('code', 'already_blocked')->assertJsonPath('message', '该 IP 已在黑名单中');
        $this->postJson($url.'block', ['ip' => '2001:db8::5', 'panels' => ['*']] + $payload)->assertOk();
        $this->withToken($normal)->getJson($url.'read')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.ip', '192.0.2.*');
        $batch = ['ids' => [1, 2], 'reason' => 'test'];
        $this->postJson($url.'batch', $batch)->assertForbidden();
        $this->assertDatabaseHas('vma_login_blacklists', ['id' => 1, 'released_at' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withToken($root)->postJson($url.'batch', $batch)->assertOk();
        $this->getJson($url.'read?state=released')->assertJsonPath('total', 2);
        $this->assertDatabaseHas('vma_events', ['reason' => 'ip_blocked']);
        $this->assertSame(2, DB::table('vma_events')->where('endpoint', 'blacklist/released')->count());
    }

    public function test_login_protection_has_independent_per_panel_grants(): void
    {
        $base = '/api/admin/';
        $root = $this->postJson($base.'login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $token = $this->postJson($base.'login', ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        $grant = fn ($key) => RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.'.$key], true);
        $read = $base.'manage/protection/read';
        $edit = $base.'manage/protection/edit';
        $data = ['panel_id' => 'admin', 'enabled' => true, 'threshold' => 3, 'minutes' => 10, 'durations' => [30, 360, 1440], 'revision' => 0, 'reason' => 'test'];
        $this->withToken($root)->getJson($base.'blacklist/read')->assertOk()->assertJsonMissingPath('policies');
        $this->postJson($base.'blacklist/policy', $data)->assertNotFound();
        $grant('manage.blacklist.policy');
        $grant('manage.settings.read');
        $this->withToken($token)->getJson($read)->assertForbidden();
        $this->postJson($edit, $data)->assertForbidden();
        $grant('manage.protection.admin.read');
        $this->getJson($read)->assertForbidden();
        $this->postJson($edit, $data)->assertForbidden();
        $grant('manage.protection.admin.edit');
        $this->postJson($edit, ['panel_id' => 'merchant'] + $data)->assertForbidden();
        $this->postJson($edit, ['panel_id' => '*'] + $data)->assertForbidden();
        $this->postJson($edit, $data)->assertForbidden();
        $this->getJson($base.'blacklist/read')->assertForbidden();
        $this->withToken($root)->postJson($edit, $data)->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($edit, $data)->assertStatus(409);
        $this->assertDatabaseHas('vma_events', ['endpoint' => 'manage/protection/edit', 'status' => 200, 'permission' => 'admin.manage.protection.admin.edit']);
    }

    public function test_automatic_login_blocks_expire(): void
    {
        $login = '/api/admin/login';
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($root)->postJson('/api/admin/manage/protection/edit', ['panel_id' => 'admin', 'enabled' => true, 'threshold' => 2, 'minutes' => 10, 'durations' => [30, 360, 1440], 'revision' => 0])->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55']);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson($login, ['username' => 'admin', 'password' => 'incorrect'])->assertUnauthorized();
        }
        $this->assertDatabaseHas('vma_login_blacklists', ['type' => 'auto', 'ip' => '192.0.2.55']);
        $this->postJson($login, ['username' => 'admin', 'password' => 'incorrect'])->assertForbidden();
        $this->travel(31)->minutes();
        $this->postJson($login, ['username' => 'admin', 'password' => 'incorrect'])->assertUnauthorized();
    }

    public function test_role_batch_is_scoped_atomic_and_audited(): void
    {
        $root = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($root);
        $url = '/api/admin/manage/roles/';
        $ids = [];
        foreach (['one', 'two', 'foreign'] as $code) {
            $ids[] = DB::table('vma_roles')->insertGetId([
                'panel' => $code === 'foreign' ? 'merchant' : 'admin', 'subject' => 'preview-admin',
                'code' => $code, 'label' => $code, 'managed' => true, 'active' => true,
            ]);
        }
        $data = ['version' => $this->getJson($url.'read')->assertOk()->json('version'), 'active' => false, 'reason' => 'review'];
        $this->postJson($url.'batch', ['ids' => $ids] + $data)->assertForbidden();
        $valid = ['ids' => array_slice($ids, 0, 2)] + $data;
        DB::statement("CREATE TRIGGER fail_second BEFORE UPDATE ON vma_roles WHEN OLD.code = 'two' BEGIN SELECT RAISE(ABORT, 'test'); END");
        $this->assertTrue($this->postJson($url.'batch', $valid)->isServerError());
        $this->assertEquals(3, DB::table('vma_roles')->whereIn('id', $ids)->where('active', true)->count());
        DB::statement('DROP TRIGGER fail_second');
        $this->postJson($url.'batch', $valid)->assertOk();
        $this->assertEquals(1, DB::table('vma_roles')->whereIn('id', $ids)->where('active', true)->count());
        $events = DB::table('vma_events')->pluck('details')->filter(fn ($d) => str_contains($d, 'batch_disable'));
        $this->assertCount(2, $events);
        $this->assertCount(1, $events->filter(fn ($d) => str_contains($d, 'parent_trace')));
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

    public function test_module_switches_apply_to_root_without_disabling_audit_or_authentication(): void
    {
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['admin']['modules'] = array_fill_keys(array_keys($panels['admin']['modules']), false);
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $this->withToken($token);
        $this->getJson('/api/admin/me')->assertOk()->assertJsonPath('super_admin', true)->assertJsonCount(0, 'log_sources');
        foreach (['manage/users/read', 'manage/settings/read', 'manage/brand/read', 'manage/protection/read', 'devices', 'profile/devices', 'blacklist/read', 'logs/login', 'logs/operation'] as $path) {
            $this->getJson('/api/admin/'.$path)->assertNotFound();
        }
        $this->postJson('/api/admin/security/start')->assertNotFound();
        $permissions = $this->getJson('/api/admin/permissions')->assertOk()->json();
        $this->assertNotContains('admin.manage.users.read', $permissions);
        $this->assertNotContains('admin.audit.admin.login', $permissions);
        $this->assertDatabaseHas('vma_events', ['panel' => 'admin', 'endpoint' => 'me', 'status' => 200]);
        $this->postJson('/api/admin/logout')->assertOk();
    }

    public function test_root_requires_protected_role_but_no_individual_grants(): void
    {
        $role = DB::table('vma_role_users')->where('account', '1')->value('role_id');
        $this->assertDatabaseHas('vma_roles', ['id' => $role, 'code' => 'super_admin', 'managed' => false]);
        $this->assertDatabaseMissing('vma_role_permissions', ['role_id' => $role]);
        $this->assertDatabaseHas('preview_accounts', ['id' => 2, 'username' => 'admin']);
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/admin/permissions')->assertOk()->assertJsonFragment(['admin.future.read'])->assertJsonFragment(['admin.manage.users.edit']);
        $this->getJson('/api/admin/menus')->assertOk()->assertJsonCount(2);
        $this->getJson('/api/admin/manage/users/read')->assertOk()->assertJsonPath('items.0.super_admin', true)->assertJsonPath('items.0.editable', false)->assertJsonPath('items.1.super_admin', false);
        $this->getJson('/api/admin/manage/brand/read')->assertOk();
        $this->assertTrue(json_decode(DB::table('vma_events')->latest('id')->value('details'), true)['super_admin']);
        $url = '/api/admin/manage/roles/';
        $version = $this->getJson($url.'read')->assertOk()->assertJsonPath('items.0.super_admin', true)->assertJsonPath('items.0.editable', false)->json('version');
        foreach (['logs', 'grant'] as $action) {
            $this->postJson($url.$action, ['id' => $role, 'permissions' => [], 'version' => $version, 'reason' => 'test'])->assertForbidden();
        }
        DB::table('vma_roles')->where('id', $role)->update(['active' => false]);
        $this->getJson('/api/admin/manage/users/read')->assertForbidden();
        DB::table('vma_roles')->where('id', $role)->update(['active' => true]);
        DB::table('preview_accounts')->where('id', 1)->update(['username' => 'different']);
        $this->getJson('/api/admin/permissions')->assertExactJson([]);
        $this->getJson('/api/admin/manage/users/read')->assertForbidden();
        DB::table('preview_accounts')->where('id', 2)->update(['username' => 'cmsadmin', 'password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $other = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-second'])->assertOk()->json('token');
        $this->withToken($other)->getJson('/api/admin/menus')->assertJsonCount(1);
        DB::table('vma_role_users')->where('account', '2')->delete();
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
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        // Legacy read grants do not identify a log source and cannot authorize one.
        foreach (['login_logs', 'operation_logs'] as $resource) {
            RoleLinks::grant([
                'role_id' => $role,
                'permission' => 'admin.manage.'.$resource.'.read',
            ]);
        }
        $this->withToken($normal)->getJson($url.'operation?source=admin')->assertForbidden();
        $this->getJson($url.'login?source=admin')->assertForbidden();
        $this->getJson('/api/admin/blacklist/read')->assertForbidden();
        $this->getJson('/api/admin/manage/protection/read')->assertForbidden();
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
        $this->getJson($read)->assertForbidden();
        $input['version'] = $this->withToken($root)->getJson($read)->json('version');
        $this->postJson($write, $input + ['permissions' => []])->assertOk();
        $this->withToken($normal)->getJson($target)->assertForbidden();
        $this->getJson($read)->assertForbidden();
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
        $panels['shop'] = ['id' => 'shop', 'user_type' => 20, 'name' => 'Shop', 'permissions' => ['orders.read' => 'permission.workspace_read'],
            'menus' => [['path' => 'orders', 'title' => 'menu.dashboard', 'permission' => 'orders.read']]];
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        PanelStore::sync($panels);
        $root = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        DB::table('vma_role_permissions')->where('role_id', $role)->delete();
        RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.manage.menus.read']);
        $second = $this->postJson('/api/admin/login', ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $url = '/api/admin/manage/';
        $this->withToken($second)->getJson($url.'menus/read')->assertForbidden();
        $this->getJson('/api/admin/me')->assertJsonPath('platform', []);
        $this->getJson($url.'settings/read', ['X-VMA-Target' => 'admin'])->assertForbidden();
        $global = ['X-VMA-Target' => 'admin', 'X-VMA-Scope' => 'global'];
        $this->getJson($url.'settings/read', $global)->assertForbidden();
        $this->getJson($url.'smtp/read', $global)->assertForbidden();
        $profile = $this->withToken($root)->getJson('/api/admin/me')->assertOk()->json();
        $this->getJson($url.'settings/read', ['X-VMA-Target' => 'shop'] + $global)->assertForbidden();
        $this->getJson($url.'smtp/read')->assertForbidden();
        $this->getJson($url.'smtp/read', ['X-VMA-Target' => 'shop'] + $global)->assertForbidden();
        $mailVersion = $this->getJson($url.'smtp/read', $global)->assertOk()->json('version');
        $mail = ['host' => 'smtp.example.test', 'port' => 465, 'username' => 'example', 'secret' => bin2hex(random_bytes(12)), 'from' => 'sender@example.test', 'name' => 'Sender', 'enabled' => false, 'version' => $mailVersion];
        $this->postJson($url.'smtp/edit', $mail, $global)->assertOk();
        $this->postJson($url.'smtp/edit', $mail, $global)->assertStatus(409);
        $this->getJson($url.'smtp/read', $global)->assertJsonPath('enabled', true)->assertJsonMissingPath('settings.secret')->assertJsonPath('settings.host', 'smtp.example.test');
        $this->assertSame('smtp.example.test', PanelMailer::deliveryConfig(Catalog::scope('shop', 'example'))['host']);
        $globalVersion = $this->getJson($url.'settings/read', $global)->assertOk()->json('version');
        $defaults = ['welcome' => 'Global welcome', 'version' => $globalVersion];
        $this->postJson($url.'settings/edit', $defaults)->assertStatus(409);
        $this->postJson($url.'settings/edit', $defaults, $global)->assertOk();
        $this->postJson($url.'settings/edit', $defaults, $global)->assertStatus(409);
        $this->getJson('/api/admin/me')->assertJsonPath('welcome', 'Global welcome');
        $this->assertEmpty(array_intersect(['menus', 'roles', 'permissions'], array_column($profile['navigation'], 'id')));
        $shop = collect($profile['platform'])->firstWhere('id', 'shop');
        $this->assertSame(['menus', 'roles', 'permissions', 'settings'], $shop['functions']);
        $headers = ['X-VMA-Target' => 'shop', 'X-VMA-Scope' => $shop['subjects'][0]['value']];
        $this->getJson($url.'roles/read', ['X-VMA-Scope' => 'bad'] + $headers)->assertForbidden();
        $this->getJson($url.'users/read', $headers)->assertForbidden();
        $this->getJson($url.'menus/read?target_panel=admin', $headers)->assertForbidden();
        $version = $this->getJson($url.'settings/read', $headers)->assertOk()->json('version');
        $this->getJson($url.'settings/read', $headers)->assertJsonPath('items.0.welcome', 'Global welcome');
        $settings = ['welcome' => 'Shop welcome', 'page_size' => 20, 'version' => $version, 'reason' => 'shop only'];
        $this->postJson($url.'settings/edit', $settings)->assertStatus(409);
        $this->postJson($url.'settings/edit', $settings, $headers)->assertOk();
        $this->getJson($url.'settings/read', $headers)->assertJsonPath('items.0.welcome', 'Shop welcome');
        $this->getJson($url.'settings/read', $global)->assertJsonPath('items.0.welcome', 'Global welcome');
        $this->getJson($url.'settings/read')->assertJsonMissing(['welcome' => 'Shop welcome']);
        $version = $this->getJson($url.'roles/read', $headers)->assertOk()->assertJsonPath('total', 0)->json('version');
        $this->postJson($url.'roles/create', ['version' => $version, 'code' => 'reader', 'label' => 'Reader', 'reason' => 'shop role'], $headers)->assertOk();
        $snapshot = $this->getJson($url.'roles/read', $headers)->assertOk()->assertJsonPath('total', 1)->json();
        $edit = ['version' => $snapshot['version'], 'id' => $snapshot['items'][0]['id'], 'label' => 'New label', 'active' => true, 'reason' => 'shop edit'];
        $this->postJson($url.'roles/edit', ['id' => $role] + $edit, $headers)->assertForbidden();
        $this->postJson($url.'roles/edit', $edit, $headers)->assertOk();
        DB::table('vma_roles')->insert(['panel' => 'shop', 'subject' => 'second', 'code' => 'other', 'label' => 'Other', 'managed' => true]);
        $other = ['X-VMA-Scope' => Catalog::scope('shop', 'second')] + $headers;
        $this->getJson($url.'roles/read', $other)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.code', 'other');
        $this->getJson($url.'settings/read', $other)->assertJsonMissing(['welcome' => 'Shop welcome']);
        $this->getJson($url.'roles/read', $headers)->assertJsonPath('items.0.label', 'New label');
        $this->assertDatabaseMissing('vma_roles', ['panel' => 'admin', 'code' => 'reader']);
        $this->withToken($second);
        $this->getJson($url.'menus/read?target_panel=shop')->assertForbidden();
        $this->withToken($root)->getJson($url.'menus/read?target_panel=unknown')->assertForbidden();
        $this->getJson($url.'users/read?target_panel=shop')->assertStatus(422);
        $version = $this->getJson($url.'menus/read?target_panel=shop')->assertOk()->assertJsonCount(2, 'panels')->json('version');
        $data = ['target_panel' => 'shop', 'id' => 'orders', 'label' => 'menu.dashboard', 'position' => 0, 'active' => false, 'reason' => '菜单维护', 'version' => $version];
        $this->postJson($url.'menus/edit', ['target_panel' => 'admin'] + $data)->assertStatus(409);
        $this->postJson($url.'menus/edit', ['permission' => 'manage.roles.edit'] + $data)->assertStatus(422);
        $this->postJson($url.'menus/edit', $data)->assertOk();
        $this->postJson($url.'menus/edit', $data)->assertStatus(409);
        $this->assertSame([], Catalog::resolve($panels['shop'], Catalog::scope('shop', 'subject-a'))['menus']);
        $this->getJson('/api/admin/menus')->assertJsonPath('0.path', '/admin/workspace');
        $version = $this->getJson($url.'permissions/read?target_panel=shop')->assertOk()->json('version');
        $this->postJson($url.'permissions/edit', ['target_panel' => 'shop', 'id' => 'orders.read', 'label' => 'permission.workspace_read', 'active' => false, 'version' => $version, 'reason' => '停用'])->assertOk();
        PanelStore::sync($panels);
        $this->assertSame([], Catalog::resolve($panels['shop'], Catalog::scope('shop', 'subject-b'))['permissions']);
        $this->getJson('/api/admin/permissions')->assertJsonFragment(['admin.manage.users.read']);
        $this->assertDatabaseHas('vma_events', ['panel' => 'admin', 'permission' => 'admin.manage.permissions.edit', 'status' => 200]);
    }

    public function test_builtin_home_is_not_persisted_or_granted_during_upgrade(): void
    {
        $panels = app(Registry::class)->all();
        $role = DB::table('vma_roles')->where('panel', 'admin')->value('id');
        DB::table('vma_permissions')->insert(['panel_id' => 'admin', 'code' => 'workspace.read', 'label' => 'permission.workspace_read']);
        DB::table('vma_menus')->insert(['panel_id' => 'admin', 'code' => 'workspace', 'label' => 'menu.dashboard']);
        DB::table('vma_permission_menus')->insert(['panel_id' => 'admin'] + PanelStore::binding('admin', 'workspace', 'workspace.read'));
        RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.workspace.read']);
        DB::table('vma_role_menus')->insert(['panel_id' => 'admin', 'role_id' => $role] + PanelStore::binding('admin', 'workspace'));
        PanelStore::sync($panels);
        PanelStore::sync($panels);
        $this->assertDatabaseMissing('vma_menus', ['code' => 'workspace']);
        $this->assertDatabaseMissing('vma_permissions', ['code' => 'workspace.read']);
        $this->assertDatabaseMissing('vma_role_permissions', ['permission' => 'admin.workspace.read']);
        $this->assertDatabaseMissing('vma_role_menus', ['menu' => 'workspace']);
        $this->assertDatabaseHas('vma_menus', ['code' => '_/access/users']);
    }

    public function test_menu_reordering_cannot_mix_groups_or_change_bindings(): void
    {
        $root = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $url = '/api/admin/manage/menus/';
        $version = $this->withToken($root)->getJson($url.'read')->assertOk()->json('version');
        $order = ['_/access/devices', '_/access/users', '_/access/roles', '_/access/permissions', '_/access/menus'];
        $data = ['id' => $order[0], 'position' => 0, 'active' => true, 'version' => $version, 'label' => 'menu.devices', 'reason' => '调整菜单'];
        $this->postJson($url.'edit', $data + ['order' => [$order[0], 'workspace']])->assertStatus(422);
        $this->postJson($url.'edit', $data + ['order' => $order])->assertOk();
        $nav = collect($this->getJson('/api/admin/me')->json('navigation'))->pluck('id')->all();
        $this->assertNotContains('dictionary', $nav);
        $this->assertLessThan(array_search('users', $nav), array_search('devices', $nav));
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
        $this->getJson('/api/admin/manage/menus/read?export_ids=_/access/users')->assertOk()->assertJsonCount(1, 'items')->assertJsonMissingPath('panels');
        $this->getJson('/api/admin/manage/permissions/read?export_ids=manage.users.read')->assertOk()->assertJsonCount(1, 'items');
        $this->getJson('/api/admin/manage/roles/read?export_ids=1')->assertOk()->assertJsonMissingPath('items.0.permissions');
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        foreach (['admin.manage.users.read', 'admin.audit.admin.login'] as $key) {
            RoleLinks::grant(['role_id' => $role, 'permission' => $key], true);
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
        $root = $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->json('token');
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        foreach (['login', 'operation'] as $type) {
            RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.audit.admin.'.$type], true);
        }
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $normal = $this->postJson($login, ['username' => 'admin', 'password' => 'test-second'])->assertOk()->json('token');
        $this->postJson($login, ['username' => 'cmsadmin', 'password' => 'bad'])->assertUnauthorized();
        $base = '/api/admin/logs/';
        $this->withToken($root)->getJson($base.'login?root_only=1')->assertOk()->assertJsonPath('total', 2);
        $trace = DB::table('vma_events')->where('account', '1')->value('trace');
        $this->withToken($normal)->getJson($base.'login?trace='.$trace)->assertOk()->assertJsonPath('total', 0);
        $this->getJson($base.'login?username=cmsadmin')->assertJsonPath('total', 0);
        $this->getJson($base.'login?root_only=1')->assertForbidden();
        $this->getJson($base.'login?export_ids='.$trace)->assertForbidden();
        $this->getJson($base.'login')->assertJsonPath('total', 1);
        DB::table('vma_role_permissions')->where('role_id', $role)->whereIn('permission', ['admin.manage.login.statistics', 'admin.manage.login.analysis', 'admin.manage.operation.statistics'])->delete();
        $this->getJson($base.'login?statistics=basic')->assertForbidden();
        foreach (['statistics', 'analysis'] as $grant) {
            RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.manage.login.'.$grant]);
            if ($grant === 'statistics') {
                $this->getJson($base.'login?statistics=detail')->assertForbidden();
            }
        }
        $this->getJson($base.'login?statistics=detail')->assertOk()->assertJsonPath('metrics.total', 1)->assertJsonPath('groups.daily.0.amount', 1);
        $this->getJson($base.'login?statistics=basic&username=cmsadmin')->assertOk()->assertJsonPath('metrics.total', 0);
        $this->getJson($base.'login?statistics=basic&root_only=1')->assertForbidden();
        $this->getJson($base.'operation?statistics=basic')->assertForbidden();
        foreach (['1', '2', '2'] as $account) {
            $event = ['panel' => 'admin', 'subject' => 'preview-admin', 'account' => $account, 'username' => $account === '1' ? 'cmsadmin' : 'admin',
                'trace' => (string) Str::uuid(), 'endpoint' => 'manage/roles/edit', 'method' => 'POST'];
            app(ActivityLogService::class)->record($event,
                ['target' => 31, 'before' => ['active' => true], 'after' => ['active' => false, 'password' => 'hidden-marker']], hrtime(true), 200, 'ok');
        }
        $row = DB::table('vma_events')->latest('id')->first();
        $this->assertSame('manage.roles.edit', $row->event);
        $this->assertStringNotContainsString('hidden-marker', $row->details);
        $url = $base.'operation?trace='.$row->trace;
        $this->getJson($url, ['Accept-Language' => 'zh-CN'])->assertOk()->assertJsonCount(1, 'items.0.timeline')
            ->assertJsonPath('items.0.table_label', '角色')->assertJsonPath('items.0.changes.0.field', '启用状态')
            ->assertJsonPath('items.0.changes.0.after', '禁用')->assertJsonMissing(['username' => 'cmsadmin']);
        $this->withToken($root)->getJson($url, ['Accept-Language' => 'en-US'])->assertOk()->assertJsonCount(2, 'items.0.timeline')
            ->assertJsonPath('items.0.changes.0.after', 'Disabled')->assertJsonPath('items.0.table_label', 'Roles');
        $this->getJson($url.'&root_only=1')->assertJsonPath('total', 0);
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

    public function test_numeric_grants_cannot_cross_panels_or_alias_another_permission(): void
    {
        DB::connection()->getSchemaBuilder()->enableForeignKeyConstraints();
        $role = DB::table('vma_roles')->insertGetId(['panel' => 'admin', 'subject' => 'preview-admin', 'code' => 'empty']);
        $first = DB::table('vma_permissions')->where('panel_id', 'admin')->first();
        DB::table('vma_panels')->insert(['panel_id' => 'isolated', 'name' => 'Isolated', 'user_type' => 990]);
        $foreign = DB::table('vma_permissions')->insertGetId(['panel_id' => 'isolated', 'code' => $first->code, 'label' => 'Isolated']);
        foreach ([[$foreign, $first->qualified], [$first->id, 'admin.not-the-same']] as [$id,$key]) {
            try {
                DB::table('vma_role_permissions')->insert(['panel_id' => 'admin', 'role_id' => $role, 'permission_id' => $id, 'permission' => $key]);
                $this->fail('Foreign or mismatched permission accepted');
            } catch (QueryException $e) {
                $this->assertStringContainsString('FOREIGN KEY', $e->getMessage());
            }
        }
    }
}
