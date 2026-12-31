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
                copy(__DIR__.'/../examples/Panels/Console/'.$file.'.php', $dir.'/'.$file.'.php');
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
        $this->assertDatabaseCount('personal_access_tokens',0);
    }
}
