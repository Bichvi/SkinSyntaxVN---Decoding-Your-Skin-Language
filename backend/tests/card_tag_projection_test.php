<?php
// Local fixture DB only, no writes or shared cache keys.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/services/CacheService.php';
require __DIR__.'/../app/models/SanPham.php';
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,new CacheService('none','','ssperf-tag-test:'));
ProductQueryCache::setDirectory(sys_get_temp_dir().'/ss-tag-test-'.getmypid());
$db=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');$model=new SanPham($db);
$ids=[];foreach($db->san_pham->find([],['limit'=>8,'projection'=>['ma_san_pham'=>1]]) as $row)$ids[]=(string)$row['ma_san_pham'];
$expected=[];
foreach($model->findVisibleByIds($ids) as $row){foreach(['cong_dung_keys','loai_da_keys','van_de_da_keys'] as $field){$value=$row[$field]??[];$expected[(string)$row['ma_san_pham']][$field]=is_iterable($value)?array_values(is_array($value)?$value:iterator_to_array($value)):[];}}
$actual=$model->findCardTagsForDisplay($ids);
if(!$expected||$actual!=$expected)throw new RuntimeException('Card tag semantics changed');
echo 'PASS tag-only projection preserves every displayed label'.PHP_EOL;
if($model->findCardTagsForDisplay([])!==[])throw new RuntimeException('Empty IDs must not read the catalog');
echo 'PASS empty tag request returns immediately'.PHP_EOL;
