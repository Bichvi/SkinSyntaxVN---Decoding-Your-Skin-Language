<?php
// Synthetic records and isolated Redis keys only. Never connects to MongoDB.
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/services/CacheService.php';
require_once __DIR__ . '/../app/models/SanPham.php';
final class DisplayModelFixture extends SanPham {
    public bool $forbid = false;
    public array $row = ['ma_san_pham'=>6376,'gia_ban'=>100,'so_luong_ton_kho'=>10,'trang_thai'=>'active'];
    public function find($id, bool $onlyVisibleOnWebsite=false) {
        if ($this->forbid) throw new RuntimeException('Authoritative DB read');
        return $this->row['trang_thai']==='hidden' && $onlyVisibleOnWebsite ? false : $this->row;
    }
}
$url = getenv('REDIS_PERF_TEST_URL') ?: 'redis://redis:6379/0';
$prefix = $argv[2] ?? ('ssperf-tests:' . getmypid() . ':');
if (!str_starts_with($prefix, 'ssperf-tests:')) throw new RuntimeException('Isolated test prefix required');
$cache = new CacheService('redis', $url, $prefix);
$redis = new Predis\Client($url);
if (($argv[1] ?? '') === '--child') {
    $result = $cache->rememberPublicData('catalog:stampede', 30, 30, static function () use ($redis,$prefix): array {
        $redis->incr($prefix . 'producer-count');
        usleep(400000);
        return ['sku'=>6376];
    });
    exit($result['sku'] === 6376 ? 0 : 1);
}
$pass = 0;
$check = static function (string $name, bool $ok) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    echo 'PASS ' . $name . PHP_EOL;
    $pass++;
};
try {
    $check('Redis connection succeeds', $cache->ping());
    $reads = 0;
    $load = static function () use (&$reads): array { $reads++; return ['sku'=>6376,'price'=>100]; };
    $cache->rememberPublicData('catalog:sample',30,30,$load);
    $cache->clearL1();
    $check('Redis HIT does not invoke producer', $cache->rememberPublicData('catalog:sample',30,30,$load)['price'] === 100 && $reads === 1);
    $cache->set('catalog:sample',['items'=>['price'=>100],'__fresh_until'=>time()-1],60);
    $cache->clearL1();
    $started=microtime(true);
    $result=$cache->rememberPublicData('catalog:sample',30,30,static function () use (&$reads): array {
        $reads++; usleep(200000); return ['price'=>200];
    });
    $check('stale is returned before slow refresh runs', $result['price']===100 && $reads===1 && microtime(true)-$started<0.15);
    AfterResponse::run();
    $cache->clearL1();
    $check('background refresh replaces stale value', $cache->get('catalog:sample')['items']['price']===200 && $reads===2);
    $cache->set('catalog:invalidated',['items'=>['price'=>1],'__fresh_until'=>time()-1],60);
    $cache->clearL1();
    $cache->rememberPublicData('catalog:invalidated',30,30,static fn()=>['price'=>2]);
    $cache->delete('catalog:invalidated');
    AfterResponse::run();
    $cache->clearL1();
    $check('admin invalidation cannot be undone by a queued refresh', $cache->get('catalog:invalidated')===null);
    $children=[];
    for($i=0;$i<5;$i++) {
        $process=proc_open([PHP_BINARY,__FILE__,'--child',$prefix],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $children[]=[$process,$pipes];
    }
    foreach($children as [$process,$pipes]) {
        fclose($pipes[0]); stream_get_contents($pipes[1]); fclose($pipes[1]);
        $error=stream_get_contents($pipes[2]); fclose($pipes[2]);
        $check('concurrent client completes',proc_close($process)===0 && $error==='');
    }
    $check('five simultaneous cold requests build once', (int)$redis->get($prefix.'producer-count')===1);
    (new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
    // Model invalidation must stay inside the isolated cache namespace and
    // must not increment the generation of the running development catalog.
    RedisLite::setShared(null);
    ProductQueryCache::setDirectory(sys_get_temp_dir() . '/ssperf-invalidation-' . getmypid());
    $model=new DisplayModelFixture(null);
    $display=$model->findForDisplay('6376');
    $model->forbid=true;
    $cache->clearL1();
    $check('warm display is served while DB reads are forbidden', $model->findForDisplay('6376')['gia_ban']===100);
    $freshThrew=false;
    try { $model->findById('6376',true); } catch(Throwable $e) {$freshThrew=true;}
    $check('checkout read still reaches authoritative DB', $freshThrew);
    $model->forbid=false;
    $model->row['gia_ban']=250;
    $model->row['so_luong_ton_kho']=1;
    $fresh=$model->findById('6376',true);
    $check('fresh price and stock override the display snapshot', $fresh['gia_ban']===250 && $fresh['so_luong_ton_kho']===1);
    $cache->set('home:fixture',['public'=>1],60);
    $cache->set('home:composite_primary:v1',['public'=>1],60);
    $cache->set('menu:fixture',['public'=>1],60);
    SanPham::invalidateProductCache('6376');
    $check('catalog invalidation refreshes display', $model->findForDisplay('6376')['gia_ban']===250);
    $check('model invalidation clears homepage and menu snapshots', $cache->get('home:fixture')===null && $cache->get('menu:fixture')===null);
    $check('model invalidation also clears the progressive primary snapshot', $cache->get('home:composite_primary:v1')===null);
    $model->row['trang_thai']='hidden';
    SanPham::invalidateProductCache('6376');
    $check('hidden product disappears after invalidation', $model->findForDisplay('6376')===false);
    echo json_encode(['pass'=>$pass,'metrics'=>$cache->getMetrics()]) . PHP_EOL;
} finally {
    foreach($redis->keys($prefix.'*') as $key) { if(str_starts_with($key,$prefix)) $redis->del([$key]); }
}
