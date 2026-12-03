<?php
// Explicit local-only index application. No project config/Atlas credentials are loaded.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$indexes=[
    ['collection'=>'danh_gia_san_pham','keys'=>['legacy_ma_danh_gia'=>1],
        'options'=>['name'=>'ss_review_legacy_lookup_v1','sparse'=>true]],
    ['collection'=>'phien_live','keys'=>['created_at'=>-1,'khung_gio_bat_dau'=>-1],
        'options'=>['name'=>'ss_home_live_order_v1']],
];
if(!in_array('--apply-local',$argv,true)){echo json_encode($indexes,JSON_PRETTY_PRINT).PHP_EOL;exit;}
if(getenv('ALLOW_LOCAL_INDEX_DDL')!=='1')throw new RuntimeException('Explicit local index opt-in required');
require __DIR__.'/../vendor/autoload.php';
$database=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');
foreach($indexes as $index){
    $database->selectCollection($index['collection'])->createIndex($index['keys'],$index['options']);
    echo 'PASS local index '.$index['options']['name'].PHP_EOL;
}
