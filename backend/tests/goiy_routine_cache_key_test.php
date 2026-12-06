<?php
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/controllers/HomeController.php';
$method=new ReflectionMethod(HomeController::class,'goiyRoutineCacheKey');
$profile=['skin_type'=>'da_dau','profile_id'=>'self','gioi_tinh'=>'nu','nam_sinh'=>'2000','user_query'=>'serum'];
$user=['id'=>998041,'email'=>'fixture@example.test','role'=>'khach_hang'];
$key=static fn($p,$u,$ai,$rev)=>$method->invoke(null,$p,$u,$ai,$rev);
$base=$key($profile,$user,false,1);$checks=0;
foreach(['profile_id'=>'other','gioi_tinh'=>'nam','nam_sinh'=>'1980','user_query'=>'kem chống nắng','preferred_brands'=>['other'],'owned_product_ids'=>['506'],'updated_at'=>'changed'] as $field=>$value){
 $next=$profile;$next[$field]=$value;if($key($next,$user,false,1)===$base)throw new RuntimeException('Stale profile cache: '.$field);$checks++;
}
foreach([[$profile,array_replace($user,['id'=>998042]),false,1],[$profile,$user,true,1],[$profile,$user,false,2]] as $args){if($key(...$args)===$base)throw new RuntimeException('Cache scope collision');$checks++;}
if(str_contains($base,'fixture')||str_contains($base,'da_dau'))throw new RuntimeException('Raw personal data in key');
echo "PASS routine cache fingerprint ($checks changes, opaque keys)\n";
