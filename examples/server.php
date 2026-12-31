<?php

// Local preview only. Run from the package root with dist as document root.
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\Foundation\Application;

$dist = realpath(__DIR__.'/../frontend/apps/web-antd/dist');
if (PHP_SAPI !== 'cli-server' || ! $dist || realpath($_SERVER['DOCUMENT_ROOT']) !== $dist ||
    $_SERVER['REMOTE_ADDR'] !== '127.0.0.1' || ! preg_match('/^127\.0\.0\.1:\d+$/D', $_SERVER['HTTP_HOST'] ?? '') ||
    ! getenv('VMA_PREVIEW_PASSWORD')) {
    http_response_code(403);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (! str_starts_with($path, '/api/')) {
    if (preg_match('~^/(css|jse)/[\w.-]+\.(css|js)$~D', $path)) {
        return false;
    }
    readfile($dist.'/index.html');
    exit;
}
require __DIR__.'/../vendor/autoload.php';
final class PreviewAccount extends User
{
    use HasApiTokens;

    public $timestamps = false;
}
final class PreviewProvider implements IdentityProvider
{
    public function authenticate(string $username, #[SensitiveParameter] string $password): ?PreviewAccount
    {
        return hash_equals(getenv('VMA_PREVIEW_PASSWORD'), $password) ? PreviewAccount::where('name', $username)->first() : null;
    }

    public function activeSubject(Model $account): ?string
    {
        return 'preview-'.$account->id;
    }
}
$app = Application::create();
$app->make(Kernel::class)->bootstrap();
$file = __DIR__.'/.preview.sqlite';
if (! file_exists($file)) {
    touch($file);
}
config(['database.default' => 'preview', 'database.connections.preview' => ['driver' => 'sqlite', 'database' => $file],
    'laravel-vben-multi-admin.panels' => __DIR__.'/Panels',
    'laravel-vben-multi-admin.identity_provider' => PreviewProvider::class,
    'app.debug' => false, 'cache.default' => 'array']);
$app->register(SanctumServiceProvider::class);
$app->register(MultiAdminServiceProvider::class);
if (! Schema::hasTable('preview_accounts')) {
    DB::transaction(function () {
        Schema::create('preview_accounts', function ($t) {
            $t->id();
            $t->string('name');
            $t->integer('user_type');
        });
        foreach ([__DIR__.'/../vendor/laravel/sanctum/database/migrations', __DIR__.'/../database/migrations'] as $dir) {
            foreach (glob($dir.'/*.php') as $migration) {
                (require $migration)->up();
            }
        }
        foreach (['console', 'studio'] as $i => $panel) {
            $id = DB::table('preview_accounts')->insertGetId(['name' => $panel, 'user_type' => $i + 1]);
            $role = DB::table('vma_roles')->insertGetId(['panel' => $panel, 'subject' => 'preview-'.$id, 'code' => 'preview']);
            DB::table('vma_user_roles')->insert(['account' => $id, 'role_id' => $role]);
            DB::table('vma_role_permissions')->insert(['role_id' => $role, 'permission' => $panel.'.workspace.read']);
        }
    });
}
$app->handleRequest(Request::capture());
