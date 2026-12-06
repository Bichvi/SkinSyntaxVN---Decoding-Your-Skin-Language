<?php
// Explicitly owned fixture DB on existing LOCAL Mongo. Never loads website .env.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/models/RewardCheckin.php';
$client=new MongoDB\Client('mongodb://mongodb:27017');
$name=$argv[2]??('skinsyntax_schema_test_'.bin2hex(random_bytes(5)));
if(!preg_match('/^skinsyntax_schema_test_[a-f0-9]{10}$/D',$name))throw new RuntimeException('Owned fixture required');
$db=$client->selectDatabase($name);
if(($argv[1]??'')==='--child') {
 $mode=$argv[3];
 if($mode==='checkin'){$ok=(new RewardCheckin($db))->insert('fixture',1,'2026-12-03',1,10);echo $ok?'1':'0';exit;}
 try{$db->customer_vouchers->insertOne(['campaign_id'=>'fixture','customer_id'=>'fixture','claim_seq'=>1,'watch_session_id'=>'same','voucher_code'=>'same']);echo '1';}
 catch(MongoDB\Driver\Exception\BulkWriteException $e){if($e->getCode()!==11000)throw $e;echo '0';}exit;
}
function commandSchema(array $args): array {
 $command=[PHP_BINARY,__DIR__.'/../bin/provision-mongodb.php','--uri=mongodb://mongodb:27017','--env=test',...$args];
 $proc=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);
 $body=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($proc);
 return [$status,json_decode($body,true),$error];
}
try {
 [$status,$plan]=commandSchema(['--database='.$name,'--dry-run']);
 if($status!==0||$plan['created']!==0||iterator_count($db->listCollections())!==0)throw new RuntimeException('Dry-run mutated schema');
 [$status]=commandSchema(['--database='.$name,'--apply','--confirm=wrong']);
 if($status!==2||iterator_count($db->listCollections())!==0)throw new RuntimeException('Confirmation gate failed');
 $db->chat_order_drafts->insertOne(['expires_at'=>new MongoDB\BSON\UTCDateTime(1)]);
 [$status,$ttlPlan]=commandSchema(['--database='.$name,'--dry-run']);
 if($status!==1||!array_filter($ttlPlan['plan'],fn($r)=>$r['state']==='ttl_expired_data_review')||$db->chat_order_drafts->countDocuments([])!==1)throw new RuntimeException('TTL data-loss preflight failed');
 $db->chat_order_drafts->deleteMany([]); // Only the owned canary above, before any TTL exists.
 [$status,$applied]=commandSchema(['--database='.$name,'--apply','--confirm=PROVISION_LOCAL_'.$name]);
 if($status!==0||$applied['created']!==66)throw new RuntimeException('Explicit fixture provisioning failed');
 [$status,$warm]=commandSchema(['--database='.$name,'--dry-run']);
 if($status!==0||count(array_filter($warm['plan'],fn($r)=>$r['state']!=='present')))throw new RuntimeException('Provisioned schema mismatch');
 foreach(['checkin','voucher'] as $mode) {
  $workers=[];
  for($i=0;$i<5;$i++){$p=proc_open([PHP_BINARY,__FILE__,'--child',$name,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$workers[]=[$p,$pipes];}
  $inserted=0;foreach($workers as [$p,$pipes]){$inserted+=(int)stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('Concurrent fixture failed');}
  if($inserted!==1)throw new RuntimeException('Unique constraint allowed concurrent duplicates');
 }
 // Legacy migration only in this disposable fixture; no business DB/index is touched.
 $db->customer_vouchers->deleteMany([]);
 $db->customer_vouchers->createIndex(['campaign_id'=>1,'customer_id'=>1],['unique'=>true]);
 $db->customer_vouchers->insertOne(['campaign_id'=>'legacy','customer_id'=>'legacy','watch_session_id'=>'legacy','voucher_code'=>'legacy']);
 [$status,$blocked]=commandSchema(['--database='.$name,'--dry-run']);
 if($status!==1||!array_filter($blocked['plan'],fn($r)=>$r['state']==='legacy_migration_required'))throw new RuntimeException('Provisioning overlooked the old constraint');
 [$status,$dry]=commandSchema(['--database='.$name,'--migration=customer-voucher-claim-seq','--dry-run']);
 if($status!==0||$dry['missing_claim_seq']!==1||$db->customer_vouchers->countDocuments(['claim_seq'=>['$exists'=>false]])!==1)throw new RuntimeException('Migration dry-run changed records');
 [$status]=commandSchema(['--database='.$name,'--migration=customer-voucher-claim-seq','--apply','--confirm=MIGRATE_LOCAL_'.$name,'--writers-stopped','--drop-legacy']);
 if($status!==0||$db->customer_vouchers->countDocuments(['claim_seq'=>1])!==1)throw new RuntimeException('Explicit fixture backfill failed');
 echo "PASS dry-run, confirmation, TTL data-loss gate, 66 indexes/options, 5-way checkin/voucher uniqueness, explicit owned legacy migration\n";
} finally {$client->dropDatabase($name);}
