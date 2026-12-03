<?php
declare(strict_types=1);

// Dry-run by default. No backfill, collection deletion, or business-data rewrite.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/vendor/autoload.php';
$plan=[
    'order_aftercare'=>[
        ['name'=>'commerce_order_created_v1','key'=>['order_id'=>1,'created_at'=>-1]],
        ['name'=>'commerce_status_created_v1','key'=>['status'=>1,'created_at'=>-1]],
        ['name'=>'commerce_customer_created_v3','key'=>['customer_id'=>1,'created_at'=>-1,'_id'=>-1]],
    ],
    'order_refund_references'=>[
        ['name'=>'commerce_refund_order_created_v2','key'=>['order_id'=>1,'created_at'=>1]],
    ],
];
$action=$argv[1] ?? '--dry-run';
if (!in_array($action,['--dry-run','--apply','--rollback-indexes','--rollback-v2-index'],true)) exit("Usage: --dry-run | --apply | --rollback-indexes | --rollback-v2-index\n");
if ($action==='--dry-run') {echo json_encode(['action'=>$action,'indexes'=>$plan,'data_changes'=>false],JSON_PRETTY_PRINT)."\n";exit;}
if (getenv('DB_MODE')!=='audit' || !in_array('--confirm=SCHEMA_LOCAL_COMMERCE_FIXTURE',$argv,true)) {
    fwrite(STDERR,"REFUSED: explicit audit environment and --confirm=SCHEMA_LOCAL_COMMERCE_FIXTURE required.\n");exit(2);
}
$uri=getenv('MONGO_URI');$name=getenv('MONGO_DB_NAME');
// Applying here is deliberately limited to the isolated development fixture.
if ($uri!=='mongodb://commerce-audit-mongo:27017/?replicaSet=commerceAudit' || $name!=='skinsyntax_commerce_audit') exit("REFUSED: this command applies only to the isolated commerce fixture. Review the plan separately for other environments.\n");
$db=(new MongoDB\Client($uri))->selectDatabase($name);
if (($db->command(['hello'=>1])->toArray()[0]['setName'] ?? '')!=='commerceAudit') exit("REFUSED: replica set mismatch\n");
foreach ($plan as $collection=>$indexes) foreach ($indexes as $index) {
    if ($action==='--rollback-v2-index' && $index['name']!=='commerce_refund_order_created_v2') continue;
    if ($action==='--apply') $db->$collection->createIndex($index['key'],['name'=>$index['name']]);
    else foreach ($db->$collection->listIndexes() as $existing) if ($existing->getName()===$index['name']) $db->$collection->dropIndex($index['name']);
}
echo json_encode(['action'=>$action,'database'=>$name,'business_data_preserved'=>true])."\n";
