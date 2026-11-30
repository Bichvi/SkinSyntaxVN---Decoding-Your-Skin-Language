<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || $_SERVER['SERVER_PORT'] !== '18984'
    || getenv('MONGO_URI') !== 'mongodb://127.0.0.1:27106/?replicaSet=cmsStage'
    || !preg_match('/^skinsyntax_cms_e2e_[a-z0-9]+$/D', getenv('MONGO_DB_NAME') ?: '')) {
    http_response_code(403);
    return;
}

function ss_load_env(string $path): void {}
$root = dirname(__DIR__, 3);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/') && !str_contains($path, '..') && is_file($root . '/frontend/public' . $path)) return false;
if (preg_match('~^/uploads/content/([0-9a-f]{32}\.(?:jpg|png|webp))$~D', $path, $match)) {
    $file = rtrim((string)getenv('CONTENT_UPLOAD_DIR'), '/\\') . DIRECTORY_SEPARATOR . $match[1];
    if (!is_file($file)) { http_response_code(404); return; }
    header('Content-Type: ' . ((new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream'));
    readfile($file);
    return;
}
if (!in_array($path, ['/', '/index.php'], true)) { http_response_code(404); return; }
session_name('SkinSyntaxCmsE2E');
require $root . '/backend/public/index.php';
