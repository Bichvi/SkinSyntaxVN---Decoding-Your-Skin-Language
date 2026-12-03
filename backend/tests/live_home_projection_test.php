<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/models/PhienLive.php';
if(in_array('--configured-read-only',$argv,true)){require __DIR__.'/../app/config/db.php';$connection=$pdo;$rawDatabase=$db;}
else {$connection=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');$rawDatabase=$connection;}
$rawDatabase->command(['ping'=>1]); // Exclude connection startup from both timings.
$model=new PhienLive($connection);
$start=microtime(true);$full=$model->findHomepageLive();$fullMs=(microtime(true)-$start)*1000;
$start=microtime(true);$slim=$model->findHomepageLiveForDisplay();$slimMs=(microtime(true)-$start)*1000;
if(($full===null)!==($slim===null))throw new RuntimeException('Live selection changed');
foreach(['id','status','quyen_xem','tieu_de','streamer','ma_san_pham_ghim','danh_sach_deal','gia_uu_dai_live','thumbnail','tom_tat_phien_live'] as $field){
 if(json_encode($full[$field]??null)!==json_encode($slim[$field]??null))throw new RuntimeException('Public banner field changed: '.$field);
}
echo 'PASS projected live banner preserves selection and public display data'.PHP_EOL;
echo json_encode(['full_ms'=>round($fullMs,2),'projected_ms'=>round($slimMs,2),'has_banner'=>$slim!==null]).PHP_EOL;
