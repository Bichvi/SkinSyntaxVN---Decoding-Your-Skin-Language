<?php
if(PHP_SAPI!=='cli'||getenv('SS_HOME_PROFILE_FIXTURE')!=='1'||getenv('DB_MODE')!=='local'
 ||parse_url((string)getenv('MONGO_URI'),PHP_URL_HOST)!=='skinsyntax-mongo')throw new RuntimeException('Local profiling fixture required');
require __DIR__.'/../vendor/autoload.php';
$db=(new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase('skinsyntax');
$email='home.pipeline@profile.skinsyntax.test';$tag='home-pipeline-20261203';
if(($argv[1]??'')==='--reset-throttle'){
 if(!$db->nguoidung->findOne(['id'=>998031,'email'=>$email,'is_test_account'=>true,'acceptance_run'=>$tag]))throw new RuntimeException('Owned fixture required');
 require __DIR__.'/../app/config/config.php';require __DIR__.'/../app/services/RateLimiter.php';
 RedisLite::shared()?->del(RateLimiter::key('auth_login_email',substr(hash('sha256','auth-email|'.$email),0,32)));
 echo "PASS only the synthetic fixture email throttle reset\n";exit;
}
foreach(['nguoidung'=>['id'=>998031],'khach_hang'=>['ma_kh'=>998031]] as $collection=>$identity){
 $guard=$identity+['email'=>$email,'is_test_account'=>true,'acceptance_run'=>$tag];
 if(($argv[1]??'')==='--remove'){$db->$collection->deleteOne($guard);continue;}
 if(($argv[1]??'')!=='--create')throw new RuntimeException('Explicit action required');
 $found=$db->$collection->findOne($identity);
 if($found&&(($found['acceptance_run']??'')!==$tag||($found['is_test_account']??false)!==true))throw new RuntimeException('Unrelated identity collision');
 $fields=['ho_ten'=>'Home pipeline fixture','trang_thai'=>'active'];
 if($collection==='nguoidung')$fields['mat_khau']=password_hash('LocalPipeline#2026',PASSWORD_DEFAULT);
 else $fields+=['gioi_tinh'=>'nu','nam_sinh'=>2000,'loai_da'=>'Da dầu','skin_type'=>'da_dau','van_de_da'=>'mụn','ngan_sach'=>500000];
 $db->$collection->updateOne($guard,['$set'=>$fields],['upsert'=>true]);
}
echo "PASS isolated local profile fixture action\n";
