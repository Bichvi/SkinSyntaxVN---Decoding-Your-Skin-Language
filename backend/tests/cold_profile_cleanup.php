<?php
// Only the explicit local cold-profile workbench. No shared cache flush.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';
if(($argv[1]??'')==='--manifest') {
    $report=['php'=>PHP_VERSION,'snapshots'=>[]];
    foreach(['baseline','candidate'] as $name) {
        $root='/tmp/ss-cold-'.$name;
        if(realpath($root)!==$root||is_link($root))throw new RuntimeException('Unexpected snapshot path');
        foreach(['backend/app/models/SanPham.php','backend/app/models/ProductVideo.php','backend/app/models/VideoRewardCampaign.php','backend/app/controllers/HomeController.php','frontend/views/layouts/header.php'] as $file) {
            $report['snapshots'][$name][$file]=hash_file('sha256',$root.'/'.$file);
        }
        if(is_file($root.'/backend/.env'))throw new RuntimeException('Snapshot must not contain .env');
    }
    echo json_encode($report,JSON_PRETTY_PRINT).PHP_EOL;exit;
}
if(($argv[1]??'')!=='--cleanup')throw new RuntimeException('Explicit manifest/cleanup action required');
$redis=new Predis\Client('redis://redis:6379/0',['parameters'=>['timeout'=>1,'read_write_timeout'=>2]]);
$redis->ping();$keys=0;
// Direct SCAN avoids modifying CacheService's shared invalidation failure flag.
foreach(['ss-home-pipeline:cc-','ss-cold-browser-20261203:'] as $prefix) {
    $cursor='0';
    do {
        [$cursor,$found]=$redis->scan($cursor,['MATCH'=>$prefix.'*','COUNT'=>100]);
        foreach($found as $key)if(!str_starts_with($key,$prefix))throw new RuntimeException('Unexpected cache key');
        if($found)$keys+=(int)$redis->del($found);
    }while((string)$cursor!=='0');
}
$files=0;
foreach(['/tmp/ss-home-profile-cc-*.json','/tmp/ss-simple-profile-cc-*.json'] as $pattern)foreach(glob($pattern)?:[] as $file)if(is_file($file)&&unlink($file))$files++;
foreach(['/tmp/ss-cold-baseline','/tmp/ss-cold-candidate'] as $root) {
    if(!file_exists($root))continue;
    if(is_link($root)||realpath($root)!==$root||!is_file($root.'/backend/tests/home_pipeline_profile.php'))throw new RuntimeException('Unexpected owned snapshot path');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry) {
        $path=$entry->getPathname();
        if(!str_starts_with($path,$root.'/'))throw new RuntimeException('Snapshot escape');
        if($entry->isLink()||$entry->isFile()){if(unlink($path))$files++;}else rmdir($path);
    }
    rmdir($root);
}
echo json_encode(['owned_keys_removed'=>$keys,'owned_files_removed'=>$files,'shared_flush'=>false,'sessions_deleted'=>false]).PHP_EOL;
