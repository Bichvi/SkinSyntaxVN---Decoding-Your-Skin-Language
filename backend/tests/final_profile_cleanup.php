<?php
// Exact owned workbench paths/prefixes only; never the application's cache/session namespace.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';
$roots=['/tmp/ss-final-before','/tmp/ss-final-after'];
if(($argv[1]??'')==='--manifest') {
    $result=['php'=>PHP_VERSION,'snapshots'=>[]];
    foreach($roots as $root) {
        if(realpath($root)!==$root||is_link($root)||is_file($root.'/backend/.env'))throw new RuntimeException('Unexpected snapshot');
        foreach(['backend/app/models/SanPham.php','backend/app/models/CustomerVoucher.php','backend/app/controllers/HomeController.php','frontend/views/layouts/header.php','backend/tests/home_pipeline_profile.php'] as $path)$result['snapshots'][basename($root)][$path]=hash_file('sha256',$root.'/'.$path);
    }
    echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;exit;
}
if(($argv[1]??'')!=='--cleanup')throw new RuntimeException('Explicit cleanup action required');
$redis=new Predis\Client('redis://redis:6379/0');$redis->ping();$keys=0;$files=0;
$prefixes=['ss-home-pipeline:cc-final-','ss-final-browser:'];
$loadBatch=getenv('SS_FINAL_LOAD_BATCH')?:'';
if($loadBatch!==''){
    if(!preg_match('/^gl-[a-f0-9]{8}$/D',$loadBatch))throw new RuntimeException('Unexpected load batch');
    $prefixes[]='ss-home-pipeline:'.$loadBatch.'-';
}
foreach($prefixes as $prefix) {
    $cursor='0';do {
        [$cursor,$found]=$redis->scan($cursor,['MATCH'=>$prefix.'*','COUNT'=>100]);
        foreach($found as $key)if(!str_starts_with($key,$prefix))throw new RuntimeException('Cache namespace escape');
        if($found)$keys+=(int)$redis->del($found);
    }while((string)$cursor!=='0');
}
foreach(['/tmp/ss-home-profile-cc-final-*.json','/tmp/ss-simple-profile-cc-final-*.json'] as $pattern)foreach(glob($pattern)?:[] as $path)if(is_file($path)&&!is_link($path)&&unlink($path))$files++;
if($loadBatch!=='')foreach(['/tmp/ss-home-profile-'.$loadBatch.'-*.json','/tmp/ss-simple-profile-'.$loadBatch.'-*.json'] as $pattern)foreach(glob($pattern)?:[] as $path)if(is_file($path)&&!is_link($path)&&unlink($path))$files++;
foreach($roots as $root) {
    if(!file_exists($root))continue;
    if(realpath($root)!==$root||is_link($root)||!is_file($root.'/backend/tests/home_pipeline_profile.php'))throw new RuntimeException('Unexpected snapshot');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry) {
        $path=$entry->getPathname();if(!str_starts_with($path,$root.'/'))throw new RuntimeException('Snapshot escape');
        if($entry->isLink()||$entry->isFile()){if(unlink($path))$files++;}else rmdir($path);
    }rmdir($root);
}
if(is_link('/var/www/backend')&&readlink('/var/www/backend')==='/var/www/html')unlink('/var/www/backend');
echo json_encode(['owned_keys_removed'=>$keys,'owned_files_removed'=>$files,'global_flush'=>false,'sessions_deleted'=>false]).PHP_EOL;
