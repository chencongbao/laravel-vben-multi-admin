<?php

// Local preview only. Run from the package root with dist as document root.
use Chencongbao\LaravelVbenMultiAdmin\MultiAdminServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\SanctumServiceProvider;
use MultiAdminExample\Directory;
use Orchestra\Testbench\Foundation\Application;

$dist = realpath(__DIR__.'/../frontend/apps/web-antd/dist');
if (PHP_SAPI !== 'cli-server' || ! $dist || realpath($_SERVER['DOCUMENT_ROOT']) !== $dist ||
    $_SERVER['REMOTE_ADDR'] !== '127.0.0.1' || ! preg_match('/^127\.0\.0\.1:\d+$/D', $_SERVER['HTTP_HOST'] ?? '') ||
    ! getenv('VMA_PREVIEW_PASSWORD')) {
    http_response_code(403);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
require __DIR__.'/entry.php';
servePanel(__DIR__.'/../stubs/Panels', $dist, $path);
if (preg_match('~^/(css|js|jse)/[\w.-]+\.(css|js)$~D', $path)) {
    return false;
}
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/Directory.php';
$app = Application::create();
$app->make(Kernel::class)->bootstrap();
$file = __DIR__.'/.preview-admin.sqlite';
if (! file_exists($file)) {
    touch($file);
}
$keyFile = __DIR__.'/.preview-security.key';
if (! file_exists($keyFile)) {
    $mask = umask(0077);
    $handle = fopen($keyFile, 'x');
    fwrite($handle, random_bytes(32));
    fclose($handle);
    umask($mask);
}
config(['app.key' => 'base64:'.base64_encode(file_get_contents($keyFile)), 'database.default' => 'preview', 'database.connections.preview' => ['driver' => 'sqlite', 'database' => $file],
    'laravel-vben-multi-admin.panels' => __DIR__.'/../stubs/Panels',
    'laravel-vben-multi-admin.identity_provider' => Directory::class,
    'app.debug' => false, 'cache.default' => 'array']);
$app->detectEnvironment(fn () => 'local');
$app->register(SanctumServiceProvider::class);
$app->register(MultiAdminServiceProvider::class);
if (! Schema::hasTable('preview_accounts')) {
    DB::transaction(function () {
        foreach ([__DIR__.'/../vendor/laravel/sanctum/database/migrations', __DIR__.'/../database/migrations'] as $dir) {
            foreach (glob($dir.'/*.php') as $migration) {
                (require $migration)->up();
            }
        }
        Directory::seed();
    });
}
if (! Schema::hasTable('vma_recovery')) {
    (require __DIR__.'/..'.'/database/migrations/2026_12_31_000005_add_password_recovery.php')->up();
}
if (! Schema::hasTable('vma_smtp')) {
    (require __DIR__.'/../database/migrations/2026_12_31_000006_add_mail.php')->up();
}
$app->handleRequest(Request::capture());
