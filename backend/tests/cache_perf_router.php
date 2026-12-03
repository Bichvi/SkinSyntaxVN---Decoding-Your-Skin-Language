<?php
// Development-only router for the isolated read-only cache acceptance server.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/')) {
    $assetRoot = realpath('/var/www/frontend/public/assets');
    $file = realpath('/var/www/frontend/public' . $path);
    if ($file && str_starts_with($file, $assetRoot . DIRECTORY_SEPARATOR) && is_file($file)) {
        $types = ['js'=>'application/javascript', 'css'=>'text/css', 'png'=>'image/png',
            'webp'=>'image/webp', 'svg'=>'image/svg+xml', 'woff2'=>'font/woff2','html'=>'text/html'];
        header('Content-Type: ' . ($types[pathinfo($file,PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
        header('Cache-Control: public, max-age=3600');
        readfile($file);
        return true;
    }
    http_response_code(404);
    return true;
}
if ($path !== '/' && $path !== '/index.php') { http_response_code(404); return true; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/public/index.php';
