<?php
// Local snapshot only; compare entire normalized records, including price/stock/order.
if (PHP_SAPI !== 'cli' || getenv('SS_GOIY_FIXTURE') !== '1') exit(2);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/config/config.php';
require __DIR__.'/../app/services/CacheService.php';
require __DIR__.'/../app/models/SanPham.php';
$db=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');
$prefix='ss-goiy-equivalence:'.bin2hex(random_bytes(4)).':';
$cache=new CacheService(prefix:$prefix);
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$model=new SanPham($db); $results=[];
try {
 foreach ([[[],null],[[], 'price_asc'],[['q'=>'serum'],null],[['category'=>'Sữa rửa mặt'],null],[['sort'=>'rating'],null]] as [$filter,$sort]) {
  $cache->deleteByPattern('*');
  $start=microtime(true);
  $old=['best_seller'=>$model->getBestSellerProducts($filter,6,$sort),'top_rated'=>$model->getTopRatedProducts($filter,6,$sort),'discount'=>$model->getDiscountProducts($filter,6,$sort),'most_viewed'=>$model->getMostViewedProducts($filter,6,$sort),'new'=>$model->getNewProducts($filter,6,$sort)];
  $oldMs=(microtime(true)-$start)*1000;
  $cache->deleteByPattern('*');$start=microtime(true);
  $new=$model->publicRecommendationSections(6,$filter,$sort);$newMs=(microtime(true)-$start)*1000;
  $same=json_encode($old)===json_encode($new);
  $results[]=['same_records_and_order'=>$same,'before_ms'=>round($oldMs,2),'after_ms'=>round($newMs,2),'sizes'=>array_map('count',$new)];
  if (!$same) throw new RuntimeException('Recommendation output changed');
 }
 // A separate temporary collection covers cases absent from the local catalog.
 $fixtureName='skinsyntax_goiy_catalog_fixture_'.bin2hex(random_bytes(6));
 $client=new MongoDB\Client('mongodb://skinsyntax-mongo:27017');$fixture=$client->selectDatabase($fixtureName);
 try {
  $fixture->san_pham->insertMany([
   ['ma_san_pham'=>1,'ten_san_pham'=>'Sold out fixture','so_luong_da_ban'=>999999,'so_luong_ton_kho'=>0,'trang_thai'=>'active'],
   ['ma_san_pham'=>2,'ten_san_pham'=>'Variant fixture 50ml','product_group'=>'same','so_luong_da_ban'=>100,'gia_ban'=>50000],
   ['ma_san_pham'=>3,'ten_san_pham'=>'Variant fixture 100ml','product_group'=>'same','so_luong_da_ban'=>99,'gia_ban'=>90000],
   ['ma_san_pham'=>4,'ten_san_pham'=>'Hidden fixture','trang_thai'=>'hidden','so_luong_da_ban'=>9999999],
  ]);
  $cache->deleteByPattern('*');SanPham::clearLookupCache();$model=new SanPham($fixture);
  $old=$model->getBestSellerProducts([],6);$new=$model->publicRecommendationSections()['best_seller'];
  if(json_encode($old)!==json_encode($new)||count($new)!==2||$new[0]['ma_san_pham']!==1||$new[0]['is_available']!==false)throw new RuntimeException('Stock/visibility/variant contract changed');
  $results[]=['sold_out_visible_and_disabled'=>true,'hidden_excluded'=>true,'variants_deduplicated'=>true];
 } finally { $client->dropDatabase($fixtureName); }
 echo json_encode($results,JSON_PRETTY_PRINT).PHP_EOL;
} finally { $cache->deleteByPattern('*'); }
