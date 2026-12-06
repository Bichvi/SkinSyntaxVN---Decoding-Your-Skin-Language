<?php
// No MongoDB server needed: forbidden operations must throw before any I/O.
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/MongoReadOnlyProfile.php';
$native=(new MongoDB\Client('mongodb://127.0.0.1:1', ['connectTimeoutMS'=>10]))->selectDatabase('profile_boundary_fixture');
$db=new MongoDatabaseCompat($native);$collection=$db->canary;$blocked=0;
$operations=[
 fn()=> $collection->insertOne([]), fn()=> $collection->updateOne([],[]),
 fn()=> $collection->deleteMany([]), fn()=> $collection->bulkWrite([]),
 fn()=> $collection->findOneAndUpdate([],[]), fn()=> $collection->drop(),
 fn()=> $collection->createIndex([]), fn()=> $collection->createSearchIndex([]),
 fn()=> $collection->mapReduce(null,null,null), fn()=> $collection->watch(),
 fn()=> $collection->getManager(), fn()=> $collection->withOptions([])->insertOne([]),
 fn()=> $db->raw()->getManager(), fn()=> $db->raw()->createCollection('canary'),
 fn()=> $db->raw()->selectGridFSBucket(), fn()=> $db->raw()->withOptions([])->canary->updateOne([],[]),
 fn()=> $db->raw()->command(['insert'=>'canary','documents'=>[[]]]),
 fn()=> $db->raw()->command(['explain'=>['delete'=>'canary']]),
 fn()=> $collection->aggregate([['$facet'=>['branch'=>[['$merge'=>'other']]]]]),
 fn()=> $db->raw()->aggregate([['$out'=>'other']]),
 fn()=> $db->command(['aggregate'=>'canary','pipeline'=>[['$merge'=>'other']]]),
 fn()=> $collection->aggregate(new stdClass()),
];
foreach($operations as $operation){try{$operation();}catch(RuntimeException $e){$blocked++;}}
if($blocked!==count($operations))throw new RuntimeException('Mutation/driver escape reached native implementation');
foreach([$collection->__debugInfo(),$db->raw()->__debugInfo()] as $info)foreach($info as $value)if(is_object($value))throw new RuntimeException('Debug metadata exposed a driver handle');
echo 'PASS '.count($operations).' forbidden collection/database/pipeline/driver escapes blocked before network I/O'.PHP_EOL;
