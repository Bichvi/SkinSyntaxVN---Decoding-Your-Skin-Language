<?php
// No MongoDB connection: count producers to detect duplicate and conflated keys.
if (PHP_SAPI !== 'cli') exit(2);
putenv('CACHE_DRIVER=none');
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/models/SanPham.php';
class FacetCursorFixture {
    public int $aggregates=0;
    public function find(...$args): ArrayIterator { return new ArrayIterator([]); }
    public function aggregate(...$args): ArrayIterator {
        $this->aggregates++;
        return new ArrayIterator([[]]);
    }
}
$collection=new FacetCursorFixture();
$db=(object)['san_pham'=>$collection,'danh_muc'=>$collection,'thuong_hieu'=>$collection];
$dir=sys_get_temp_dir().'/ss-facet-key-'.bin2hex(random_bytes(6));
ProductQueryCache::setDirectory($dir);
$model=new SanPham($db);
$check=static function(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('FAIL '.$name);
    echo 'PASS '.$name.PHP_EOL;
};
try {
    $plain=$model->catalogFacets('','','',[]);
    $defaults=['brand'=>'','price_min'=>'','price_max'=>'','skin'=>'','min_rating'=>0,'on_sale'=>false,'in_stock'=>false];
    $check($model->catalogFacets('','','',$defaults)===$plain && $collection->aggregates===1, 'empty form and header reuse one producer');
    $model->catalogFacets('','','',$defaults + ['brands'=>[], 'categories'=>[], 'skins'=>[]]);
    $check($collection->aggregates===1, 'empty plural listing controls reuse the header producer');
    $model->catalogFacets('','','',['price_min'=>'0']);
    $check($collection->aggregates===2, 'zero price remains a real constraint');
    $model->catalogFacets('','','',['in_stock'=>true]);
    $check($collection->aggregates===3, 'stock filter keeps a separate key');
    $model->catalogFacets('','','',array_reverse($defaults,true));
    $check($collection->aggregates===3, 'control order does not duplicate an unfiltered entry');
    $model->catalogFacets('serum','','',[]);
    $check($collection->aggregates===4, 'keyword keeps a separate key');
} finally {
    foreach(glob($dir.'/*.cache')?:[] as $file) unlink($file);
    if(is_dir($dir)) rmdir($dir);
}
