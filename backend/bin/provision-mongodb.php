<?php
declare(strict_types=1);
// No config.php/.env/bootstrap: never inherit the website's Atlas credentials.
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/services/MongoSchemaPlan.php';
$args=getopt('',['uri:','database:','env:','dry-run','apply','confirm:','migration:','writers-stopped','drop-legacy']);
try {
    $uri=(string)($args['uri']??'');$name=(string)($args['database']??'');$env=(string)($args['env']??'');
    MongoSchemaPlan::localTarget($uri,$name,$env);
    $apply=isset($args['apply']);
    if($apply&&isset($args['dry-run']))throw new RuntimeException('Choose dry-run or apply');
    $migration=$args['migration']??null;
    if($migration!==null&&$migration!=='customer-voucher-claim-seq')throw new RuntimeException('Unknown migration');
    $token=($migration?'MIGRATE_LOCAL_':'PROVISION_LOCAL_').$name;
    if($apply&&($args['confirm']??'')!==$token)throw new RuntimeException('Apply requires exact --confirm='.$token);
    if($apply&&$migration&&!isset($args['writers-stopped']))throw new RuntimeException('Migration requires --writers-stopped acknowledgement');
    $db=(new MongoDB\Client($uri,['serverSelectionTimeoutMS'=>2000,'connectTimeoutMS'=>2000],['typeMap'=>['root'=>'array','document'=>'array','array'=>'array']]))->selectDatabase($name);
    if($migration) {
        $col=$db->customer_vouchers;$legacy=null;
        $replacement=['keys'=>['campaign_id'=>1,'customer_id'=>1,'claim_seq'=>1],'options'=>['unique'=>true]];
        try {foreach($col->listIndexes() as $idx){
            $metadata=(array)$idx->__debugInfo();
            if($idx->getName()==='campaign_id_1_customer_id_1')$legacy=$metadata;
            if(((array)$metadata['key']===$replacement['keys']||$idx->getName()==='campaign_id_1_customer_id_1_claim_seq_1')&&!MongoSchemaPlan::equivalent($metadata,$replacement))throw new RuntimeException('Replacement index options conflict; no backfill performed');
        }}
        catch(MongoDB\Driver\Exception\CommandException $e){if($e->getCode()!==26)throw $e;}
        $oldSpec=['keys'=>['campaign_id'=>1,'customer_id'=>1],'options'=>['unique'=>true]];
        if($legacy&&!MongoSchemaPlan::equivalent($legacy,$oldSpec))throw new RuntimeException('Legacy index options conflict; manual review required');
        $seq=['$cond'=>[['$eq'=>[['$type'=>'$claim_seq'],'missing']],1,'$claim_seq']];
        $duplicates=$col->aggregate([['$group'=>['_id'=>['campaign'=>'$campaign_id','customer'=>'$customer_id','seq'=>$seq],'n'=>['$sum'=>1]]],['$match'=>['n'=>['$gt'=>1]]],['$limit'=>1]])->toArray();
        if($duplicates)throw new RuntimeException('Proposed claim_seq backfill would collide; no changes performed');
        $missing=$col->countDocuments(['claim_seq'=>['$exists'=>false]]);
        if($apply&&$legacy&&!isset($args['drop-legacy']))throw new RuntimeException('Legacy index remains; review dry-run then explicitly supply --drop-legacy');
        $modified=0;$dropped=false;
        if($apply) {
            $modified=$col->updateMany(['claim_seq'=>['$exists'=>false]],['$set'=>['claim_seq'=>1]])->getModifiedCount();
            // Establish the replacement constraint BEFORE removing the old one.
            $col->createIndex(['campaign_id'=>1,'customer_id'=>1,'claim_seq'=>1],['unique'=>true]);
            if($legacy&&isset($args['drop-legacy'])){$col->dropIndex('campaign_id_1_customer_id_1');$dropped=true;}
        }
        echo json_encode(['mode'=>$apply?'apply':'dry-run','environment'=>$env,'database'=>$name,'migration'=>$migration,'missing_claim_seq'=>$missing,'legacy_index_present'=>$legacy!==null,'modified'=>$modified,'legacy_dropped'=>$dropped]).PHP_EOL;
    } else {
        $plan=MongoSchemaPlan::plan($db,MongoSchemaPlan::definitions());
        $blocked=array_filter($plan,static fn($r)=>!in_array($r['state'],['present','missing'],true));
        if($apply&&$blocked)throw new RuntimeException('Schema conflict/duplicates/multikey review required; no indexes created');
        $created=0;
        if($apply)foreach($plan as $row)if($row['state']==='missing'){$db->{$row['collection']}->createIndex($row['keys'],$row['options']);$created++;}
        echo json_encode(['mode'=>$apply?'apply':'dry-run','environment'=>$env,'database'=>$name,'plan'=>$plan,'created'=>$created,'blocked'=>count($blocked)],JSON_PRETTY_PRINT).PHP_EOL;
        if($blocked)exit(1);
    }
}catch(Throwable $e) {
    // Driver messages can contain connection data. Only our own validation text is safe.
    $message=get_class($e)===RuntimeException::class?$e->getMessage():get_class($e).' (code '.$e->getCode().')';
    fwrite(STDERR,'REFUSED: '.$message.PHP_EOL);exit(2);
}
