<?php
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/MongoReadOnlyProfile.php';
$client=new MongoDB\Client('mongodb://skinsyntax-mongo:27017');
$name='skinsyntax_readonly_facade_'.bin2hex(random_bytes(6));$native=$client->selectDatabase($name);
$safe=new MongoDatabaseCompat($native);$blocked=0;
try {
 foreach([
  fn()=> $safe->canary->insertOne(['owned_probe'=>true]),
  fn()=> $safe->raw()->canary->createIndex(['owned_probe'=>1]),
  fn()=> $safe->raw()->command(['insert'=>'canary','documents'=>[['owned_probe'=>true]]]),
  fn()=> $safe->selectCollection('canary')->aggregate([['$facet'=>['x'=>[['$merge'=>'other']]]]]),
  fn()=> $safe->raw()->getManager(),
  fn()=> $safe->raw()->withOptions([])->canary->updateOne([],['$set'=>['owned_probe'=>true]]),
  fn()=> $safe->raw()->command(['explain'=>['delete'=>'canary','deletes'=>[]]]),
 ] as $operation) {try{$operation();}catch(RuntimeException $e){$blocked++;}}
 $collections=iterator_to_array($native->listCollectionNames());
 if($blocked!==7||$collections)throw new RuntimeException('Read-only boundary failed');
 echo "PASS 7 collection/raw/command/nested-pipeline/manager/options/explain escapes blocked; no collection created\n";
} finally {$client->dropDatabase($name);}
