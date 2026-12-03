<?php
// Local read-only counts only. No normalization/backfill or product modification.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/config/config.php';
require __DIR__.'/../app/services/CacheService.php';
require __DIR__.'/../app/models/SanPham.php';
$db=(new MongoDB\Client('mongodb://mongodb:27017'))->selectDatabase('skinsyntax');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,new CacheService('array',null,'ss-final-routine-inventory:'));
$model=new SanPham($db);
$available=(new ReflectionMethod(SanPham::class,'availableProductFilter'))->invoke($model);
$hello=$db->command(['hello'=>1])->toArray()[0];
$out=['local_replica_set'=>isset($hello['setName']),'total'=>$db->san_pham->countDocuments([]),'has_skin_keys'=>$db->san_pham->countDocuments(['loai_da_keys'=>['$exists'=>true]]),'steps'=>[]];
$steps=(new ReflectionClass(SanPham::class))->getConstant('ROUTINE_STEPS');
foreach($steps as $step=>[$label,$suffixes]) {
    $pattern='(^|\s)('.implode('|',array_map(static fn($s)=>preg_quote($s,'/'),$suffixes)).')$';
    $path=['danh_muc_day_du'=>new MongoDB\BSON\Regex($pattern)];
    $out['steps'][$step]=['category_matches'=>$db->san_pham->countDocuments($path),
        'available_category_matches'=>$db->san_pham->countDocuments(['$and'=>[$available,$path]]),
        'available_skin_matches'=>$db->san_pham->countDocuments(['$and'=>[$available,$path,['loai_da_keys'=>['$in'=>['da_dau','moi_loai_da']]]]])];
}
echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
