<?php
// Compare the former per-category read with the batch. Local data by default;
// --configured-read-only explicitly selects the running dev DB configuration.
// Neither mode writes database records or touches shared application caches.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/services/CacheService.php';
require_once __DIR__.'/../app/models/SanPham.php';
ProductQueryCache::setDirectory(sys_get_temp_dir().'/ss-card-batch-'.getmypid());
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,new CacheService('none','','ss-card-test:'));
$configured=in_array('--configured-read-only',$argv,true);
if($configured){require __DIR__.'/../app/config/db.php';$db=$pdo;}
else $db=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');
$model=new SanPham($db);
$tree=$model->menuTree();$hierarchy=$model->getCanonicalCategoryHierarchy();
$filter=(new ReflectionMethod(SanPham::class,'availableProductFilter'))->invoke($model);
$normalize=new ReflectionMethod(SanPham::class,'normalizeProductRecord');
// Warm the same lookup maps/connection for both algorithms before timing.
$warmup=$db->san_pham->findOne([],['projection'=>['ma_thuong_hieu'=>1,'ma_danh_muc'=>1,'ma_xuat_xu'=>1]]);
if($warmup)$normalize->invoke($model,$warmup);
$before=[];$finds=0;$start=microtime(true);
foreach($tree as $root){foreach((array)($root['groups']??[]) as $group){
    $id=(int)($group['id']??0);$name=trim((string)($group['name']??''));
    if($id<=0||$name==='')continue;
    $leaves=array_values(array_unique(array_map('intval',(array)($hierarchy['leaf_ids_by_node'][$id]??[$id]))));
    if(!$leaves)continue;
    $finds++;
    foreach($db->san_pham->find(['$and'=>[$filter,['ma_danh_muc'=>['$in'=>$leaves]]]],
        ['sort'=>['so_luong_da_ban'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1],'limit'=>12,'projection'=>SanPham::CARD_PROJECTION]) as $doc){
        $product=$normalize->invoke($model,$doc);
        if(!$model->isProductAvailable($product))continue;
        $before[]=['id'=>$id,'name'=>$name,'count'=>max(0,(int)($group['recursive_count']??$group['direct_count']??0)),'product'=>$product];break;
    }
    if(count($before)>=12)break 2;
}}
$beforeMs=(microtime(true)-$start)*1000;
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public int $aggregates=0;public int $finds=0;
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event):void {
        $command=$event->getCommand();$name=$event->getCommandName();
        if(($command->$name??null)==='san_pham'){
            if($name==='aggregate')$this->aggregates++;
            if($name==='find')$this->finds++;
        }
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event):void {}
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event):void {}
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
$start=microtime(true);$after=$model->homepageCategoryCards(12);$afterMs=(microtime(true)-$start)*1000;
if(!$before || $after!=$before)throw new RuntimeException('Category names/order/count/selected products changed');
if($monitor->finds!==1 || $monitor->aggregates!==1)throw new RuntimeException('Expected one candidate batch and one selected-card hydration');
echo 'PASS batch preserves every category and representative product'.PHP_EOL;
echo 'PASS replaces per-category finds with two bounded reads'.PHP_EOL;
echo json_encode(['cards'=>count($after),'before_find'=>$finds,'after_aggregate'=>$monitor->aggregates,'after_find'=>$monitor->finds,'before_ms'=>round($beforeMs,2),'after_ms'=>round($afterMs,2)]).PHP_EOL;
