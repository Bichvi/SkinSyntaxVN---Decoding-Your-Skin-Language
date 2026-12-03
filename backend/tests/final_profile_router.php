<?php
// Local-only workbench. Normal test flows use current source; A/B is FPM read-only.
if(PHP_SAPI!=='cli-server'||getenv('DB_MODE')!=='local'||getenv('SS_HOME_PROFILE_FIXTURE')!=='1'){http_response_code(404);return;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_GET['r']??'')!=='xulydangnhap'){http_response_code(204);return;}
$variant=$_SERVER['HTTP_X_SS_FINAL_VARIANT']??'';
if($variant!==''&&in_array($path,['/','/index.php'],true)) {
 require __DIR__.'/final_profile_fcgi.php';
 finalProfileFcgi($_SERVER['QUERY_STRING']??'',$_SERVER['HTTP_X_HOME_AUDIT_CASE']??'cc-final-browser',$variant);return;
}
require __DIR__.'/cache_perf_router.php';
