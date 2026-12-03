<?php
// Read-only schema inventory. Never creates or drops an index.
if(PHP_SAPI!=='cli')exit(2);
$completed=false;
register_shutdown_function(static function()use(&$completed){if(!$completed){fwrite(STDERR,"Index preflight did not complete.\n");exit(1);}});
require __DIR__.'/../app/config/db.php';
$specs=[
 'ai_product_videos'=>[[['associated_product_ids'=>1,'is_published'=>1],false],[['video_id'=>1],false],[['display_priority'=>-1,'created_at'=>-1],false]],
 'ai_video_reward_campaigns'=>[[['campaign_id'=>1],true],[['video_id'=>1],false],[['publication_id'=>1],false],[['video_id'=>1,'is_active'=>1],false],[['is_active'=>1,'start_date'=>1,'end_date'=>1],false]],
];
$report=[];$ok=true;
foreach($specs as $collection=>$expected){
 $actual=[];foreach($db->$collection->listIndexes() as $index)$actual[]=['keys'=>(array)$index->getKey(),'unique'=>(bool)($index['unique']??false),'partial'=>isset($index['partialFilterExpression']),'sparse'=>(bool)($index['sparse']??false)];
 $missing=[];foreach($expected as [$keys,$unique]){
  $found=false;foreach($actual as $index)if($index['keys']===$keys&&$index['unique']===$unique&&!$index['partial']&&!$index['sparse'])$found=true;
  if(!$found)$missing[]=['keys'=>$keys,'unique'=>$unique];
 }
 $report[$collection]=['existing'=>count($actual),'missing'=>$missing];if($missing)$ok=false;
}
echo json_encode(['mode'=>DB_MODE,'read_only'=>true,'collections'=>$report,'ready'=>$ok],JSON_PRETTY_PRINT).PHP_EOL;
$completed=true;
exit($ok?0:1);
