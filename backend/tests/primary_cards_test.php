<?php
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/config/config.php';require __DIR__.'/../app/services/CacheService.php';require __DIR__.'/../app/models/SanPham.php';
require '/var/www/frontend/views/helpers.php';
$cache=new CacheService('redis','redis://redis:6379/0','ss-final-primary-test:'.getmypid().':');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$model=new SanPham((new MongoDB\Client('mongodb://mongodb:27017'))->selectDatabase('skinsyntax'));
try {
 $full=$model->latest(24,true,true);$cards=$model->latest(24,true,true,true);
 if(count($full)!==24||count($cards)!==24)throw new RuntimeException('Candidate count changed');
 $render=require '/var/www/frontend/views/partials/home_product_card.php';
 foreach($full as $i=>$product) {
  ob_start();$render($product);$before=ob_get_clean();ob_start();$render($cards[$i]);$after=ob_get_clean();
  if($before!==$after)throw new RuntimeException('Rendered SKU/price/stock/gallery/card changed');
 }
 echo json_encode(['result'=>'PASS','same_rendered_cards'=>24,'full_payload_bytes'=>strlen(json_encode($full)),'primary_payload_bytes'=>strlen(json_encode($cards))]).PHP_EOL;
}finally{$cache->deleteByPattern('*');}
