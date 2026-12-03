<?php
// Catalog-only checksum, no document values or identities are emitted. Read-only.
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/config/db.php';
$fields=['ma_san_pham','gia_ban','gia_thi_truong','gia_khuyen_mai','phan_tram_giam','ton_kho','so_luong','so_luong_ton','so_luong_ton_kho','stock','stock_quantity','trang_thai','hien_thi','is_active','is_visible','updated_at','ngay_cap_nhat'];
$hash=hash_init('sha256');$count=0;
foreach($db->san_pham->find([],['projection'=>array_fill_keys($fields,1)+['_id'=>0],'sort'=>['ma_san_pham'=>1],'batchSize'=>1000]) as $row){
 $ordered=[];foreach($fields as $field)$ordered[$field]=$row[$field]??null;
 hash_update($hash,json_encode($ordered,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");$count++;
}
echo json_encode(['count'=>$count,'sha256'=>hash_final($hash)]).PHP_EOL;
