<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginCaptcha;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\RoleLinks;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Chencongbao\Tianai\Captcha;
use Chencongbao\Tianai\CaptchaServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\TestCase;

require_once __DIR__.'/../examples/Directory.php';

final class LoginPolicyTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [SanctumServiceProvider::class, CaptchaServiceProvider::class, MultiAdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('laravel-vben-multi-admin.panels', __DIR__.'/PolicyPanels');
        $app['config']->set('laravel-vben-multi-admin.identity_provider', Directory::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->loadMigrationsFrom(__DIR__.'/../vendor/laravel/sanctum/database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        Directory::seed(rootHash: password_hash('test-super', PASSWORD_DEFAULT));
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->app->instance(LoginCaptcha::class, new class extends LoginCaptcha
        {
            protected function verifyPuzzle(string $proof, Request $r, string $panel): bool
            {
                return $proof === str_repeat('a', 48);
            }
        });
        $token = $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super', 'captcha_token' => str_repeat('a', 48)])->assertOk()->json('token');
        $this->withToken($token);
    }

    public function test_only_panel_routes_are_registered_and_standalone_routes_are_optional(): void
    {
        $this->assertFalse(config('tianai.routes_enabled'));
        $this->assertInstanceOf(Captcha::class, app(Captcha::class));
        foreach (['gen', 'check'] as $step) {
            $this->postJson('/captcha/'.$step, [])->assertNotFound();
            $this->assertFalse(app('router')->has('tianai.'.$step));
            $this->assertTrue(app('router')->has('multi.admin.captcha.'.$step));
        }
        $this->get('/api/admin/captcha/client')->assertOk();
        $this->postJson('/api/unknown/captcha/gen', [])->assertNotFound();
        $router = new Router(app('events'), app());
        $provider = new CaptchaServiceProvider(app());
        $provider->boot($router);
        $this->assertCount(0, $router->getRoutes());
        $defaults = require dirname((new \ReflectionClass(Captcha::class))->getFileName(), 2).'/config/tianai.php';
        config(['tianai.routes_enabled' => $defaults['routes_enabled']]);
        $provider->boot($router);
        $this->assertCount(2, $router->getRoutes());
    }

    public function test_panel_scope_rejects_foreign_challenges_and_preserves_the_original(): void
    {
        $admin = app(Registry::class)->get('admin');
        $policy = LoginPolicy::read($admin);
        $request = Request::create('/', 'POST');
        $challenge = LoginCaptcha::run($request, $admin, $policy, [], 'login')['data'];
        $body = ['id' => $challenge['id'], 'data' => []];
        $scope = LoginPolicy::scope('admin').':login:'.$policy['version'].':';
        $key = 'tac:'.$scope.'challenge:'.$challenge['id'];
        $this->assertTrue(Cache::has($key));
        $this->assertSame('login', Cache::get($key)['scene']);
        $preview = LoginCaptcha::run($request, $admin, $policy, ['type' => 'ROTATE'], 'preview:1')['data'];
        $previewKey = 'tac:'.LoginPolicy::scope('admin').':preview:1:'.$policy['version'].':challenge:'.$preview['id'];
        $this->assertSame('preview', Cache::get($previewKey)['scene']);
        foreach (['login', 'preview:2'] as $other) {
            $this->assertSame(4001, LoginCaptcha::run($request, $admin, $policy, ['id' => $preview['id'], 'data' => []], $other)['code']);
            $this->assertTrue(Cache::has($previewKey));
        }
        $this->postJson('/api/admin/captcha/gen', ['scene' => 'preview'])->assertStatus(422);
        $this->assertFalse(Cache::has('tac:challenge:'.$challenge['id']));
        foreach ([[['id' => 'shop'] + $admin, $policy, 'login'], [$admin, ['version' => 'new'] + $policy, 'login'], [$admin, $policy, 'preview:1']] as [$panel,$rules,$purpose]) {
            $this->assertSame(4001, LoginCaptcha::run($request, $panel, $rules, $body, $purpose)['code']);
            $this->assertTrue(Cache::has($key));
        }
        $this->assertSame(4001, LoginCaptcha::run($request, $admin, $policy, $body, 'login')['code']);
        $this->assertFalse(Cache::has($key));
    }

    public function test_unprivileged_and_wrong_subject_cannot_manage_login(): void
    {
        $path = '/api/admin/manage/security/';
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['admin']['security_subject'] = 'other';
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $this->getJson($path.'read')->assertForbidden();
        $this->postJson($path.'edit', [])->assertForbidden();
        $panels['admin']['security_subject'] = 'preview-admin';
        unset($panels['admin']['super_admin_subject']);
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $this->getJson($path.'read')->assertForbidden();
        $this->postJson($path.'preview', ['type' => 'ROTATE'])->assertForbidden();
        $this->assertDatabaseCount('vma_login_policies', 0);
    }

    public function test_delegated_security_editor_cannot_change_or_preview_captcha(): void
    {
        $path = '/api/admin/manage/security/';
        DB::table('preview_accounts')->where('id', 2)->update(['password' => password_hash('test-second', PASSWORD_DEFAULT)]);
        $role = DB::table('vma_role_users')->where('account', '2')->value('role_id');
        foreach (['settings.read', 'security.read', 'security.edit'] as $key) {
            RoleLinks::grant(['role_id' => $role, 'permission' => 'admin.manage.'.$key], true);
        }
        $this->flushHeaders();
        $token = $this->postJson('/api/admin/login', ['username' => 'admin', 'password' => 'test-second', 'captcha_token' => str_repeat('a', 48)])->assertOk()->json('token');
        $policy = $this->withToken($token)->getJson($path.'read')->assertOk()->json();
        unset($policy['available'],$policy['mandatory']);
        $policy += ['reason' => 'Policy test', 'login' => 'admin', 'password' => 'test-second'];
        $this->postJson($path.'preview', ['type' => 'ROTATE'])->assertForbidden();
        $this->postJson($path.'edit', ['enabled' => false] + $policy)->assertForbidden();
        $this->getJson($path.'read')->assertJsonPath('enabled', true);
    }

    public function test_every_available_type_round_trips_and_issues_separate_challenges(): void
    {
        $path = '/api/admin/manage/security/';
        // The setup double only opens the settings session. Exercise the real verifier below.
        $this->app->forgetInstance(LoginCaptcha::class);
        $this->assertSame(LoginCaptcha::class, get_class(app(LoginCaptcha::class)));
        $original = $this->getJson($path.'read')->assertOk()->json();
        $version = $original['version'];
        $auth = ['login' => 'cmsadmin', 'password' => 'test-super', 'reason' => 'Verify each challenge type'];
        $base = $original;
        unset($base['available'],$base['mandatory']);
        foreach ($original['available'] as $type) {
            $this->travel(61)->seconds();
            $payload = ['version' => $version, 'mode' => 'fixed', 'types' => [$type]] + $auth + $base;
            $saved = $this->postJson($path.'edit', $payload)->assertOk()->assertJsonPath('mode', 'fixed')->assertJsonPath('types', [$type])->json();
            $this->assertNotSame($version, $saved['version']);
            $version = $saved['version'];
            $this->getJson($path.'read')->assertOk()->assertExactJson($saved);
            $preview = $this->postJson($path.'preview', ['type' => $type])->assertOk()->assertJsonPath('code', 200)->assertJsonPath('data.type', $type)->json('data');
            $login = $this->postJson('/api/admin/captcha/gen', [])->assertOk()->assertJsonPath('code', 200)->assertJsonPath('data.type', $type)->json('data');
            $this->assertNotSame($preview['id'], $login['id']);
            foreach ([$preview, $login] as $q) {
                $this->assertStringStartsWith('data:image/png;base64,', $q['backgroundImage']);
                $this->assertArrayNotHasKey('answer', $q);
            }
            $this->postJson($path.'check', ['id' => $login['id'], 'data' => ['trackList' => []]])->assertOk()->assertJsonPath('code', 4001);
            $this->postJson('/api/admin/captcha/check', ['id' => $preview['id'], 'data' => ['trackList' => []]])->assertOk()->assertJsonPath('code', 4001);
            $credentials = ['username' => 'cmsadmin', 'password' => 'test-super'];
            $this->postJson('/api/admin/login', $credentials)->assertStatus(428);
            // Question identifiers must never be accepted as completed login proofs.
            foreach ([$preview, $login] as $challenge) {
                $this->postJson('/api/admin/login', $credentials + ['captcha_token' => $challenge['id']])->assertStatus(428);
            }
            $this->postJson($path.'check', ['id' => $preview['id'], 'data' => ['trackList' => []]])
                ->assertOk()->assertJsonPath('code', 4001);
            $this->postJson('/api/admin/captcha/check', ['id' => $login['id'], 'data' => ['trackList' => []]])
                ->assertOk()->assertJsonPath('code', 4001);
        }
        $this->postJson($path.'edit', ['version' => $version] + $auth + $base)->assertOk();
        $restored = $this->getJson($path.'read')->assertOk()->json();
        unset($restored['version'],$original['version']);
        $this->assertSame($original, $restored);
    }

    public function test_totp_only_save_cannot_write_captcha_fields(): void
    {
        $path = '/api/admin/manage/security/';
        $state = $this->getJson($path.'read')->assertOk()->json();
        $body = ['version' => $state['version'], 'require_totp' => true];
        $this->postJson($path.'edit', $body + ['trigger' => 'after_failure'])->assertStatus(422);
        $this->postJson($path.'edit', $body)->assertOk()->assertJsonPath('require_totp', true)->assertJsonPath('enabled', $state['enabled']);
    }

    public function test_direct_captcha_save_is_audited_and_cannot_edit_totp(): void
    {
        $path = '/api/admin/manage/security/';
        $state = $this->getJson($path.'read')->assertOk()->json();
        $totp = $state['require_totp'];
        unset($state['available'], $state['mandatory'], $state['require_totp']);
        $state['enabled'] = false;
        $this->postJson($path.'edit', ['require_totp' => ! $totp] + $state)->assertStatus(422);
        $this->postJson($path.'edit', $state)->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('require_totp', $totp);
        $this->assertDatabaseHas('vma_events', ['endpoint' => 'manage/security/edit', 'status' => 200]);
        $this->postJson($path.'edit', $state)->assertStatus(409);
    }

    public function test_after_failure_trigger_is_checked_by_login_and_resets_on_success(): void
    {
        $path = '/api/admin/manage/security/';
        $state = $this->getJson($path.'read')->assertOk()->assertJsonPath('trigger', 'always')->json();
        unset($state['available'], $state['mandatory']);
        $payload = ['login' => 'cmsadmin', 'password' => 'test-super', 'reason' => 'policy test'] + $state;
        $this->postJson($path.'edit', ['trigger' => 'other'] + $payload)->assertStatus(422);
        $this->postJson($path.'edit', ['trigger' => 'after_failure'] + $payload)->assertOk();
        $user = ['username' => 'cmsadmin', 'password' => 'test-super'];
        $gen = '/api/admin/captcha/gen';
        $login = '/api/admin/login';
        $this->postJson($gen)->assertJsonPath('code', 204);
        $this->postJson($login, ['otp' => '000000'] + $user)->assertStatus(428);
        $this->postJson($login, ['password' => 'incorrect'] + $user)->assertUnauthorized();
        $this->postJson($gen)->assertJsonPath('code', 200);
        $this->postJson($login, $user)->assertStatus(428);
        $this->postJson($login, ['captcha_token' => str_repeat('a', 48)] + $user)->assertOk();
        $this->postJson($gen)->assertJsonPath('code', 204);
        $this->postJson($login, ['password' => 'incorrect'] + $user)->assertUnauthorized();
        $this->travel(901)->seconds();
        $this->postJson($gen)->assertJsonPath('code', 204);
    }

    public function test_modes_preview_and_version(): void
    {
        $path = '/api/admin/manage/security/';
        $gen = '/api/admin/captcha/gen';
        $state = $this->getJson($path.'read')->assertOk()->assertJsonPath('mode', 'random')->assertJsonCount(4, 'types')->json();
        $this->postJson($gen.'?type=SLIDER', [])->assertStatus(422);
        $this->assertContains($this->postJson($gen, [])->assertOk()->json('data.type'), $state['types']);
        foreach ($state['available'] as $type) {
            $result = $this->postJson($path.'preview', compact('type'))->assertOk()->assertJsonPath('data.type', $type);
            $this->postJson('/api/admin/captcha/check', ['id' => $result->json('data.id'), 'data' => []])->assertJsonPath('code', 4001);
        }
        unset($state['available'],$state['mandatory']);
        $payload = ['login' => 'cmsadmin', 'password' => 'test-super', 'reason' => 'policy test'] + $state;
        foreach ([['mode' => 'fixed'], ['types' => ['POW']], ['mode' => 'smart', 'risk' => false], ['minutes' => 0], ['panel' => 'other']] as $bad) {
            $this->postJson($path.'edit', $bad + $payload)->assertStatus(422);
        }
        $this->postJson($path.'edit', ['password' => 'wrong'] + $payload)->assertForbidden();
        $result = $this->postJson($path.'edit', ['mode' => 'fixed', 'types' => ['ROTATE']] + $payload)->assertOk();
        $this->postJson($gen, [])->assertJsonPath('data.type', 'ROTATE');
        $this->postJson($path.'edit', $payload)->assertStatus(409);
        $payload['version'] = $result->json('version');
        $result = $this->postJson($path.'edit', ['mode' => 'smart', 'types' => ['SLIDER', 'PUZZLE']] + $payload)->assertOk();
        $this->postJson($gen, [])->assertJsonPath('data.type', 'SLIDER');
        $this->travel(61)->seconds();
        for ($i = 0; $i < 5; $i++) {
            $q = $this->postJson($gen, [])->assertJsonPath('data.type', $i < 2 ? 'SLIDER' : 'PUZZLE');
            $this->postJson('/api/admin/captcha/check', ['id' => $q->json('data.id'), 'data' => []])->assertJsonPath('code', 4001);
        }
        $this->postJson($gen, [])->assertJsonPath('code', 4001);
        $this->travel(601)->seconds();
        $this->postJson($gen, [])->assertJsonPath('data.type', 'SLIDER');
        $payload['version'] = $result->json('version');
        $this->postJson($path.'edit', ['enabled' => false, 'require_totp' => true] + $payload)->assertOk();
        $this->postJson($gen, [])->assertJsonPath('code', 204);
        $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertOk()->assertJsonPath('enrollment_required', true);
        $this->assertStringNotContainsString('test-super', DB::table('vma_events')->get()->toJson());
    }
}
