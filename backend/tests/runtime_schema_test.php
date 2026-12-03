<?php
// Constructors/read helpers with a fake DB: any schema/backfill call is a failure.
require __DIR__.'/../vendor/autoload.php';
foreach(['CustomerVoucher','VideoWatchSession','RewardLedger','RewardCheckin','VideoWatchDaily','ProductVideo','VideoRewardCampaign','ProductFavorite','InventoryBatch','PhienLive','ContentArticle','ContentCategory','ContentRevision'] as $class)require_once __DIR__.'/../app/models/'.$class.'.php';
require_once __DIR__.'/../app/services/ChatDraftService.php';
final class SchemaTrap {
 public int $reads=0;
 public function __get($name){return $this;}
 public function __call($method,$args){
  if(in_array($method,['createIndex','createIndexes','dropIndex','dropIndexes','updateMany','command'],true))throw new RuntimeException('Runtime schema/migration attempted: '.$method);
  $this->reads++;
  return match($method){'find'=>new ArrayIterator([]),'findOne'=>null,'countDocuments'=>0,default=>throw new RuntimeException('Unexpected operation '.$method)};
 }
}
$db=new SchemaTrap();$n=0;
foreach(['CustomerVoucher','VideoWatchSession','RewardLedger','RewardCheckin','VideoWatchDaily','ProductVideo','VideoRewardCampaign','ProductFavorite','InventoryBatch','PhienLive','ContentArticle','ContentCategory','ContentRevision'] as $class){$model=new $class($db);if(method_exists($model,'ensureIndexes'))$model->ensureIndexes();$n++;}
if($db->reads!==0)throw new RuntimeException('Constructor queried the database');
(new ProductFavorite($db))->idsForAccount('fixture');
(new MongoChatDraftStore($db))->countOpen('fixture',0);
if($db->reads!==2)throw new RuntimeException('Read helpers did not run');
echo "PASS $n constructors and 2 read helpers perform no DDL/backfill\n";
