<?php
// Explicit sequential read-only wire benchmark through the existing dev connection.
if (PHP_SAPI!=='cli'||getenv('SS_GOIY_WIRE_AUDIT')!=='1') exit(2);
require __DIR__.'/../app/config/db.php';
require __DIR__.'/../app/models/SanPham.php';
$model=new SanPham($pdo);
$filter=$model->buildProductFilters([]);
$options=['sort'=>['so_luong_da_ban'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1], 'limit'=>24, 'projection'=>['mo_ta'=>0,'thanh_phan_full'=>0,'hdsd'=>0]];
$clients=[];
foreach (['none'=>'','zstd'=>'zstd','zlib'=>'zlib'] as $name=>$compression) {
 $clients[$name]=(new MongoDB\Client(MONGO_URI,['compressors'=>$compression,'serverSelectionTimeoutMS'=>3000,'connectTimeoutMS'=>3000]))->selectDatabase(MONGO_DB_NAME);
}
$rows=[];
for($round=0;$round<5;$round++) foreach($round%2?array_reverse(array_keys($clients)):array_keys($clients) as $name) {
 $start=microtime(true);$docs=$clients[$name]->san_pham->find($filter,$options)->toArray();
 $json=json_encode($docs);
 $rows[]=['round'=>$round,'compression'=>$name,'ms'=>round((microtime(true)-$start)*1000,3),'records'=>count($docs),'decoded_bytes'=>strlen($json),'result_hash'=>hash('sha256',$json)];
}
if(count(array_unique(array_column($rows,'result_hash')))!==1)throw new RuntimeException('Catalog changed during wire comparison');
echo json_encode($rows,JSON_PRETTY_PRINT).PHP_EOL;
