<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\Action;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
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
        $app['config']->set('cache.default', 'array');
        $this->root = sys_get_temp_dir().'/panels-'.bin2hex(random_bytes(8));
        foreach (['Console', 'Studio', 'Third', 'Fourth', 'Fifth'] as $i => $name) {
            $dir = $this->root.'/'.$name;
            mkdir($dir, 0700, true);
            $id = strtolower($name);
            $panel = ['id' => $id, 'name' => $name, 'path' => '/'.$id, 'api_prefix' => '/api/'.$id, 'user_type' => $i + 1];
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

    private function login(): string
    {
        return $this->postJson('/api/console/login', ['username' => 'console', 'password' => 'test-only'])->assertOk()->json('token');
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
        DB::table('vma_user_roles')->insert(['role_id' => $role, 'account' => $account]);
        DB::table('vma_role_permissions')->insert(['role_id' => $role, 'permission' => 'console.workspace.read']);
        $url = '/api/console/actions/read';
        $this->postJson($url, ['record' => 10])->assertForbidden();
        DB::table('vma_roles')->update(['subject' => '10']);
        $this->getJson('/api/console/menus')->assertJsonPath('0.path', '/console/workspace');
        $this->postJson($url, ['record' => 10, 'owner' => true])->assertStatus(422);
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
        DB::table('vma_user_roles')->insert(['role_id' => $role, 'account' => Account::whereName('console')->first()->id]);
        DB::table('vma_role_permissions')->insert(['role_id' => $role, 'permission' => 'console.workspace.read']);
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
        $this->assertDatabaseHas('vma_permission_menus', ['panel_id'=>'merchant-agent', 'menu'=>'workspace', 'permission'=>'workspace.read']);
        $this->assertDatabaseHas('vma_permissions', ['panel_id'=>'admin','code'=>'audit.merchant-agent.login']);
        $this->assertDatabaseCount('vma_user_roles', 0);
        $panel = (new Registry($root))->get('merchant-agent');
        $admin = (new Registry($root))->get('admin');
        $this->assertSame(['admin', 'merchant-agent'], array_keys($admin['log_sources']));
        $this->assertSame('代理', $admin['log_sources']['merchant-agent']['name']);
        $this->assertArrayHasKey('audit.merchant-agent.login', $admin['permissions']);
        $this->assertArrayHasKey('audit.merchant-agent.operation', $admin['permissions']);
        $this->assertArrayNotHasKey('audit.merchant-agent.login', $panel['permissions']);
        $this->assertFalse($panel['management']);
        $this->assertSame('/partner', $panel['path']);
        foreach (['Other --user-type=3', 'Other --user-type=4 --path=/api/admin', 'Other --user-type=4 --path=/admin/extra', 'Other --user-type=4 --path=/vendor/multi-admin', 'Other --user-type=4 --api-prefix=/other', '../Other --user-type=5'] as $args) {
            $this->artisan('multi-admin:make '.$args)->assertFailed();
        }
        $this->assertCount(2, (new Registry($root))->all());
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
