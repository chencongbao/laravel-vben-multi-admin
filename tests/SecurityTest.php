<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\TestCase;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/../examples/Directory.php';

final class SecurityTest extends TestCase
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
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        DB::table('preview_accounts')->where('username', 'console')->update(['login_white_ip' => '["127.0.0.1"]']);
        if ($this->name() === 'test_mandatory_binding_blocks_every_other_surface') {
            $registry = app(Registry::class);
            $panels = $registry->all();
            $panels['console']['require_totp'] = true;
            (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);

            return;
        }
        $this->token = $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'preview-only'])->assertOk()->json('token');
        $this->withToken($this->token);
    }

    protected function tearDown(): void
    {
        putenv('VMA_PREVIEW_PASSWORD');
        $this->app->detectEnvironment(fn () => 'testing');
        parent::tearDown();
    }

    private const AUTH = ['username' => 'console', 'password' => 'preview-only'];

    private function start(): array
    {
        $payload = $this->postJson('/api/console/security/start', self::AUTH + ['revision' => 1])->assertOk()->json();
        $this->assertTrue(str_starts_with($payload['qr'], 'data:image/svg+xml;base64,'));
        $secret = Crypt::decryptString(DB::table('vma_factors')->value('pending'));

        return [$payload['challenge'], $secret];
    }

    private function otp(string $secret): string
    {
        return (new Google2FA)->oathTotp($secret, intdiv(now()->timestamp, 30));
    }

    public function test_binding_login_replay_and_removal(): void
    {
        [$challenge,$secret] = $this->start();
        $otp = $this->otp($secret);
        $this->postJson('/api/console/security/confirm', compact('challenge', 'otp'))->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertFalse(str_contains(DB::table('vma_factors')->value('secret'), $secret));
        $this->getJson('/api/console/me')->assertUnauthorized();
        $this->postJson('/api/console/login', self::AUTH)->assertUnauthorized();
        $this->postJson('/api/console/login', self::AUTH + compact('otp'))->assertUnauthorized();
        $this->travel(31)->seconds();
        $otp = $this->otp($secret);
        $token = $this->postJson('/api/console/login', self::AUTH + compact('otp'))->assertOk()->json('token');
        $this->postJson('/api/console/login', self::AUTH + compact('otp'))->assertUnauthorized();
        $this->withToken($token)->getJson('/api/console/security/status')->assertJsonPath('enabled', true);
        $this->travel(31)->seconds();
        $this->postJson('/api/console/security/disable', self::AUTH + ['otp' => $this->otp($secret), 'revision' => 2])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $events = DB::table('vma_events')->get()->toJson();
        foreach ([$secret, $token, 'preview-only', 'otpauth://', '"otp":'] as $forbidden) {
            $this->assertFalse(str_contains($events, $forbidden));
        }
        $this->postJson('/api/console/login', self::AUTH)->assertOk();
    }

    public function test_pending_is_session_bound_and_expires(): void
    {
        [$challenge,$secret] = $this->start();
        $other = $this->postJson('/api/console/login', self::AUTH)->assertOk()->json('token');
        $this->withToken($other)->postJson('/api/console/security/confirm', ['challenge' => $challenge, 'otp' => $this->otp($secret)])->assertStatus(409);
        $this->travel(301)->seconds();
        $this->withToken($this->token)->postJson('/api/console/security/confirm', ['challenge' => $challenge, 'otp' => $this->otp($secret)])->assertStatus(409);
        $this->getJson('/api/console/security/status')->assertJsonPath('enabled', false);
    }

    public function test_password_keeps_google_and_requires_fresh_code(): void
    {
        [$challenge,$secret] = $this->start();
        $this->postJson('/api/console/security/confirm', ['challenge' => $challenge, 'otp' => $this->otp($secret)])->assertOk();
        $this->travel(31)->seconds();
        $otp = $this->otp($secret);
        $this->withToken($this->postJson('/api/console/login', self::AUTH + compact('otp'))->assertOk()->json('token'));
        $url = '/api/console/security/password';
        $new = 'private-test-value-99';
        $data = self::AUTH + ['revision' => 2, 'new_password' => $new, 'new_password_confirmation' => $new];
        $this->postJson($url, $data)->assertForbidden();
        $this->postJson($url, $data + compact('otp'))->assertForbidden();
        $this->travel(31)->seconds();
        $otp = $this->otp($secret);
        $this->postJson($url, $data + compact('otp'))->assertOk();
        $login = ['password' => $new] + self::AUTH;
        $this->postJson('/api/console/login', $login + compact('otp'))->assertUnauthorized();
        $this->travel(31)->seconds();
        $this->postJson('/api/console/login', $login + ['otp' => $this->otp($secret)])->assertOk();
    }

    public function test_brand_images_and_subject_boundary(): void
    {
        $path = '/api/console/manage/brand/';
        $data = $this->getJson($path.'read')->assertOk()->json();
        unset($data['app_name']);
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($image);
        $png = 'data:image/png;base64,'.base64_encode(ob_get_clean());
        $payload = ['login' => 'console', 'password' => 'preview-only', 'reason' => 'Image test', 'logo_mode' => 'custom', 'logo' => $png, 'hero' => $png, 'favicon' => $png] + $data;
        $this->postJson($path.'edit', $payload)->assertOk();
        $result = $this->getJson('/api/console/branding')->assertOk();
        $result->assertJsonPath('logo_mode', 'custom');
        foreach (['logo', 'hero', 'favicon'] as $key) {
            $this->assertStringStartsWith('data:image/png;base64,', $result->json($key));
        }
        $this->assertStringNotContainsString('base64', DB::table('vma_events')->get()->toJson());
        $registry = app(Registry::class);
        $panels = $registry->all();
        $panels['console']['brand_subject'] = 'other';
        (new \ReflectionProperty($registry, 'items'))->setValue($registry, $panels);
        $this->getJson($path.'read')->assertForbidden();
        $this->postJson($path.'edit', $payload)->assertForbidden();
    }

    public function test_new_language_survives_legacy_edits_and_never_crosses_panels(): void
    {
        $catalog = json_decode(file_get_contents(__DIR__.'/../resources/locales.json'), true, flags: JSON_THROW_ON_ERROR);
        $catalog['languages']['fr-FR'] = ['label' => 'Français', 'laravel' => 'fr', 'ant' => 'fr_FR'];
        app()->instance(Locales::class, new Locales($catalog));
        $path = $this->base.'brand/';
        $payload = $this->getJson($path.'read')->assertOk()->json();
        unset($payload['app_name']);
        $payload += ['login' => 'console', 'password' => getenv('VMA_PREVIEW_PASSWORD'), 'reason' => 'Language test'];
        $payload['translations']['fr-FR']['title'] = '<invalid>';
        $this->postJson($path.'edit', $payload)->assertStatus(422);
        $payload['translations']['fr-FR']['title'] = 'Portail';
        $saved = $this->postJson($path.'edit', $payload)->assertOk()->assertJsonPath('translations.fr-FR.title', 'Portail');
        unset($payload['translations']);
        $payload['version'] = $saved->json('version');
        $payload['brand_en'] = 'Updated';
        $this->postJson($path.'edit', $payload)->assertOk();
        $this->getJson('/api/console/branding')->assertOk()->assertJsonPath('translations.fr-FR.title', 'Portail')->assertJsonPath('translations.en-US.brand', 'Updated');
        $this->getJson('/api/studio/branding')->assertOk()->assertJsonPath('translations.fr-FR.title', '');
    }

    public function test_panel_brand_is_public_but_writes_are_scoped(): void
    {
        $path = '/api/console/manage/brand/';
        $initial = $this->getJson($path.'read')->assertOk()->json();
        unset($initial['app_name']);
        $appName = config('app.name');
        $payload = ['login' => 'console', 'password' => 'preview-only', 'reason' => 'Update identity', 'brand' => 'North Pay', 'brand_en' => 'North EN', 'title' => '支付中心'] + $initial;
        $this->assertSame('initials', $initial['logo_mode']);
        foreach ([['logo_mode' => 'custom'], ['logo_mode' => 'invalid'], ['logo_text' => 'ABCD'], ['logo_text' => '<x>'], ['logo_color' => 'url()']] as $invalid) {
            $this->postJson($path.'edit', $invalid + $payload)->assertStatus(422);
        }
        $payload['logo_mode'] = 'payment';
        $payload['logo_color'] = '#1abcee';
        $payload['logo_text'] = 'NP';
        $this->postJson($path.'edit', ['panel' => 'studio'] + $payload)->assertStatus(422);
        $this->postJson($path.'edit', ['logo' => 'data:image/svg+xml;base64,aaa'] + $payload)->assertStatus(422);
        $this->postJson($path.'edit', ['password' => 'invalid'] + $payload)->assertForbidden();
        $this->postJson($path.'edit', $payload)->assertOk();
        $this->postJson($path.'edit', $payload)->assertStatus(409);
        $this->getJson('/api/console/branding')->assertOk()->assertJsonPath('logo_mode', 'payment')->assertJsonPath('logo_color', '#1abcee')->assertJsonPath('logo_text', 'NP')->assertJsonPath('brand', 'North Pay')->assertJsonPath('brand_en', 'North EN')->assertJsonMissingPath('app_name')->assertJsonMissingPath('password')->assertJsonMissingPath('reason');
        config(['app.name' => 'DifferentApp']);
        app('translator')->addLines(['admin.differentapp' => 'Other Brand'], 'en');
        $this->getJson('/api/console/branding')->assertJsonPath('brand', 'North Pay')->assertJsonPath('brand_en', 'North EN');
        app('translator')->addLines(['panels.differentapp.console.login.title' => '项目登录'], 'zh_CN');
        app('translator')->addLines(['panels.differentapp.console.login.title' => 'Project login'], 'en');
        $this->getJson('/api/console/branding')->assertJsonPath('title', '支付中心')->assertJsonPath('title_en', 'Project login');
        $this->getJson('/api/studio/branding')->assertJsonPath('title', '');
        config(['app.name' => $appName]);
        $this->getJson('/api/console/branding')->assertJsonMissing(['title' => '项目登录']);
        $this->getJson('/api/studio/branding')->assertOk()->assertJsonPath('brand', '协作工作台');
        DB::table('vma_role_permissions')->where('permission', 'console.manage.brand.edit')->delete();
        $this->postJson($path.'edit', $payload)->assertForbidden();
    }

    public function test_screen_lock_is_server_enforced_per_session(): void
    {
        $base = '/api/console/';
        $other = $this->postJson($base.'login', self::AUTH)->assertOk()->json('token');
        $this->postJson($base.'security/lock', ['account' => 2])->assertStatus(422);
        $this->postJson($base.'security/lock', [])->assertOk();
        $this->getJson($base.'me')->assertJsonPath('locked', true)->assertJsonMissingPath('account');
        $this->getJson($base.'manage/users/read')->assertStatus(423);
        $this->getJson($base.'menus')->assertStatus(423);
        $this->withToken($other)->getJson($base.'menus')->assertOk();
        $this->withToken($this->token)->postJson($base.'security/unlock', ['login' => 'console', 'password' => 'wrong'])->assertForbidden();
        $this->getJson($base.'permissions')->assertStatus(423);
        $this->postJson($base.'security/unlock', ['login' => 'console', 'password' => 'preview-only'])->assertOk();
        $this->getJson($base.'permissions')->assertOk();
        $this->postJson($base.'security/lock', [])->assertOk();
        $this->postJson($base.'logout', [])->assertOk();
        $this->getJson($base.'me')->assertUnauthorized();
    }

    public function test_refresh_session_is_scoped_and_revoked_on_logout(): void
    {
        $this->withoutHeader('Authorization');
        $response = $this->withHeader('X-VMA-Session', 'start')->postJson('/api/console/login', self::AUTH)->assertOk()->assertJsonMissingPath('token');
        $cookie = $response->headers->getCookies()[0];
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/api/console/', $cookie->getPath());
        $key = $response->json('session_key');
        $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->withHeader('X-VMA-Session', 'invalid')->getJson('/api/console/me')->assertUnauthorized();
        $this->withHeader('X-VMA-Session', $key)->getJson('/api/console/me')->assertOk()->assertJsonPath('username', 'console');
        $this->getJson('/api/console/menus')->assertOk();
        $this->getJson('/api/console/permissions')->assertOk();
        $this->getJson('/api/studio/me')->assertUnauthorized();
        $this->withHeader('Origin', 'https://other.invalid')->postJson('/api/console/logout', [])->assertForbidden();
        $this->withoutHeader('Origin')->postJson('/api/console/logout', [])->assertOk();
        $this->getJson('/api/console/me')->assertUnauthorized();
    }

    public function test_personal_password(): void
    {
        $this->postJson('/api/console/login', self::AUTH)->assertOk();
        $url = '/api/console/security/password';
        $new = 'private-test-value-99';
        $data = self::AUTH + ['revision' => 1, 'new_password' => $new, 'new_password_confirmation' => $new];
        $this->postJson($url, ['id' => 2] + $data)->assertStatus(422);
        $this->postJson($url, ['new_password_confirmation' => 'wrong'] + $data)->assertStatus(422);
        $this->postJson($url, ['password' => 'wrong'] + $data)->assertForbidden();
        $this->postJson($url, ['revision' => 2] + $data)->assertStatus(409);
        $this->postJson($url, $data)->assertOk();
        $this->assertDatabaseCount('vma_devices', 0);
        $this->getJson('/api/console/me')->assertUnauthorized();
        $this->postJson('/api/console/login', self::AUTH)->assertUnauthorized();
        $this->postJson('/api/console/login', ['password' => $new] + self::AUTH)->assertOk();
        $this->assertStringNotContainsString($new, json_encode(DB::table('vma_events')->get()));
    }

    public function test_devices_revocation_and_scope(): void
    {
        $second = $this->postJson('/api/console/login', self::AUTH)->assertOk()->json('token');
        $studio = $this->postJson('/api/studio/login', ['username' => 'studio', 'password' => 'preview-only'])->assertOk()->json('token');
        $foreign = $this->withToken($studio)->getJson('/api/studio/devices')->assertOk()->json('items.0.id');
        $rows = $this->withToken($this->token)->getJson('/api/console/devices')->assertOk()->assertJsonCount(2, 'items')->json('items');
        $this->assertArrayNotHasKey('token_id', $rows[0]);
        $this->postJson('/api/console/devices/revoke', ['id' => $foreign, 'reason' => 'lost'])->assertForbidden();
        foreach ($rows as $row) {
            $this->postJson('/api/console/devices/revoke', ['id' => $row['id'], 'reason' => 'lost'])->assertStatus($row['current'] ? 409 : 200);
        }
        $this->withToken($second)->getJson('/api/console/me')->assertUnauthorized();
        $this->withToken($studio)->getJson('/api/studio/me')->assertOk();
    }

    public function test_log_permissions_filters_and_scope(): void
    {
        $this->postJson('/api/studio/login', ['username' => 'studio', 'password' => 'preview-only'])->assertOk();
        $this->getJson('/api/console/me')->assertOk();
        $this->getJson('/api/console/logs/login')->assertForbidden();
        $this->getJson('/api/console/logs/operation?source=admin')->assertForbidden();
        DB::table('vma_roles')->update(['active' => false]);
        foreach (['operation', 'login'] as $kind) {
            $this->getJson('/api/console/logs/'.$kind)->assertForbidden();
        }
    }

    public function test_mandatory_binding_blocks_every_other_surface(): void
    {
        $path = '/api/console/login';
        $setIp = fn ($value) => DB::table('preview_accounts')->where('username', 'console')->update(['login_white_ip' => $value]);
        $setIp(null);
        $this->postJson($path, self::AUTH)->assertForbidden()->assertJsonPath('code', 'binding_ip_required');
        $setIp('["192.0.2.1"]');
        $this->postJson($path, self::AUTH)->assertUnauthorized();
        $setIp('["127.0.0.1"]');
        $qr = $this->postJson($path, self::AUTH)->assertOk()->assertJsonMissingPath('token')->json();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qr['qr']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull(DB::table('vma_factors')->value('secret'));
        $secret = Crypt::decryptString(DB::table('vma_factors')->value('pending'));
        $confirm = self::AUTH + ['otp' => $this->otp($secret), 'captcha_token' => $qr['otp_challenge']];
        $setIp(null);
        $this->postJson($path, $confirm)->assertForbidden();
        $setIp('["127.0.0.1"]');
        $qr = $this->postJson($path, self::AUTH)->assertOk()->json();
        $secret = Crypt::decryptString(DB::table('vma_factors')->value('pending'));
        $confirm = self::AUTH + ['otp' => $this->otp($secret), 'captcha_token' => $qr['otp_challenge']];
        $this->postJson($path, $confirm)->assertOk()->assertJsonStructure(['token']);
        $this->postJson($path, $confirm)->assertStatus(428);
        $this->assertNull(DB::table('vma_factors')->value('pending'));
        $this->travel(31)->seconds();
        $token = $this->postJson('/api/console/login', self::AUTH + ['otp' => $this->otp($secret)])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/console/manage/users/read')->assertOk();
        $this->travel(31)->seconds();
        $this->postJson('/api/console/security/disable', self::AUTH + ['revision' => 2, 'otp' => $this->otp($secret)])->assertForbidden();
    }

    public function test_factor_audit_failure_rolls_back_binding(): void
    {
        [$challenge,$secret] = $this->start();
        DB::statement("CREATE TRIGGER block_factor BEFORE INSERT ON vma_events WHEN NEW.endpoint='security/confirm' BEGIN SELECT RAISE(ABORT,'offline'); END");
        $this->postJson('/api/console/security/confirm', ['challenge' => $challenge, 'otp' => $this->otp($secret)])->assertStatus(503);
        $this->getJson('/api/console/security/status')->assertJsonPath('enabled', false);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_scoped_failures_are_not_authenticated_actors(): void
    {
        $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'incorrect'])->assertUnauthorized();
        $this->postJson('/api/console/login', ['username' => 'studio', 'password' => 'incorrect'])->assertUnauthorized();
        $this->getJson('/api/console/logs/login?result=denied')->assertForbidden();
        $this->assertDatabaseHas('vma_events', ['panel' => 'console', 'endpoint' => 'login', 'account' => null, 'target_account' => '1', 'username' => 'console', 'status' => 401]);
        $this->assertDatabaseMissing('vma_events', ['panel' => 'console', 'username' => 'studio']);

    }

    public function test_role_scoped_session_enforcement(): void
    {
        $ctx = new Context('console', '1', 'preview-console', []);
        (new Directory)->enroll($ctx, 'another', 'staff', 'preview-user-password');
        $member = $this->postJson('/api/console/login', ['username' => 'another', 'password' => 'preview-user-password'])->assertOk()->json('token');
        $sessions = $this->getJson('/api/console/devices')->assertJsonPath('total', 2)->json('items');
        $adminId = collect($sessions)->firstWhere('account', '1')['id'];
        $otherId = collect($sessions)->firstWhere('account', '3')['id'];
        $this->getJson('/api/console/profile/devices')->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $adminId);
        $this->postJson('/api/console/profile/devices/revoke', ['id' => $otherId, 'reason' => 'lost'])->assertForbidden();
        $this->withToken($member)->getJson('/api/console/devices')->assertJsonPath('total', 1);
        $this->postJson('/api/console/devices/revoke', ['id' => $adminId, 'reason' => 'unknown'])->assertForbidden();
        $this->withToken($this->token);
        DB::table('vma_role_permissions')->where('permission', 'console.manage.devices.revoke')->delete();
        $this->postJson('/api/console/devices/revoke', ['id' => $otherId, 'reason' => 'unknown'])->assertForbidden();
        $this->withToken($member)->getJson('/api/console/me')->assertOk();
    }

    public function test_sensitive_fields_and_throttling(): void
    {
        $this->getJson('/api/console/security/status?account=2')->assertStatus(422);
        $this->postJson('/api/console/security/start', self::AUTH + ['revision' => 1, 'subject' => 'user'])->assertStatus(422);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/console/security/start', ['username' => 'console', 'password' => 'bad', 'revision' => 1])->assertForbidden();
        }
        $this->postJson('/api/console/security/start', self::AUTH + ['revision' => 1])->assertStatus(429);
    }

    public function test_prune_expires_pending_without_disabling_active_sessions(): void
    {
        $this->start();
        $this->travel(301)->seconds();
        $this->artisan('multi-admin:prune-security')->assertSuccessful();
        $this->assertDatabaseHas('vma_factors', ['pending' => null, 'pending_token' => null]);
        $this->assertDatabaseCount('vma_devices', 1);
        $this->assertDatabaseHas('vma_events', ['endpoint' => 'security/prune']);
        $this->travel(121)->minutes();
        $this->artisan('multi-admin:prune-security')->assertSuccessful();
        $this->assertDatabaseCount('vma_devices', 0);
    }
}
