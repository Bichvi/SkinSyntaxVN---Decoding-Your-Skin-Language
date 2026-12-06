<?php
// Explicitly owned identities in the EXISTING local snapshot. Never Atlas.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit;
require __DIR__.'/../vendor/autoload.php';
$db=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');
$tag='goiy-performance-20261203';$remove=($argv[1]??'')==='--remove';
if(!$remove&&($argv[1]??'')!=='--create')throw new RuntimeException('Explicit fixture action required');
$rows=[
 ['nguoidung',['id'=>998041],['email'=>'goiy.member@profile.skinsyntax.test','ho_ten'=>'Goiy fixture member','trang_thai'=>'active']],
 ['khach_hang',['ma_kh'=>998041],['email'=>'goiy.member@profile.skinsyntax.test','ho_ten'=>'Goiy fixture member','gioi_tinh'=>'nu','nam_sinh'=>2000,'loai_da'=>'Da dầu','skin_type'=>'da_dau','van_de_da'=>'mụn','ngan_sach'=>500000,'trang_thai'=>'active']],
 ['nhan_vien',['ma_nv'=>998042],['email'=>'goiy.admin@profile.skinsyntax.test','ho_ten'=>'Goiy fixture admin','ma_vai_tro'=>1,'trang_thai'=>'active']],
];
foreach($rows as [$collection,$id,$fields]){
 $guard=$id+['is_test_account'=>true,'acceptance_run'=>$tag];
 if($remove){$db->$collection->deleteOne($guard);continue;}
 $old=$db->$collection->findOne($id);if($old&&(($old['is_test_account']??false)!==true||($old['acceptance_run']??'')!==$tag))throw new RuntimeException('Unrelated identity collision');
 if($collection!=='khach_hang')$fields['mat_khau']=password_hash('LocalGoiy#2026Fixture',PASSWORD_DEFAULT);
 $db->$collection->updateOne($guard,['$set'=>$fields],['upsert'=>true]);
}
echo $remove?"PASS owned local goiy identities removed\n":"PASS owned local goiy identities created\n";
