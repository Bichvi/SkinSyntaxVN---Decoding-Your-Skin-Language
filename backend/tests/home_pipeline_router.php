<?php
// Temporary localhost-only workbench; this router is never a production entrypoint.
if(PHP_SAPI!=='cli-server' || getenv('SS_HOME_PROFILE_FIXTURE')!=='1' || getenv('DB_MODE')!=='local'){http_response_code(404);return;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
// Block analytics before PHP; browser routing would disable HTTP cache and can
// leave canceled pre-navigation requests suspended in the automation layer.
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST' && !in_array($_GET['r']??'', ['xulydangnhap','chat_purchase_action','home_quick_profile'],true)){
 http_response_code(204);return;
}
if(($_SERVER['HTTP_X_HOME_AUDIT_BACKEND']??'')==='atlas' && !str_starts_with($path,'/assets/')){
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);return;}
 require __DIR__.'/home_pipeline_fcgi.php';$case=$_SERVER['HTTP_X_HOME_AUDIT_CASE']??'default';
 if($path==='/__audit_report__')homeProfileFcgi('__home_profile_report__=1&report_route='.rawurlencode($_GET['route']??'home'),$_GET['case']??$case);
 elseif(in_array($path,['/','/index.php'],true))homeProfileFcgi($_SERVER['QUERY_STRING']??'',$case);
 else http_response_code(404);return;
}
if($path==='/__audit_report__'){
 $case=$_GET['case']??'';$route=$_GET['route']??'home';
 if(!preg_match('/^[a-z0-9-]{1,70}$/D',$case)||!preg_match('/^[a-z0-9_]{1,60}$/D',$route)){http_response_code(400);return;}
 $file='/tmp/ss-home-profile-'.$case.'-'.$route.'.json';
 header('Content-Type: application/json');header('Cache-Control: no-store');
 if(is_file($file))readfile($file);else{http_response_code(404);echo '{}';}return;
}
if(str_starts_with($path,'/assets/')){
 $root=realpath('/var/www/frontend/public/assets');$file=realpath('/var/www/frontend/public'.$path);
 if(!$file||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)){http_response_code(404);return;}
 $types=['js'=>'application/javascript','css'=>'text/css','html'=>'text/html','webp'=>'image/webp','png'=>'image/png','svg'=>'image/svg+xml','woff2'=>'font/woff2'];
 header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));
 header('Cache-Control: public, max-age=3600');readfile($file);return;
}
if(!in_array($path,['/','/index.php'],true)){http_response_code(404);return;}
$_SERVER['SCRIPT_NAME']='/index.php';require __DIR__.'/home_pipeline_profile.php';
