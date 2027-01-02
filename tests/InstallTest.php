<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Frontend\Releases;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Logs\LogsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Profile\ProfileRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Management\User;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\TestCase;

final class InstallTest extends TestCase
{
    private string $root;

    protected function getPackageProviders($app)
    {
        return [SanctumServiceProvider::class, MultiAdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $this->root = sys_get_temp_dir().'/vma-install-'.bin2hex(random_bytes(8));
        foreach (['config', 'public', 'storage/framework/cache', 'database/migrations'] as $sub) {
            mkdir($this->root.'/'.$sub, 0700, true);
        }
        $app->useConfigPath($this->root.'/config');
        $app->usePublicPath($this->root.'/public');
        $app->useStoragePath($this->root.'/storage');
        $app->useDatabasePath($this->root.'/database');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('laravel-vben-multi-admin.panels', $this->root.'/Panels');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_independent_release_rejects_wrong_panel_and_damaged_rollback(): void
    {
        $admin = new Releases(['id' => 'admin']);
        $version = $admin->run('install');
        $original = $admin->state();
        $other = new Releases(['id' => 'studio']);
        $this->assertNotSame($admin->revision($original), $other->revision($original));
        $dir = storage_path("multi-admin/studio/$version");
        File::copyDirectory(storage_path("multi-admin/admin/$version"), $dir);
        try {
            $other->run('publish', $version);
            $this->fail('Foreign manifest accepted');
        } catch (\RuntimeException $error) {
            $this->assertSame('Release metadata mismatch', $error->getMessage());
        }
        $this->assertNull($other->state()['current']);
        foreach (['20300101010101-1111111111', '20300101010102-2222222222'] as $id) {
            $path = storage_path("multi-admin/studio/$id");
            File::ensureDirectoryExists($path.'/dist');
            File::put($path.'/dist/index.html', $id);
            File::put($path.'/dist/app.js', $id);
            File::put($path.'/manifest.json', json_encode(['version' => $id, 'panel' => 'studio', 'html' => hash('sha256', $id), 'files' => ['app.js' => hash('sha256', $id)]]));
            $other->run('publish', $id);
        }
        $previous = $other->state()['previous'];
        $other->run('rollback', $previous);
        $this->assertSame($previous, $other->state()['current']);
        $before = $other->state();
        File::put(public_path("vendor/multi-admin/studio/$id/app.js"), 'damaged');
        try {
            $other->run('rollback', $id);
            $this->fail('Corrupt assets accepted');
        } catch (\RuntimeException $error) {
            $this->assertSame('Published assets failed integrity check', $error->getMessage());
        }
        $this->assertSame($before, $other->state());
        $this->assertSame($original, $admin->state());
        $admin->verifyCurrent();
    }

    public function test_module_layout_preserves_the_original_user_identity(): void
    {
        $legacy = 'Chencongbao\\LaravelVbenMultiAdmin\\Models\\User';
        $this->assertSame($legacy, (new User)->getMorphClass());
        $this->assertInstanceOf(User::class, new $legacy);
        $this->assertSame(User::class, Relation::getMorphedModel($legacy));
        foreach (['Auth', 'Management', 'Profile', 'Settings', 'Logs', 'Extensions'] as $module) {
            $this->assertFileExists(dirname(__DIR__).'/routes/api/'.strtolower($module).'.php');
            foreach (['Services', 'Http/Requests'] as $layer) {
                $this->assertNotEmpty(glob(dirname(__DIR__)."/src/$layer/$module/*.php"));
            }
            if ($module !== 'Extensions') {
                $this->assertNotEmpty(glob(dirname(__DIR__)."/src/Models/$module/*.php"));
            }
        }
    }

    public function test_module_request_rejects_a_valid_endpoint_from_another_module(): void
    {
        $request = Request::create('/logs/login', 'GET');
        $this->assertSame([], LogsRequest::check($request, 'logs/login'));
        $this->expectException(Denied::class);
        ProfileRequest::check($request, 'logs/login');
    }

    public function test_preflight_new_install_and_repeat(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('multi-admin:install', ['--check' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('users'));
        $legacyWrites = [];
        DB::listen(function ($query) use (&$legacyWrites) {
            if (preg_match('/(create|rename|alter).*vma_(prev|retiring)_/i', $query->sql)) {
                $legacyWrites[] = $query->sql;
            }
        });
        $cmd = $this->artisan('multi-admin:install', ['--path' => '/desk', '--name' => 'Desk']);
        foreach (['cmsadmin', 'admin'] as $name) {
            $secret = bin2hex(random_bytes(16));
            $cmd->expectsQuestion("Initial password for $name", $secret)->expectsQuestion("Confirm password for $name", $secret);
        }
        $cmd->assertSuccessful()->execute();
        $panel = (new Registry($this->root.'/Panels'))->get('admin');
        $this->assertSame('/desk', $panel['path']);
        $this->assertSame('Desk', $panel['name']);
        $this->assertTrue($panel['login_captcha']);
        $this->assertSame([1 => 'cmsadmin', 2 => 'admin'], User::orderBy('id')->pluck('username', 'id')->all());
        $this->assertDatabaseCount('admin_users', 2);
        $this->assertDatabaseCount('vma_role_users', 2);
        $this->assertDatabaseCount('vma_roles', 2);
        $this->assertDatabaseCount('vma_role_permissions', 0);
        foreach (['1' => 'super_admin', '2' => 'admin'] as $id => $code) {
            $this->assertSame($code, DB::table('vma_roles as r')->join('vma_role_users as u', 'u.role_id', '=', 'r.id')->where('account', (string) $id)->value('code'));
        }
        $this->assertDatabaseMissing('vma_role_permissions', ['permission' => 'admin.workspace.read']);
        $this->assertFalse(Schema::hasTable('vma_dictionary'));
        $this->assertFalse(Schema::hasColumn('vma_permissions', 'http_method'));
        $this->assertFalse(Schema::hasColumn('vma_permissions', 'http_path'));
        $this->assertFalse(Schema::hasColumn('vma_menus', 'icon'));
        $cleanup = require __DIR__.'/../database/migrations/2027_01_06_000001_remove_unused_catalog_storage.php';
        $cleanup->down();
        $this->assertTrue(Schema::hasTable('vma_dictionary'));
        $this->assertTrue(Schema::hasColumns('vma_permissions', ['http_method', 'http_path']));
        $menu = DB::table('vma_menus')->firstOrFail();
        DB::table('vma_menus')->where('id', $menu->id)->update(['icon' => 'custom']);
        try {
            $cleanup->up();
            $this->fail('Populated extension fields must block cleanup.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('vma_menus.icon', $exception->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('vma_permissions', 'http_path'));
        DB::table('vma_menus')->where('id', $menu->id)->update(['icon' => null]);
        $cleanup->up();
        $cleanup->up();
        $this->assertDatabaseMissing('vma_menus', ['code' => 'workspace']);
        $this->assertDatabaseMissing('vma_permissions', ['code' => 'workspace.read']);
        $release = new Releases($panel);
        [$version,$html] = $release->entry();
        $this->assertStringContainsString('/vendor/multi-admin/admin/'.$version.'/', $html);
        $operator = User::findOrFail(2);
        $operator->forceFill(['nickname' => 'Custom', 'login_white_ip' => ['192.0.2.8'], 'status' => false])->saveOrFail();
        $snapshot = $operator->fresh()->only(['nickname', 'login_white_ip', 'status', 'subject']);
        $hashes = User::pluck('password')->all();
        $this->artisan('multi-admin:install', ['--no-interaction' => true])->assertSuccessful();
        $this->assertSame([], $legacyWrites);
        $legacy = ['roles', 'permissions', 'menus', 'user_roles', 'role_permissions', 'role_menus', 'permission_menus'];
        foreach ($legacy as $name) {
            $this->assertFalse(Schema::hasTable('vma_prev_'.$name));
            DB::statement('CREATE TABLE vma_prev_'.$name.' (id INTEGER PRIMARY KEY)');
        }
        DB::statement('CREATE TABLE vma_prev_unrelated (id INTEGER PRIMARY KEY)');
        $retire = require __DIR__.'/../database/migrations/2027_01_07_000001_drop_legacy_access_snapshots.php';
        $retire->up();
        $retire->up();
        $retire->down();
        foreach ($legacy as $name) {
            $this->assertFalse(Schema::hasTable('vma_prev_'.$name));
        }
        $this->assertTrue(Schema::hasTable('vma_prev_unrelated'));
        $this->assertSame($hashes, User::pluck('password')->all());
        $this->assertSame($snapshot, $operator->fresh()->only(array_keys($snapshot)));
        $this->assertSame('/desk', (new Registry($this->root.'/Panels'))->get('admin')['path']);
        $this->assertSame($version, $release->prebuilt());
        $this->assertCount(1, $release->state()['history']);
        $this->assertDatabaseCount('vma_role_users', 2);
        $this->assertDatabaseCount('vma_roles', 2);
        $this->assertDatabaseCount('vma_role_permissions', 0);
        foreach (['1' => 'super_admin', '2' => 'admin'] as $id => $code) {
            $this->assertSame($code, DB::table('vma_roles as r')->join('vma_role_users as u', 'u.role_id', '=', 'r.id')->where('account', (string) $id)->value('code'));
        }
    }

    public function test_config_cache_blocks_install_before_any_writes(): void
    {
        $this->app->instance('config_loaded_from_cache', true);
        $this->artisan('multi-admin:install', ['--no-interaction' => true])
            ->expectsOutput('Set APP_KEY and clear route/config caches before installation.')
            ->assertFailed();
        self::assertFalse(Schema::hasTable('users'));
    }

    public function test_automation_rejects_missing_and_duplicate_secrets_before_migrating(): void
    {
        $keys = ['CMSADMIN_INITIAL_PASSWORD', 'ADMIN_INITIAL_PASSWORD'];
        $originals = array_map(fn ($key) => getenv($key, true), $keys);
        try {
            foreach ($keys as $key) {
                putenv($key);
            }
            $options = ['--no-interaction' => true, '--skip-frontend' => true];
            $this->artisan('multi-admin:install', $options)->assertFailed();
            self::assertFalse(Schema::hasTable('users'));
            $secret = bin2hex(random_bytes(16));
            foreach ($keys as $key) {
                putenv($key.'='.$secret);
            }
            $this->artisan('multi-admin:install', $options)->assertFailed();
            self::assertFalse(Schema::hasTable('users'));
            putenv($keys[1].'='.bin2hex(random_bytes(16)));
            $this->artisan('multi-admin:install', $options)->assertSuccessful();
            self::assertTrue(password_verify($secret, User::findOrFail(1)->password));
        } finally {
            foreach ($keys as $index => $key) {
                putenv($originals[$index] === false ? $key : $key.'='.$originals[$index]);
            }
        }
    }

    public function test_nonempty_host_users_are_not_promoted(): void
    {
        Schema::create('users', fn ($t) => $t->id());
        DB::table('users')->insert(['id' => 1]);
        $this->artisan('multi-admin:install', ['--no-interaction' => true])->assertFailed();
        $this->assertFalse(Schema::hasTable('admin_users'));
        $this->assertDirectoryDoesNotExist($this->root.'/Panels/Admin');
        $this->assertDatabaseCount('users', 1);
    }
}
