<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server' || $_SERVER['SERVER_PORT'] != 18983 ||
    getenv('MONGO_URI') !== 'mongodb://127.0.0.1:27105/?directConnection=true' ||
    !preg_match('/^skinsyntax_review_stage_[a-z0-9]+$/D',getenv('MONGO_DB_NAME') ?: '') ||
    getenv('APP_URL') !== 'http://127.0.0.1:18983' || !getenv('REVIEW_UPLOAD_DIR')) { http_response_code(403); return; }
function ss_load_env(string $path): void {}
$root = dirname(__DIR__,3);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path,'/assets/') && !str_contains($path,'..') && is_file($root.'/frontend/public'.$path)) return false;
if (preg_match('~^/uploads/reviews/([0-9a-f]{32}\.(?:png|jpg|webp))$~D',$path,$m)) {
    $file = getenv('REVIEW_UPLOAD_DIR').'/'.$m[1];
    if (!is_file($file)) { http_response_code(404); return; }
    header('Content-Type: '.(new finfo(FILEINFO_MIME_TYPE))->file($file));
    readfile($file); return;
}
if (!in_array($path,['/','/index.php'],true)) { http_response_code(404); return; }
session_name('SSReviewPilot18983');
if (($_GET['r'] ?? 'home') === 'home') {
    header('Location: /index.php?'.http_build_query(['r'=>'chitiet','id'=>'990001','tab'=>'danh-gia']+$_GET));
    return;
}
if (!in_array($_GET['r'],['chitiet','dangnhap','xulydangnhap','dangxuat','hoso','guidanhgia','admin_reviews','staff_reviews','admin_dashboard','staff_review_reply'],true)) { http_response_code(404); return; }
require $root.'/frontend/public/index.php';
