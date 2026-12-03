<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/config/db.php';
require_once __DIR__.'/../app/models/SanPham.php';
$result=[];
foreach(['none'=>'','zstd'=>'zstd','zlib'=>'zlib'] as $mode=>$compressors){
    $options=array_replace($uriOptions,['compressors'=>$compressors,'zlibCompressionLevel'=>1]);
    $connection=new MongoDB\Client($mongoUri,$options);
    $collection=$connection->selectDatabase($mongoDbName)->selectCollection('san_pham');
    // Warm connection before timings; read identical public card candidates.
    $collection->findOne(['ma_san_pham'=>6376],['projection'=>['ma_san_pham'=>1]]);
    $times=[];$bytes=0;
    for($i=0;$i<3;$i++){
        $start=microtime(true);
        $rows=$collection->find(['trang_thai'=>['$nin'=>['inactive','hidden','tam_an','taman','disabled','off','0']]],
            ['sort'=>['so_luong_da_ban'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1],'limit'=>24,'projection'=>SanPham::CARD_PROJECTION])->toArray();
        $times[]=round((microtime(true)-$start)*1000,2);$bytes=strlen(json_encode($rows));
    }
    $result[$mode]=['ms'=>$times,'json_bytes'=>$bytes,'count'=>count($rows)];
}
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
