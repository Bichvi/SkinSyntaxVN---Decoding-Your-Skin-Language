<?php
// CLI read-only audit: no writes, migrations, raw documents or query values in output.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/config/db.php';
$queries = [
    'product_id' => ['find'=>'san_pham','filter'=>['ma_san_pham'=>6376],'limit'=>1],
    'visible_cards' => ['find'=>'san_pham','filter'=>['ma_san_pham'=>['$in'=>[6376,6377]],'trang_thai'=>['$nin'=>['inactive','hidden','tam_an','taman','disabled','off','0']]],'projection'=>['ma_san_pham'=>1]],
    'latest_cards' => ['find'=>'san_pham','filter'=>['trang_thai'=>['$nin'=>['inactive','hidden','tam_an','taman','disabled','off','0']]],'sort'=>['ma_san_pham'=>-1],'limit'=>24,'projection'=>['ma_san_pham'=>1]],
    'popular_cards' => ['find'=>'san_pham','filter'=>['trang_thai'=>['$nin'=>['inactive','hidden','tam_an','taman','disabled','off','0']]],'sort'=>['so_luong_da_ban'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1],'limit'=>24,'projection'=>['ma_san_pham'=>1]],
    'product_reviews' => ['find'=>'danh_gia','filter'=>['ma_san_pham'=>['$in'=>[6376,'6376']]],'limit'=>10],
    'legacy_review_lookup' => ['find'=>'danh_gia_san_pham','filter'=>['legacy_ma_danh_gia'=>['$in'=>[1,2,3]]],'projection'=>['legacy_ma_danh_gia'=>1]],
    'home_live_order' => ['find'=>'phien_live','filter'=>['quyen_xem'=>['$ne'=>'private']],'sort'=>['created_at'=>-1,'khung_gio_bat_dau'=>-1],'limit'=>10],
];
$report=['indexes'=>[],'queries'=>[]];
foreach (['san_pham','danh_gia','danh_gia_san_pham','phien_live','danh_muc'] as $collection) {
    foreach ($db->selectCollection($collection)->listIndexes() as $index) {
        $report['indexes'][$collection][]=['name'=>$index->getName(),'key'=>$index->getKey(),'unique'=>$index->isUnique()];
    }
}
foreach ($queries as $name=>$command) {
    $start=microtime(true);
    try {
        $row=(array)$db->command(['explain'=>$command,'verbosity'=>'executionStats','maxTimeMS'=>10000])->toArray()[0];
        $stats=(array)($row['executionStats']??[]);
        $report['queries'][$name]=['elapsed_ms'=>round((microtime(true)-$start)*1000,2),
            'execution_ms'=>$stats['executionTimeMillis']??null,'returned'=>$stats['nReturned']??null,
            'docs_examined'=>$stats['totalDocsExamined']??null,'keys_examined'=>$stats['totalKeysExamined']??null];
    } catch(Throwable $error) { $report['queries'][$name]=['error'=>get_class($error)]; }
}
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
