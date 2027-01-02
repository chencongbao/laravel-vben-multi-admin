<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\Action;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelIdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Frontend\PanelStarter;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth\LoginController;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelContext;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Policies\BusinessPolicy;
use Chencongbao\LaravelVbenMultiAdmin\Services\Business\DataScope;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\Audit;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\RoleLinks;
use Chencongbao\LaravelVbenMultiAdmin\Services\Security\SecurityProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\TestCase;

final class Account extends User
{
    use HasApiTokens;

    public $timestamps = false;
}
final class Identity implements IdentityProvider
{
    public function authenticate(string $username, string $password): ?Account
    {
        return $password === 'test-only' ? Account::where('name', $username)->first() : null;
    }

    public function activeSubject(Model $account): ?string
    {
        return $account->subject;
    }
}
final class StudioIdentity implements PanelIdentityProvider
{
    public function supportsPanel(string $panel, int $type): bool
    {
        return $panel === 'studio' && $type === 2;
    }

    public function authenticate(string $username, string $password): ?Account
    {
        return $password === 'studio-only' ? Account::where('name', $username)->first() : null;
    }

    public function activeSubject(Model $account): ?string
    {
        return $account->subject;
    }
}
final class StudioLogin extends LoginController
{
    protected function additionalRules(): array
    {
        return ['branch' => 'required|string'];
    }

    protected function allowsLogin(string $account, string $subject, array $fields): bool
    {
        return $fields === ['branch' => $subject];
    }
}
final class Sample implements Action
{
    public function rules(): array
    {
        return ['record' => 'required|integer'];
    }

    public function allows(Context $context, array $validated): bool
    {
        return (string) $validated['record'] === $context->subject;
    }

    public function execute(Context $context, array $validated): array
    {
        $panel = app(PanelContext::class);
        if ($panel->actor !== $context || $panel->id !== $context->panel || ! $panel->can('workspace.read') || $panel->can('studio.workspace.read')) {
            throw new \LogicException('Invalid request identity');
        }

        return ['id' => $context->subject];
    }
}
final class GatewayTest extends TestCase
{
    private string $root;

    protected function getPackageProviders($app)
    {
        return [SanctumServiceProvider::class, MultiAdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('cache.default', 'array');
        $this->root = sys_get_temp_dir().'/panels-'.bin2hex(random_bytes(8));
        foreach (['Console', 'Studio', 'Third', 'Fourth', 'Fifth'] as $i => $name) {
            $dir = $this->root.'/'.$name;
            mkdir($dir, 0700, true);
            $id = strtolower($name);
            $panel = ['id' => $id, 'name' => $name, 'path' => '/'.$id, 'api_prefix' => '/api/'.$id, 'user_type' => $i + 1];
            if ($this->name() === 'test_domain_and_module_registration_are_local_to_one_panel' && $id === 'studio') {
                unset($panel['path'], $panel['api_prefix']);
                $panel['route'] = ['prefix' => 'desk', 'api_prefix' => 'api/desk', 'domain' => 'desk.example.test'];
                $panel['app_name'] = 'Desk';
                $panel['modules'] = ['password_reset' => false, 'extensions' => false];
            }
            if (str_starts_with($this->name(), 'test_panel_login_pipeline') && in_array($id, ['studio', 'third'], true)) {
                $panel['auth'] = ['provider' => StudioIdentity::class, 'controller' => StudioLogin::class];
            }
            if (str_starts_with($this->name(), 'test_security_profile_') && $id === 'studio') {
                file_put_contents($dir.'/security.php', '<?php return '.var_export(['profile' => StudioSecurity::class, 'limits' => ['api' => 1], 'protection' => ['threshold' => 2]], true).';');
            }
            if (str_starts_with($this->name(), 'test_business_') && $id === 'console') {
                mkdir($dir.'/routes');
                copy(__DIR__.'/Fixtures/Business/api.php', $dir.'/routes/api.php');
            }
            file_put_contents($dir.'/panel.php', '<?php return '.var_export($panel, true).';');
            foreach (['permissions', 'menus'] as $file) {
                copy(__DIR__.'/Fixtures/Console/'.$file.'.php', $dir.'/'.$file.'.php');
            }
            file_put_contents($dir.'/routes.php', '<?php return '.var_export([['method' => 'POST', 'path' => 'read', 'permission' => 'workspace.read', 'handler' => Sample::class]], true).';');
        }
        $app['config']->set('laravel-vben-multi-admin.panels', $this->root);
        $app['config']->set('laravel-vben-multi-admin.identity_provider', Identity::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('accounts', function ($t) {
            $t->id();
            $t->string('name');
            $t->integer('user_type');
            $t->string('subject')->nullable();
        });
        $this->loadMigrationsFrom(__DIR__.'/../vendor/laravel/sanctum/database/migrations');
        // A new host starts with an empty registry, separate from the five-panel fixture.
        if ($this->name() === 'test_scaffold_is_non_destructive_and_rejects_overlaps') {
            $this->app->instance(Registry::class, new Registry($this->root.'/new-panels'));
        }
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        foreach (app(Registry::class)->all() as $id => $p) {
            DB::table('accounts')->insert(['name' => $id, 'user_type' => $p['user_type'], 'subject' => '10']);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            File::deleteDirectory($this->root);
        }
        parent::tearDown();
    }

    public function test_panel_frontend_is_scoped_and_never_replaces_customizations(): void
    {
        $this->artisan('multi-admin:frontend-init --panel=unknown')->assertFailed();
        $this->artisan('multi-admin:frontend-init --panel=studio --dry-run')->assertSuccessful();
        $root = $this->root.'/resources/panels';
        $service = app(PanelStarter::class);
        $panel = (new Registry($this->root))->get('studio');
        $service->create($root, $panel, true);
        $this->assertDirectoryDoesNotExist($root);
        $service->create($root, $panel, false);
        $this->assertFileExists($root.'/studio/views/Dashboard.vue');
        $this->assertDirectoryDoesNotExist($root.'/console');
        $this->expectException(\LogicException::class);
        $service->create($root, $panel, false);
    }

    public function test_panel_login_pipeline(): void
    {
        $url = '/api/studio/login';
        $data = ['username' => 'studio', 'password' => 'studio-only'];
        $this->postJson($url, $data)->assertStatus(422);
        $this->postJson($url, $data + ['branch' => '11'])->assertForbidden();
        $data['branch'] = '10';
        $this->postJson($url, array_replace($data, ['username' => 'console']))->assertUnauthorized();
        $this->postJson($url, array_replace($data, ['password' => 'test-only']))->assertUnauthorized();
        $this->postJson('/api/third/login', $data)->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $token = $this->postJson($url, $data)->assertOk()->json('token');
        $this->getJson('/api/studio/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->getJson('/api/console/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->assertNotEmpty($this->login());
        $this->postJson('/api/studio/logout', [], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_panel_login_pipeline_browser_mode_and_stale_controller(): void
    {
        $data = ['username' => 'studio', 'password' => 'studio-only', 'branch' => '10'];
        $url = '/api/studio/login';
        $this->withHeader('X-VMA-Session', 'start');
        $this->postJson($url, $data + ['panel_id' => 'console'])->assertStatus(422);
        $response = $this->postJson($url, $data)->assertOk()->assertJsonMissingPath('token');
        $cookie = $response->headers->getCookies()[0];
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/api/studio/', $cookie->getPath());
        $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->withHeader('X-VMA-Session', $response->json('session_key'));
        $this->getJson('/api/studio/me')->assertOk();
        $this->getJson('/api/console/me')->assertUnauthorized();
        $this->getJson('/api/studio/me', ['Authorization' => 'Bearer invalid'])->assertForbidden();
        $file = $this->root.'/Studio/panel.php';
        $panel = require $file;
        unset($panel['auth']['controller']);
        file_put_contents($file, '<?php return '.var_export($panel, true).';');
        $this->app->instance(Registry::class, new Registry($this->root));
        $this->postJson($url, $data)->assertNotFound();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_explicit_auth_rejects_unscoped_services_and_unknown_options(): void
    {
        $file = $this->root.'/Studio/panel.php';
        $panel = require $file;
        foreach ([['provider' => Identity::class], ['controller' => Sample::class], ['guard' => 'web'], null] as $auth) {
            $panel['auth'] = $auth;
            file_put_contents($file, '<?php return '.var_export($panel, true).';');
            try {
                new Registry($this->root);
                $this->fail('Invalid auth accepted');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('Invalid auth', $e->getMessage());
            }
        }
    }

    public function test_business_routes_require_scope_policy_and_live_permissions(): void
    {
        $router = app('router');
        $router->setCompiledRoutes($router->getRoutes()->compile());
        $url = '/api/console/business/notes';
        $this->getJson($url)->assertUnauthorized();
        $this->getJson('/api/studio/business/notes')->assertNotFound();
        $this->withToken($this->login());
        $this->getJson($url)->assertForbidden();
        $account = Account::whereName('console')->firstOrFail()->id;
        $role = DB::table('vma_roles')->insertGetId(['code' => 'reader', 'panel' => 'console', 'subject' => '10']);
        RoleLinks::attach(['role_id' => $role, 'account' => $account]);
        RoleLinks::grant(['role_id' => $role, 'permission' => 'console.workspace.read']);
        Schema::create('notes', function ($table) {
            $table->id();
            $table->string('panel_id');
            $table->string('subject');
            $table->string('account');
            $table->string('title');
        });
        foreach ([['console', '10', $account], ['studio', '10', $account], ['console', '11', $account], ['console', '10', '99'], ['console', '10', $account]] as [$panel,$subject,$owner]) {
            DB::table('notes')->insert(['panel_id' => $panel, 'subject' => $subject, 'account' => $owner, 'title' => 'note']);
        }
        $this->getJson($url)->assertExactJson(['count' => 1]);
        $this->getJson($url.'?unexpected=1')->assertStatus(422);
        $this->postJson($url.'/1', ['title' => 'new', 'unexpected' => true])->assertStatus(422);
        $this->postJson($url.'/batch', ['ids' => ['1']])->assertStatus(422);
        $this->getJson($url.'?subject=11')->assertStatus(422);
        $this->getJson($url.'/1')->assertExactJson(['id' => 1]);
        foreach ([2, 3, 4, 99] as $i) {
            $this->getJson($url.'/'.$i)->assertNotFound();
        }
        $this->getJson($url.'/5')->assertNotFound();
        $this->postJson($url.'/1', ['title' => 'denied'])->assertForbidden();
        $this->assertDatabaseHas('vma_events', ['panel' => 'console', 'endpoint' => 'business/notes/{record}', 'permission' => 'console.workspace.read', 'status' => 403, 'reason' => 'policy_denied']);
        $this->postJson($url.'/1', [])->assertStatus(422);
        $this->postJson($url.'/1', ['title' => 'new'])->assertOk();
        $this->assertDatabaseHas('notes', ['id' => 1, 'title' => 'new']);
        $this->postJson($url.'/2', ['title' => 'new'])->assertNotFound();
        $this->assertDatabaseHas('notes', ['id' => 2, 'title' => 'note']);
        $this->postJson($url.'/1', ['title' => 'rollback'])->assertForbidden();
        $this->assertDatabaseHas('notes', ['id' => 1, 'title' => 'new']);
        $this->postJson($url.'/batch', ['ids' => [1, 2]])->assertNotFound();
        $this->postJson($url.'/batch', ['ids' => [1, 1]])->assertStatus(422);
        $this->assertDatabaseHas('notes', ['id' => 1, 'title' => 'new']);
        $this->postJson($url.'/batch', ['ids' => [1]])->assertOk();
        $this->assertDatabaseHas('notes', ['id' => 1, 'title' => 'batch']);
        DB::table('vma_roles')->update(['active' => false]);
        $this->getJson($url)->assertForbidden();
        $this->assertNull(request()->attributes->get(PanelContext::class));
        file_put_contents($this->root.'/Console/routes/api.php', '<?php return [];');
        $this->app->instance(Registry::class, new Registry($this->root));
        $this->getJson($url)->assertNotFound();
    }

    public function test_business_registration_rejects_missing_permission(): void
    {
        file_put_contents($this->root.'/Console/routes/api.php', '<?php return [["method"=>"GET","path"=>"notes"]];');
        $this->expectException(\LogicException::class);
        new Registry($this->root);
    }

    public function test_audit_rejects_foreign_panel_during_request(): void
    {
        request()->attributes->set(PanelContext::class, PanelContext::fromPanel(app(Registry::class)->get('console')));
        try {
            Audit::record(['trace' => (string) Str::uuid(), 'panel' => 'studio', 'endpoint' => 'login', 'method' => 'POST'], [], hrtime(true), 200, 'ok');
            $this->fail('Foreign audit accepted');
        } catch (Denied $e) {
            $this->assertSame('invalid_activity_scope', $e->getMessage());
            $this->assertDatabaseCount('vma_events', 0);
        } finally {
            request()->attributes->remove(PanelContext::class);
        }
    }

    public function test_security_profile_isolated_limits_and_automatic_blocks(): void
    {
        $login = '/api/studio/login';
        $valid = ['username' => 'studio', 'password' => 'test-only'];
        $token = $this->postJson($login, $valid)->assertOk()->json('token');
        $this->getJson('/api/studio/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->getJson('/api/studio/me', ['Authorization' => 'Bearer '.$token])->assertStatus(429);
        $this->assertDatabaseHas('vma_events', ['panel' => 'studio', 'log_name' => 'operation', 'status' => 429]);
        foreach ([1, 2] as $i) {
            $this->postJson($login, ['password' => 'invalid'] + $valid)->assertUnauthorized();
        }
        $this->assertDatabaseHas('vma_login_blacklists', ['panel_id' => 'studio', 'type' => 'auto']);
        $this->assertDatabaseHas('vma_events', ['panel' => 'studio', 'log_name' => 'operation', 'endpoint' => 'blacklist/auto']);
        $this->postJson($login, $valid)->assertForbidden();
        $this->assertDatabaseHas('vma_events', ['panel' => 'studio', 'log_name' => 'login', 'reason' => 'ip_blocked']);
        $console = $this->login();
        $this->getJson('/api/console/me', ['Authorization' => 'Bearer '.$console])->assertOk();
        $this->assertDatabaseCount('vma_login_blacklists', 1);
    }

    public function test_security_profile_stored_policy_and_extra_denial(): void
    {
        DB::table('vma_login_protection')->insert(['panel_id' => 'studio', 'enabled' => false, 'allowlist_exempt' => false, 'threshold' => 8, 'minutes' => 10, 'durations' => '[30,60,90]', 'revision' => 4, 'since_event' => 0]);
        $login = '/api/studio/login';
        $data = ['username' => 'studio', 'password' => 'test-only'];
        foreach ([1, 2] as $i) {
            $this->postJson($login, ['password' => 'wrong'] + $data)->assertUnauthorized();
        }
        $this->assertDatabaseCount('vma_login_blacklists', 0);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.87'])->postJson($login, $data)->assertForbidden();
        $this->assertNotEmpty($this->login());
        $this->assertDatabaseHas('vma_login_protection', ['panel_id' => 'studio', 'revision' => 4]);
    }

    public function test_security_profile_rejects_unknown_or_unsafe_values(): void
    {
        foreach ([['limits' => ['login' => 0]], ['audit' => ['disable' => true]], ['protection' => ['durations' => [1]]], ['profile' => Sample::class], ['protection' => ['enabled' => 'false']]] as $bad) {
            file_put_contents($this->root.'/Studio/security.php', '<?php return '.var_export($bad, true).';');
            try {
                new Registry($this->root);
                $this->fail('Invalid security configuration accepted');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('security', $e->getMessage());
            }
        }
    }

    private function login(): string
    {
        return $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'test-only'])->assertOk()->json('token');
    }

    public function test_domain_and_module_registration_are_local_to_one_panel(): void
    {
        $routes = app('router')->getRoutes();
        $this->assertNull($routes->getByName('multi.studio.password.request'));
        $this->assertNull($routes->getByName('multi.studio.actions.read'));
        $this->assertNotNull($routes->getByName('multi.console.password.request'));
        $this->assertNotNull($routes->getByName('multi.console.actions.read'));
        $this->assertSame('desk', app(Registry::class)->get('studio')['app_name']);
        $this->assertArrayNotHasKey('app_name', app(Registry::class)->get('console'));
        $this->getJson('http://elsewhere.example.test/api/desk/me')->assertNotFound();
        $this->getJson('http://desk.example.test/api/desk/me')->assertUnauthorized();
        $this->getJson('http://desk.example.test/api/studio/me')->assertNotFound();
        $this->expectException(\LogicException::class);
        app(PanelContext::class);
    }

    public function test_disabled_panels_and_modules_reject_previously_registered_routes(): void
    {
        $this->withToken($this->login());
        $this->getJson('/api/console/me?panelId=studio')->assertStatus(422);
        $this->getJson('/api/console/me')->assertOk()->assertJsonPath('panel', 'console');
        $this->assertNull(request()->attributes->get(PanelContext::class));
        file_put_contents($this->root.'/Console/modules.php', '<?php return ["profile"=>false,"password_reset"=>false,"extensions"=>false];');
        $file = $this->root.'/Studio/panel.php';
        $panel = require $file;
        $panel['enabled'] = false;
        file_put_contents($file, '<?php return '.var_export($panel, true).';');
        $registry = new Registry($this->root);
        $this->app->instance(Registry::class, $registry);
        $this->assertCount(5, $registry->all());
        $this->assertCount(4, $registry->enabled());
        $this->getJson('/api/console/profile/devices')->assertNotFound();
        $this->postJson('/api/console/password/request')->assertNotFound();
        $this->postJson('/api/console/actions/read')->assertNotFound();
        $this->getJson('/api/console/me')->assertOk();
        $this->getJson('/studio/login')->assertNotFound();
        $this->getJson('/api/studio/branding')->assertNotFound();
        $this->postJson('/api/studio/login')->assertNotFound();
        $this->getJson('/api/studio/me')->assertNotFound();
        $this->assertNull(request()->attributes->get(PanelContext::class));
    }

    public function test_unknown_switches_and_invalid_types_fail_registration(): void
    {
        foreach ([['unknown' => false], ['profile' => 'false'], ['auth' => false]] as $modules) {
            file_put_contents($this->root.'/Console/modules.php', '<?php return '.var_export($modules, true).';');
            try {
                new Registry($this->root);
                $this->fail('Invalid switch accepted');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('module', $exception->getMessage());
            }
        }
    }

    public function test_login_matrix_and_audit(): void
    {
        $ids = array_keys(app(Registry::class)->all());
        foreach ($ids as $id) {
            foreach ($ids as $name) {
                $this->postJson('/api/'.$id.'/login', ['username' => $name, 'password' => 'test-only'])->assertStatus($name === $id ? 200 : 401);
            }
        }
        $this->assertDatabaseCount('vma_events', 25);
        $this->assertDatabaseCount('personal_access_tokens', 5);
        $this->assertStringNotContainsString('test-only', json_encode(DB::table('vma_events')->get()));
    }

    public function test_tokens_are_bound_and_revoked(): void
    {
        $this->getJson('/api/console/me')->assertUnauthorized();
        $this->withToken($this->login());
        $this->getJson('/api/console/me')->assertOk()->assertJsonPath('panel', 'console');
        $this->getJson('/api/studio/me')->assertUnauthorized();
        $this->postJson('/api/console/logout')->assertOk();
        $this->getJson('/api/console/me')->assertUnauthorized();
    }

    public function test_scope_form_policy_and_revocation(): void
    {
        $this->withToken($this->login());
        $account = Account::whereName('console')->first()->id;
        $role = DB::table('vma_roles')->insertGetId(['code' => 'staff', 'panel' => 'console', 'subject' => '11']);
        RoleLinks::attach(['role_id' => $role, 'account' => $account]);
        RoleLinks::grant(['role_id' => $role, 'permission' => 'console.workspace.read']);
        $url = '/api/console/actions/read';
        $this->postJson($url, ['record' => 10])->assertForbidden();
        DB::table('vma_roles')->update(['subject' => '10']);
        $this->getJson('/api/console/menus')->assertJsonPath('0.path', '/console/workspace');
        $this->postJson($url, ['record' => 10, 'owner' => true])->assertStatus(422);
        $this->postJson($url, ['record' => '10'])->assertStatus(422);
        $this->postJson($url, ['record' => 11])->assertForbidden();
        $this->postJson($url, ['record' => 10])->assertOk()->assertExactJson(['id' => '10']);
        DB::table('vma_roles')->update(['active' => false]);
        $this->getJson('/api/console/permissions')->assertExactJson([]);
        $this->postJson($url, ['record' => 10])->assertForbidden();
        $this->assertDatabaseHas('vma_events', ['reason' => 'policy_denied', 'subject' => '10']);
        Account::whereName('console')->update(['subject' => '11']);
        $this->getJson('/api/console/me')->assertUnauthorized();
    }

    public function test_default_install_only_publishes_admin_and_preserves_custom_paths(): void
    {
        // Free user_type 1 held by the test fixture before installing Admin.
        rename($this->root.'/Console', $this->root.'/Third/fixture');
        $this->artisan('vendor:publish', ['--tag' => 'multi-admin-install'])->assertSuccessful();
        $this->assertSame(['admin'], array_keys((new Registry(__DIR__.'/../stubs/Panels'))->all()));
        $panels = new Registry($this->root);
        $this->assertSame('/admin', $panels->get('admin')['path']);
        $this->assertSame('/api/admin', $panels->get('admin')['api_prefix']);
        $this->assertSame('/third', $panels->get('third')['path']);
    }

    public function test_duplicate_path_is_rejected(): void
    {
        $file = $this->root.'/Studio/panel.php';
        file_put_contents($file, str_replace("'/studio'", "'/console'", file_get_contents($file)));
        $this->expectException(\LogicException::class);
        new Registry($this->root);
    }

    public function test_audit_failure_rolls_back_token(): void
    {
        Schema::drop('vma_events');
        $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'test-only'])->assertStatus(503);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_expired_foreign_and_inactive_tokens_are_rejected(): void
    {
        $user = Account::whereName('console')->firstOrFail();
        $foreign = $user->createToken('other', ['*'], now()->addHour());
        $this->withToken($foreign->plainTextToken)->getJson('/api/console/me')->assertUnauthorized();
        $this->withToken($this->login());
        DB::table('personal_access_tokens')->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/console/me')->assertUnauthorized();
        $this->withToken($this->login());
        Account::whereName('console')->update(['subject' => null]);
        $this->getJson('/api/console/me')->assertUnauthorized();
    }

    public function test_unknown_permission_fails_registration(): void
    {
        file_put_contents($this->root.'/Studio/permissions.php', '<?php return [];');
        $this->expectException(\LogicException::class);
        new Registry($this->root);
    }

    public function test_action_exception_rolls_back_and_logs_trace(): void
    {
        $this->withToken($this->login());
        $role = DB::table('vma_roles')->insertGetId(['code' => 'staff', 'panel' => 'console', 'subject' => '10']);
        RoleLinks::attach(['role_id' => $role, 'account' => Account::whereName('console')->first()->id]);
        RoleLinks::grant(['role_id' => $role, 'permission' => 'console.workspace.read']);
        $this->app->bind(Sample::class, fn () => new class implements Action
        {
            public function rules(): array
            {
                return [];
            }

            public function allows(Context $context, array $validated): bool
            {
                return true;
            }

            public function execute(Context $context, array $validated): array
            {
                DB::table('vma_roles')->update(['active' => false]);
                throw new \RuntimeException('internal');
            }
        });
        $response = $this->postJson('/api/console/actions/read')->assertStatus(503)->assertDontSee('internal');
        $this->assertDatabaseHas('vma_roles', ['id' => $role, 'active' => true]);
        $this->assertDatabaseHas('vma_events', ['trace' => $response->headers->get('X-Request-Id'), 'reason' => 'execution_failed']);
    }

    public function test_scaffold_is_non_destructive_and_rejects_overlaps(): void
    {
        $root = $this->root.'/new-panels';
        config(['laravel-vben-multi-admin.frontend_panels' => $root]);
        $this->artisan('multi-admin:install')->assertSuccessful();
        $this->assertSame(['admin'], array_keys((new Registry($root))->all()));
        $path = $root.'/Admin/panel.php';
        file_put_contents($path, str_replace('总后台', '自定义', file_get_contents($path)));
        $this->artisan('multi-admin:install')->assertSuccessful();
        $this->assertSame('自定义', (new Registry($root))->get('admin')['name']);
        $this->artisan('multi-admin:make MerchantAgent --user-type=3 --path=/partner --label=代理')->assertSuccessful();
        $this->artisan('multi-admin:sync-catalog')->assertSuccessful();
        $this->assertDatabaseCount('vma_panels', 2);
        $this->assertDatabaseMissing('vma_permission_menus', ['menu' => 'workspace']);
        $this->assertDatabaseMissing('vma_menus', ['code' => 'workspace']);
        $this->assertDatabaseHas('vma_permissions', ['panel_id' => 'admin', 'code' => 'audit.merchant-agent.login']);
        $this->assertDatabaseCount('vma_role_users', 0);
        $panel = (new Registry($root))->get('merchant-agent');
        $admin = (new Registry($root))->get('admin');
        $this->assertSame(['admin', 'merchant-agent'], array_keys($admin['log_sources']));
        $this->assertSame('代理', $admin['log_sources']['merchant-agent']['name']);
        $this->assertArrayHasKey('audit.merchant-agent.login', $admin['permissions']);
        $this->assertArrayHasKey('audit.merchant-agent.operation', $admin['permissions']);
        $this->assertArrayNotHasKey('audit.merchant-agent.login', $panel['permissions']);
        $this->assertFalse($panel['management']);
        $this->assertFalse($panel['enabled']);
        $this->assertSame(['admin'], array_keys((new Registry($root))->enabled()));
        $this->assertSame('/partner', $panel['path']);
        foreach (['Other --user-type=3', 'Other --user-type=4 --path=/api/admin', 'Other --user-type=4 --path=/admin/extra', 'Other --user-type=4 --path=/vendor/multi-admin', 'Other --user-type=4 --api-prefix=/other', '../Other --user-type=5'] as $args) {
            $this->artisan('multi-admin:make '.$args)->assertFailed();
        }
        $this->assertCount(2, (new Registry($root))->all());
    }

    public function test_panel_commands_and_safe_generation(): void
    {
        $this->app->useStoragePath($this->root.'/storage');
        $this->app->usePublicPath($this->root.'/public');
        $this->artisan('multi-admin:list')->assertSuccessful();
        $this->artisan('multi-admin:info --panel=studio')->assertSuccessful();
        $this->artisan('multi-admin:info --panel=unknown')->assertFailed();
        $this->artisan('multi-admin:disable --panel=studio')->assertSuccessful();
        $path = $this->root.'/Studio/panel.php';
        $original = file_get_contents($path);
        $this->assertFalse((new Registry($this->root))->get('studio')['enabled']);
        $this->artisan('multi-admin:enable --panel=studio')->assertFailed();
        $this->artisan('multi-admin:doctor --panel=studio')->assertFailed();
        $this->artisan('multi-admin:make-module Orders --panel=studio --dry-run')->assertSuccessful();
        $module = $this->root.'/Studio/Modules/Orders';
        $this->assertDirectoryDoesNotExist($module);
        $this->artisan('multi-admin:make-module Orders --panel=studio')->assertSuccessful();
        $this->artisan('multi-admin:make-module Orders --panel=studio')->assertFailed();
        $this->artisan('multi-admin:make-module ../Escape --panel=studio')->assertFailed();
        $this->assertDatabaseHas('vma_permissions', ['panel_id' => 'studio', 'code' => 'business.orders.read']);
        $this->assertDatabaseMissing('vma_permissions', ['panel_id' => 'console', 'code' => 'business.orders.read']);
        $this->assertDatabaseCount('vma_role_users', 0);
        $this->assertSame([], (new Registry($this->root))->get('studio')['business']);
        foreach (glob($module.'/*.php') as $file) {
            if (basename($file) !== 'multi-admin.php') {
                require_once $file;
            }
        }
        $config = require $module.'/multi-admin.php';
        $config['enabled'] = true;
        file_put_contents($module.'/multi-admin.php', '<?php return '.var_export($config, true).';');
        $registered = (new Registry($this->root))->get('studio');
        $this->assertArrayHasKey('GET business/orders', $registered['business']);
        $this->assertFalse((new $config['policy'])->allows(new Context('studio', '2', '10', []), 'index', null));
        $this->artisan('multi-admin:sync-catalog')->assertSuccessful();
        $this->assertDatabaseHas('vma_permission_menus', ['panel_id' => 'studio', 'menu' => 'orders', 'permission' => 'business.orders.read']);
        $this->artisan('multi-admin:make-class Invoice --type=model --panel=studio')->assertSuccessful();
        $this->artisan('multi-admin:make-class Invoice --type=model --panel=studio')->assertFailed();
        $this->assertFileExists($this->root.'/Studio/Models/Invoice.php');
        $this->assertSame($original, file_get_contents($path));
        $this->artisan('multi-admin:make Reports --user-type=9 --dry-run')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($this->root.'/Reports');
        $this->artisan('multi-admin:make Admin --user-type=7')->assertFailed();
        $this->artisan('multi-admin:make Reports --user-type=1')->assertFailed();
        DB::table('vma_panels')->where('panel_id', 'studio')->update(['user_type' => 77]);
        $this->artisan('multi-admin:make-module Refunds --panel=studio')->assertFailed();
        $this->assertDirectoryDoesNotExist($this->root.'/Studio/Modules/Refunds');
        $this->assertDatabaseMissing('vma_permissions', ['panel_id' => 'studio', 'code' => 'business.refunds.read']);
    }

    public function test_activation_requires_release_scoped_provider_and_catalog(): void
    {
        $this->app->useStoragePath($this->root.'/storage');
        $this->app->usePublicPath($this->root.'/public');
        $path = $this->root.'/Studio/panel.php';
        $panel = require $path;
        $panel['enabled'] = false;
        $panel['auth'] = ['provider' => StudioIdentity::class];
        file_put_contents($path, '<?php return '.var_export($panel, true).';');
        $this->artisan('multi-admin:sync-catalog')->assertSuccessful();
        $version = '20261231010000-aaaaaaaaaa';
        $this->fixtureBuild('studio', $version);
        $this->artisan("multi-admin:publish --panel=studio --version-id=$version")->assertSuccessful();
        $this->artisan('multi-admin:doctor --panel=studio')->assertSuccessful();
        $this->artisan('multi-admin:enable --panel=studio')->assertSuccessful();
        $this->assertTrue((new Registry($this->root))->get('studio')['enabled']);
        file_put_contents($path, "\n", FILE_APPEND);
        $this->assertFalse((new Registry($this->root))->get('studio')['enabled']);
        $this->artisan('multi-admin:enable --panel=studio')->assertSuccessful();
        $this->artisan('multi-admin:disable --panel=studio')->assertSuccessful();
        $this->assertFalse((new Registry($this->root))->get('studio')['enabled']);
        file_put_contents(public_path("vendor/multi-admin/studio/$version/js/app.js"), 'bad');
        $this->artisan('multi-admin:enable --panel=studio')->assertFailed();
        $this->assertFalse((new Registry($this->root))->get('studio')['enabled']);
    }

    private function fixtureBuild(string $id, string $version): void
    {
        $dir = storage_path("multi-admin/$id/$version");
        File::ensureDirectoryExists("$dir/dist/js");
        $html = '<html><head></head><body>'.$version.'</body></html>';
        file_put_contents("$dir/dist/index.html", $html);
        file_put_contents("$dir/dist/js/app.js", $version);
        file_put_contents("$dir/manifest.json", json_encode(['panel' => $id, 'version' => $version, 'html' => hash('sha256', $html), 'files' => ['js/app.js' => hash('sha256', $version)]]));
    }

    public function test_release_switch_and_integrity_are_panel_scoped(): void
    {
        $this->app->useStoragePath($this->root.'/storage');
        $this->app->usePublicPath($this->root.'/public');
        $a = '20261231010000-aaaaaaaaaa';
        $b = '20261231011000-bbbbbbbbbb';
        $c = '20261231012000-cccccccccc';
        $this->get('/console')->assertStatus(503);
        foreach ([$a, $b, $c] as $version) {
            $this->fixtureBuild('console', $version);
        }
        $this->artisan("multi-admin:publish --panel=console --version-id=$a")->assertSuccessful();
        $this->get('/console/login')->assertOk()->assertHeader('X-Multi-Admin-Version', $a)->assertDontSee('studio')->assertDontSee('user_type');
        $this->get('/studio')->assertStatus(503);
        $this->artisan("multi-admin:publish --panel=studio --version-id=$a")->assertFailed();
        $this->artisan("multi-admin:publish --panel=console --version-id=$b")->assertSuccessful();
        $this->assertFileExists(public_path("vendor/multi-admin/console/$a/js/app.js"));
        $this->assertFileDoesNotExist(public_path("vendor/multi-admin/console/$a/index.html"));
        $this->artisan('multi-admin:rollback --panel=console')->assertSuccessful();
        $this->get('/console')->assertHeader('X-Multi-Admin-Version', $a);
        $this->artisan("multi-admin:rollback --panel=console --version-id=$b")->assertSuccessful();
        $this->artisan("multi-admin:rollback --panel=console --version-id=$c")->assertFailed();
        file_put_contents(storage_path("multi-admin/console/$c/dist/js/app.js"), 'changed');
        $this->artisan("multi-admin:publish --panel=console --version-id=$c")->assertFailed();
        file_put_contents(public_path("vendor/multi-admin/console/$a/js/app.js"), 'changed');
        $this->artisan('multi-admin:rollback --panel=console')->assertFailed();
        $this->artisan('multi-admin:rollback')->assertFailed();
        $this->artisan('multi-admin:publish --panel=console --version-id=../other')->assertFailed();
        $this->artisan('multi-admin:publish --panel=unknown')->assertFailed();
        $this->get('/console')->assertHeader('X-Multi-Admin-Version', $b);
        $this->artisan('multi-admin:versions --panel=console')->assertSuccessful();
    }
}

final class Note extends Model
{
    public $timestamps = false;
}

final class NotePolicy extends BusinessPolicy
{
    public function model(): string
    {
        return Note::class;
    }

    public function restrict(Builder $query, Context $actor): void
    {
        $query->where('id', '<>', 5);
    }

    public function allows(Context $actor, string $action, ?Model $record): bool
    {
        return $action !== 'update' || request()->input('title') !== 'denied';
    }
}
final class UpdateNoteRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => 'required|string'];
    }

    public function authorize(): bool
    {
        return (string) $this->user()->getAuthIdentifier() === app(PanelContext::class)->actor->account;
    }
}
final class NotesController
{
    public function index(DataScope $scope): array
    {
        return ['count' => $scope->query()->count()];
    }

    public function show(Note $record): array
    {
        return ['id' => $record->getKey()];
    }

    public function batch(Request $request, DataScope $scope): array
    {
        $ids = $request->validate(['ids' => 'required|array'])['ids'];
        foreach ($scope->batch($ids) as $note) {
            $note->title = 'batch';
            $note->saveOrFail();
        }

        return ['ok' => true];
    }

    public function update(UpdateNoteRequest $request, Note $record): array
    {
        $data = $request->validated();
        $record->title = $data['title'];
        $record->saveOrFail();
        abort_if($record->title === 'rollback', 403);

        return ['id' => $record->getKey()];
    }
}

final class StudioSecurity extends SecurityProfile
{
    protected static function defaults(): array
    {
        return ['protection' => ['enabled' => true, 'threshold' => 5]];
    }

    public static function allowsLoginFrom(string $panelId, string $ip): bool
    {
        return $ip !== '192.0.2.87';
    }
}
