<?php
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/services/CacheService.php';
require_once __DIR__.'/../app/models/SanPham.php';
final class DiscoveryCacheFixture extends SanPham {
    public int $reads=0;
    public bool $forbid=false;
    public function searchProducts(array $filters,string $sort='popular',int $page=1,int $limit=24):array {
        if($this->forbid)throw new RuntimeException('DB invoked on HIT');
        $this->reads++;
        return ['items'=>[['ma_san_pham'=>1,'gia_ban'=>100,'filter'=>$filters,'limit'=>$limit]]];
    }
}
$prefix='ssperf-discovery:'.getmypid().':';
$cache=new CacheService('redis','redis://redis:6379/0',$prefix);
if(!$cache->ping())throw new RuntimeException('Existing local Redis required');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$model=new DiscoveryCacheFixture(null);
$check=static function(string $name,bool $ok):void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
try {
    $first=$model->publicRecommendationDiscovery(['q'=>'fixture'],16);
    $model->forbid=true;$cache->clearL1();
    $check('Redis HIT avoids search and count', $model->publicRecommendationDiscovery(['q'=>'fixture'],16)===$first && $model->reads===1);
    $model->forbid=false;
    $model->publicRecommendationDiscovery(['q'=>'other'],16);
    $model->publicRecommendationDiscovery(['q'=>'fixture'],24);
    $check('query and limit have separate keys',$model->reads===3);
    $cache->deleteByPattern('catalog:*');
    $model->publicRecommendationDiscovery(['q'=>'fixture'],16);
    $check('catalog invalidation rebuilds the public candidate pool',$model->reads===4);
} finally {$cache->deleteByPattern('*');}
