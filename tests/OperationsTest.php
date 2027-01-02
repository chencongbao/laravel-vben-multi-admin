<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\RecoveryMail;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Operations;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\PanelMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\TestCase;

require_once __DIR__.'/../examples/Directory.php';

final class OperationsTest extends TestCase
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
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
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

    public function test_settings_scope_permissions_and_version(): void
    {
        $body = ['welcome' => '测试工作台', 'page_size' => 20, 'version' => $this->read('settings')['version'], 'reason' => '显示调整'];
        $url = $this->base.'settings/edit';
        $this->postJson($url, $body + ['subject' => 'other'])->assertStatus(422);
        $this->postJson($url, array_replace($body, ['page_size' => 99]))->assertStatus(422);
        $this->postJson($url, array_replace($body, ['version' => $this->read('dictionary')['version']]))->assertStatus(409);
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertStatus(409);
        $this->getJson('/api/console/me')->assertJsonPath('welcome', '测试工作台');
        $this->assertSame(20, $this->read('dictionary')['page_size']);
        $this->assertNull(Operations::welcome(new Context('console', '1', 'other', [])));
        $this->assertNull(Operations::welcome(new Context('studio', '1', 'preview-console', [])));
        $this->assertStringNotContainsString('测试工作台', DB::table('vma_events')->get()->toJson(JSON_UNESCAPED_UNICODE));
        DB::table('vma_role_permissions')->where('permission', 'console.manage.settings.edit')->delete();
        $this->postJson($url, $body)->assertForbidden();
        DB::table('vma_role_permissions')->where('permission', 'console.manage.dictionary.read')->delete();
        $this->getJson($this->base.'dictionary/read')->assertForbidden();
    }

    public function test_dictionary_scope_and_immutable_keys(): void
    {
        $data = ['label' => 'Ready', 'position' => 3, 'active' => true];
        $key = ['category' => 'state', 'code' => 'in_queue'];
        $foreign = DB::table('vma_dictionary')->insertGetId(['scope' => Catalog::scope('console', 'other')] + $key + $data);
        $this->save('dictionary/create', $key + $data);
        $this->save('dictionary/create', $key + $data, 409);
        $this->save('dictionary/edit', ['id' => $foreign] + $data, 403);
        $this->save('dictionary/edit', ['id' => 99999] + $data, 403);
        $r = $this->getJson($this->base.'dictionary/read?q=in_queue')->assertOk()->assertJsonPath('total', 1)->json('items.0');
        $this->assertArrayNotHasKey('scope', $r);
        $ops = new Operations(new Context('console', '1', 'preview-console', []));
        $this->assertSame(['in_queue' => 'Ready'], $ops->options('state'));
        $this->save('dictionary/edit', $r, 422);
        $this->save('dictionary/edit', ['id' => $r['id'], 'active' => false] + $data);
        $this->assertSame([], $ops->options('state'));
        $this->assertDatabaseHas('vma_dictionary', ['id' => $foreign, 'active' => 1]);
        $this->getJson($this->base.'dictionary/read?subject=other')->assertStatus(422);
    }

    public function test_audit_failure_rolls_back_settings(): void
    {
        $version = $this->read('settings')['version'];
        DB::statement("CREATE TRIGGER fail_events BEFORE INSERT ON vma_events BEGIN SELECT RAISE(ABORT, 'offline'); END");
        $this->postJson($this->base.'settings/edit', ['welcome' => 'Demo', 'page_size' => 10, 'reason' => 'Test', 'version' => $version])->assertStatus(503);
        $this->assertDatabaseCount('vma_workspace_settings', 0);
    }

    private function enableRecovery(): void
    {
        config(['laravel-vben-multi-admin.preview_verified_email' => 'admin@example.test', 'mail.default' => 'array', 'mail.mailers.array.transport' => 'array']);
        Mail::fake();
    }

    private function recoveryPayload(): array
    {
        $email = 'admin@example.test';
        $this->postJson('/api/console/password/request', compact('email'))->assertOk()->assertExactJson(['ok' => true]);
        $mail = Mail::sent(RecoveryMail::class)->last();
        $this->assertTrue($mail->hasTo($email));
        preg_match('~<strong>([a-f0-9]{32})</strong>~', $mail->render(), $matches);
        $password = 'sample-new-pass123';

        return ['code' => $matches[1], 'email' => $email, 'password' => $password, 'password_confirmation' => $password];
    }

    public function test_recovery_is_single_use_scoped_and_revokes_sessions(): void
    {
        $this->enableRecovery();
        $payload = $this->recoveryPayload();
        $url = '/api/console/password/reset';
        $this->postJson('/api/studio/password/reset', $payload)->assertStatus(422);
        $this->postJson($url, $payload + ['user_type' => 1])->assertStatus(422);
        $this->postJson($url, array_replace($payload, ['password_confirmation' => 'invalid']))->assertStatus(422);
        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, $payload)->assertStatus(422);
        $this->getJson('/api/console/me')->assertUnauthorized();
        $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'preview-only'])->assertUnauthorized();
        $this->postJson('/api/console/login', ['username' => 'console', 'password' => $payload['password']])->assertOk();
        $logs = DB::table('vma_events')->get()->toJson();
        foreach ($payload as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
        }
    }

    public function test_unknown_address_throttling_expiry_and_log_mailer(): void
    {
        $this->enableRecovery();
        $url = '/api/console/password/request';
        $this->postJson($url, ['email' => 'missing@example.test'])->assertOk()->assertExactJson(['ok' => true]);
        Mail::assertNothingSent();
        $payload = $this->recoveryPayload();
        $this->postJson($url, ['email' => $payload['email']])->assertStatus(429);
        $this->travel(16)->minutes();
        $this->postJson('/api/console/password/reset', $payload)->assertStatus(422);
        config(['mail.default' => 'log', 'mail.mailers.log.transport' => 'log']);
        $this->postJson($url, ['email' => $payload['email']])->assertOk();
        Mail::assertSentCount(1);
    }

    public function test_recovery_rolls_back_when_audit_fails(): void
    {
        $this->enableRecovery();
        $payload = $this->recoveryPayload();
        DB::statement("CREATE TRIGGER fail_events BEFORE INSERT ON vma_events BEGIN SELECT RAISE(ABORT, 'offline'); END");
        $this->postJson('/api/console/password/reset', $payload)->assertStatus(503);
        $this->assertDatabaseHas('preview_accounts', ['username' => 'console', 'password' => null]);
        $this->assertDatabaseCount('vma_recovery', 1);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    private function smtpInput(): array
    {
        return ['host' => 'smtp.example.test', 'port' => 465, 'username' => 'mail-user', 'secret' => 'sample-mail-secret', 'from' => 'sender@example.test', 'name' => 'Admin', 'enabled' => true, 'login' => 'console', 'password' => 'preview-only'];
    }

    public function test_smtp_binding_and_recovery_delivery(): void
    {
        $fake = new class extends PanelMailer
        {
            public array $messages = [];

            public function send(array $config, string $to, string $subject, string $body): void
            {
                $this->messages[] = compact('to', 'body', 'subject');
            }
        };
        $this->app->instance(PanelMailer::class, $fake);
        $this->save('smtp/edit', $this->smtpInput());
        $this->assertArrayNotHasKey('secret', $this->read('smtp')['settings']);
        $this->assertStringNotContainsString('sample-mail-secret', DB::table('vma_smtp')->value('config'));
        $this->withHeader('Accept-Language', 'en-US');
        $this->save('smtp/test', ['email' => 'check@example.test']);
        $this->assertSame('SMTP test email', $fake->messages[0]['subject']);
        $this->assertSame('check@example.test', $fake->messages[0]['to']);
        $email = 'person@example.test';
        $this->save('mailbox/send', ['id' => 2, 'email' => $email], 403);
        $this->save('mailbox/send', compact('email'));
        $this->assertSame('p***@example.test', $this->read('mailbox')['pending']);
        $this->assertNull($this->read('mailbox')['email']);
        preg_match('/[0-9]{8}/', $fake->messages[1]['body'], $m);
        $verify = ['email' => $email, 'login' => 'console', 'password' => 'preview-only', 'code' => $m[0]];
        $this->save('mailbox/verify', ['email' => 'wrong@example.test'] + $verify, 422);
        $this->save('mailbox/verify', $verify);
        $this->save('mailbox/verify', $verify, 422);
        $this->assertSame('p***@example.test', $this->read('users')['items'][0]['email']);
        $this->postJson('/api/console/password/request', compact('email'))->assertOk();
        $this->assertCount(3, $fake->messages);
        $this->assertSame('Verify your email', $fake->messages[1]['subject']);
        $this->assertStringContainsString('Reset your password', $fake->messages[2]['subject']);
        $this->assertSame($email, $fake->messages[2]['to']);
        preg_match('/[a-f0-9]{32}/', $fake->messages[2]['body'], $match);
        $this->postJson('/api/console/password/reset', ['email' => $email, 'password' => 'new-password-test', 'password_confirmation' => 'new-password-test', 'code' => $match[0]])->assertOk();
        $logs = DB::table('vma_events')->get()->toJson();
        foreach ([$email, 'sample-mail-secret', $m[0], $match[0], 'preview-only'] as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
        }
    }

    public function test_smtp_isolation_and_validation(): void
    {
        $this->save('smtp/edit', ['host' => '127.0.0.1'] + $this->smtpInput(), 422);
        $this->save('smtp/edit', ['port' => 25] + $this->smtpInput(), 422);
        $this->save('smtp/edit', ['password' => 'incorrect'] + $this->smtpInput(), 403);
        $this->save('smtp/edit', $this->smtpInput());
        $config = $this->smtpInput();
        unset($config['secret']);
        $this->save('smtp/edit', ['host' => 'changed.example.test'] + $config, 422);
        $this->save('smtp/edit', $config);
        $this->assertNull(PanelMailer::config(Catalog::scope('console', 'other')));
        DB::table('vma_role_permissions')->where('permission', 'console.manage.smtp.test')->delete();
        $this->postJson($this->base.'smtp/test', [])->assertForbidden();
        DB::table('vma_role_permissions')->where('permission', 'console.manage.smtp.read')->delete();
        $this->getJson($this->base.'smtp/read')->assertForbidden();
    }

    public function test_mail_failure_is_audited_and_audit_failure_blocks_delivery(): void
    {
        $fake = new class extends PanelMailer
        {
            public int $calls = 0;

            public function send(array $config, string $to, string $subject, string $body): void
            {
                $this->calls++;
                throw new \RuntimeException('sensitive-provider-response');
            }
        };
        $this->app->instance(PanelMailer::class, $fake);
        $this->save('smtp/edit', $this->smtpInput());
        $this->save('smtp/test', ['email' => 'test@example.test'], 502);
        $this->assertDatabaseHas('vma_events', ['endpoint' => 'manage/smtp/test/delivery', 'status' => 502, 'reason' => 'smtp_failed']);
        $this->assertStringNotContainsString('sensitive-provider-response', DB::table('vma_events')->get()->toJson());
        $version = $this->read('smtp')['version'];
        DB::statement("CREATE TRIGGER fail_events BEFORE INSERT ON vma_events BEGIN SELECT RAISE(ABORT, 'offline'); END");
        $this->postJson($this->base.'smtp/test', ['email' => 'other@example.test', 'version' => $version, 'reason' => '测试'])->assertStatus(503);
        $this->assertSame(1, $fake->calls);
    }
}
