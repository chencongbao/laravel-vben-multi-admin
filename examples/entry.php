<?php

// Serve one public panel descriptor. Never serialize the permission registry.
function servePanel(string $root, string $dist, string $path): void
{
    if ($path === '/favicon.ico') {
        header('Content-Type: image/svg+xml');
        echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#3457d5"/><path fill="white" d="M6 24 15 8h5l-9 16zm9 0 9-16h3l-9 16z"/></svg>';
        exit;
    }
    if (preg_match('~^/(css|js|jse)/[\w.-]+\.(css|js)$~D', $path)) {
        return;
    }
    $configs = [];
    foreach (glob($root.'/*/panel.php') as $file) {
        $p = require $file;
        $configs[$p['id']] = $p;
    }
    if ($path === '/' && isset($configs['admin'])) {
        header('Location: '.$configs['admin']['path']);
        exit;
    }
    foreach ($configs as $p) {
        if (str_starts_with($path, $p['api_prefix'].'/')) {
            return;
        }
    }
    foreach ($configs as $p) {
        if ($path !== $p['path'] && ! str_starts_with($path, $p['path'].'/')) {
            continue;
        }
        $public = array_intersect_key($p, array_flip(['id', 'name', 'path', 'api_prefix', 'color', 'brand', 'logo']));
        $value = htmlspecialchars(json_encode($public, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        header('Referrer-Policy: no-referrer');
        echo str_replace('<head>', '<head><meta name="panel" content="'.$value.'">', file_get_contents($dist.'/index.html'));
        exit;
    }
    http_response_code(404);
    exit;
}
