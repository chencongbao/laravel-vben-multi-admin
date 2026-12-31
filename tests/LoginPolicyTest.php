<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Security\LoginCaptcha;
use Chencongbao\Tianai\Captcha;
use Composer\Autoload\ClassLoader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\TestCase;

require_once __DIR__.'/../examples/Directory.php';

final class LoginPolicyTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [SanctumServiceProvider::class, MultiAdminServiceProvider::class];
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
        if (! class_exists(Captcha::class)) {
            if (! is_file(__DIR__.'/../../tianai-captcha-php/src/Captcha.php')) {
                $this->markTestSkipped('Install Tianai for integration tests');
            }
            $loader = new ClassLoader;
            $loader->register();
            $loader->addPsr4('Chencongbao\\Tianai\\', __DIR__.'/../../tianai-captcha-php/src');
        }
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

    public function test_every_available_type_round_trips_and_issues_separate_challenges(): void
    {
        $path = '/api/admin/manage/security/';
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
            $this->postJson('/api/admin/login', ['username' => 'cmsadmin', 'password' => 'test-super'])->assertStatus(428);
        }
        $this->postJson($path.'edit', ['version' => $version] + $auth + $base)->assertOk();
        $restored = $this->getJson($path.'read')->assertOk()->json();
        unset($restored['version'],$original['version']);
        $this->assertSame($original, $restored);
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
