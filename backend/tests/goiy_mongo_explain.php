<?php
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_WIRE_AUDIT')!=='1')exit(2);
require __DIR__.'/../app/config/db.php';
require __DIR__.'/../app/models/SanPham.php';
$model=new SanPham($pdo);$db=$mongoClient->selectDatabase(MONGO_DB_NAME);
$rows=[];
foreach(['best_seller'=>['so_luong_da_ban'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1], 'top_rated'=>['diem_danh_gia'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1], 'detail'=>null] as $name=>$sort){
 $command=['find'=>'san_pham','filter'=>$name==='detail'?$model->buildProductIdQuery('506'):$model->buildProductFilters([]),'limit'=>$name==='detail'?1:24];
 if($sort)$command['sort']=$sort;
 $start=microtime(true);$result=(array)$db->command(['explain'=>$command,'verbosity'=>'executionStats','maxTimeMS'=>10000])->toArray()[0];
 $stats=(array)($result['executionStats']??[]);$plan=(array)($result['queryPlanner']??[]);
 $stages=[];$walk=function($v)use(&$walk,&$stages){foreach((array)$v as $k=>$x){if($k==='stage')$stages[]=$x;if(is_array($x)||is_object($x))$walk($x);}};$walk($plan['winningPlan']??[]);
 $rows[]=['name'=>$name,'wall_ms'=>round((microtime(true)-$start)*1000,3),'server_ms'=>$stats['executionTimeMillis']??null,'returned'=>$stats['nReturned']??null,'docs_examined'=>$stats['totalDocsExamined']??null,'keys_examined'=>$stats['totalKeysExamined']??null,'stages'=>$stages];
}
$indexes=[];foreach($db->san_pham->listIndexes() as $index)$indexes[]=['name'=>$index->getName(),'keys'=>$index->getKey()];
echo json_encode(['mode'=>DB_MODE,'queries'=>$rows,'indexes'=>$indexes],JSON_PRETTY_PRINT).PHP_EOL;
