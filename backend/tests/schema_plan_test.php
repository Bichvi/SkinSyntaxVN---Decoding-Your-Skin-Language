<?php
require __DIR__.'/../app/services/MongoSchemaPlan.php';
$count=0;
$check=static function(bool $ok)use(&$count){if(!$ok)throw new RuntimeException('Schema option/target check failed');$count++;};
$spec=['keys'=>['a'=>1,'b'=>-1],'options'=>['unique'=>true]];
$check(MongoSchemaPlan::equivalent(['key'=>['a'=>1,'b'=>-1],'name'=>'legacy_name','v'=>2,'unique'=>true],$spec));
foreach(['sparse'=>true,'hidden'=>true,'expireAfterSeconds'=>60,'partialFilterExpression'=>['a'=>['$gt'=>0]],'collation'=>['locale'=>'en']] as $field=>$value)$check(!MongoSchemaPlan::equivalent(['key'=>$spec['keys'],'unique'=>true,$field=>$value],$spec));
$check(!MongoSchemaPlan::equivalent(['key'=>['b'=>-1,'a'=>1],'unique'=>true],$spec));
foreach([['mongodb+srv://remote.invalid','x','local'],['mongodb://remote.invalid','x','local'],['mongodb://localhost','x','production'],['mongodb://user:secret@localhost','x','local']] as $args){$refused=false;try{MongoSchemaPlan::localTarget(...$args);}catch(RuntimeException $e){$refused=true;}$check($refused);}
MongoSchemaPlan::localTarget('mongodb://mongodb:27017','skinsyntax_schema_fixture','test');
$check(count(MongoSchemaPlan::definitions())===66);
echo "PASS $count schema options, key order, target and manifest checks\n";
