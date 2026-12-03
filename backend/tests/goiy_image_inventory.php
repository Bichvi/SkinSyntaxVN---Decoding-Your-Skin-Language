<?php
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_WIRE_AUDIT')!=='1')exit(2);
require __DIR__.'/../app/config/db.php';
$sources=[];$nonStrings=[];
foreach(['link_hinh_anh','hinh_anh','image_url','image'] as $field){
 $string=['$eq'=>[['$type'=>'$'.$field],'string']];
 $sources[]=['$cond'=>[$string,'$'.$field,'']];$sources[]=' ';
 $nonStrings[]=['$cond'=>[['$eq'=>[['$type'=>'$'.$field],'array']],1,0]];
}
$pipeline=[['$project'=>['sources'=>['$concat'=>$sources],'arrays'=>['$add'=>$nonStrings]]],
 ['$project'=>['hosts'=>['$regexFindAll'=>['input'=>'$sources','regex'=>'https?://([^/\s|]+)']],'bytes'=>['$strLenBytes'=>'$sources'],'arrays'=>1]],
 ['$facet'=>['totals'=>[['$group'=>['_id'=>null,'products'=>['$sum'=>1],'stored_url_bytes'=>['$sum'=>'$bytes'],'array_fields_not_counted'=>['$sum'=>'$arrays']]]],
 'hosts'=>[['$unwind'=>'$hosts'],['$group'=>['_id'=>['$arrayElemAt'=>['$hosts.captures',0]],'url_entries'=>['$sum'=>1]]],['$sort'=>['url_entries'=>-1]]]]]];
$started=microtime(true);$data=$mongoClient->selectDatabase(MONGO_DB_NAME)->san_pham->aggregate($pipeline,['maxTimeMS'=>10000])->toArray()[0];
$hosts=[];foreach($data['hosts'] as $row)if(preg_match('/^[a-z0-9.-]+(?::\d+)?$/iD',(string)$row['_id']))$hosts[]=['host'=>$row['_id'],'url_entries'=>$row['url_entries']];
echo json_encode(['mode'=>DB_MODE,'ms'=>round((microtime(true)-$started)*1000,2),'totals'=>$data['totals'],'hosts'=>$hosts],JSON_PRETTY_PRINT).PHP_EOL;
