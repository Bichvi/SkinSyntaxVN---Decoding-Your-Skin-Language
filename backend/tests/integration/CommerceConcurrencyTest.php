<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/vendor/autoload.php';
require_once dirname(__DIR__,2).'/app/services/CommerceAftercare.php';
require_once dirname(__DIR__,2).'/app/models/HoaDon.php';
if (getenv('MONGO_URI')!=='mongodb://commerce-audit-mongo:27017/?replicaSet=commerceAudit' || getenv('MONGO_DB_NAME')!=='skinsyntax_commerce_audit') exit(2);
$db=(new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase(getenv('MONGO_DB_NAME'));
if (($db->command(['hello'=>1])->toArray()[0]['setName'] ?? '')!=='commerceAudit') exit(2);
date_default_timezone_set('Asia/Ho_Chi_Minh');
$service=new CommerceAftercare($db);$actor=['role'=>'admin','id'=>'race-admin','name'=>'Race fixture'];
$action=$argv[1] ?? '';
if ($action==='prepare') {
    $seq=$db->commerce_test_sequences->findOneAndUpdate(['_id'=>'race'],['$inc'=>['value'=>1]],['upsert'=>true,'returnDocument'=>MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
    $id=1800000000+(int)$seq['value']*10;
    $db->khach_hang->insertOne(['ma_kh'=>$id,'email'=>$id.'@race.test','ho_ten'=>'Race fixture','diemtl'=>0]);
    $db->san_pham->insertOne(['ma_san_pham'=>$id,'ten_san_pham'=>'Race fixture','gia_ban'=>100000,'so_luong_ton_kho'=>5,'trang_thai'=>'active']);
    $db->voucher->insertOne(['ma_voucher'=>$id,'so_luong_da_dung'=>1]);
    foreach ([$id,$id+1,$id+2,$id+3] as $orderId) $db->hoa_don->insertOne(['ma_hoa_don'=>$orderId,'ma_kh'=>$id,'trang_thai'=>$orderId===$id+1?'Đã hủy':'Chờ xử lý',
        'hinh_thuc_thanh_toan'=>$orderId>$id+1?'bank_transfer_qr':'cod','payment_status'=>$orderId===$id+1?'paid':'pending',
        'status_thanh_toan'=>$orderId===$id+1?'Đã thanh toán':'Chưa thanh toán','tong_tien'=>100000,'tam_tinh'=>100000,'phi_van_chuyen'=>0,
        'ma_voucher'=>$orderId===$id?$id:null,'diem_su_dung'=>0,'da_tru_ton_kho'=>true,'ngay_dat'=>new MongoDB\BSON\UTCDateTime()]);
    $db->chi_tiet_hoa_don->insertOne(['id'=>$id,'ma_hoa_don'=>$id,'ma_san_pham'=>$id,'so_luong'=>2,'don_gia'=>50000]);
    $db->order_aftercare->insertOne(['_id'=>'cancel:'.($id+1),'order_id'=>$id+1,'customer_id'=>$id,'kind'=>'cancellation','status'=>'refund_pending','refund_amount'=>100000,'created_at'=>new MongoDB\BSON\UTCDateTime()]);
    echo json_encode(['id'=>$id,'nonce'=>bin2hex(random_bytes(16))]);exit;
}
$fixtureJson=getenv('COMMERCE_RACE_FIXTURE') ?: (string)file_get_contents('/audit/race.json');
$fixture=json_decode($fixtureJson,true,512,JSON_THROW_ON_ERROR);$id=(int)$fixture['id'];
if ($action==='cancel') $service->transition($id,'cancelled','Parallel cancellation',$actor);
elseif ($action==='checkout') {
    $order=(new HoaDon($db))->taoDonHang(['email'=>$id.'@race.test','checkout_key'=>$fixture['nonce'],'checkout_items'=>[$id=>1],
        'tam_tinh'=>100000,'phi_van_chuyen'=>0,'hinh_thuc_thanh_toan'=>'cod']);
    echo json_encode(['order_id'=>$order]);
} elseif ($action==='refund') {
    try {$service->process('cancel:'.($id+1),'complete_refund',$actor,['refund_method'=>'bank_transfer','transaction_reference'=>'RACE-'.$id,
        'transferred_amount'=>100000,'refund_account'=>'Bank TEST - 123456789 - Fixture',
        'refund_proof'=>['mime'=>'image/png','data'=>new MongoDB\BSON\Binary(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR5kAAAAASUVORK5CYII='))],
        'refund_at'=>date('Y-m-d H:i:s'),'evidence_confirmed'=>'1']);echo 'RECORDED';}
    catch (DomainException $e) {echo 'REJECTED_DUPLICATE';}
} elseif ($action==='payment') {
    $orderId=$id+(int)($argv[2] ?? 2);echo json_encode((new HoaDon($db))->markPaidByTransfer($orderId,100000,'RACE-PAY-'.$id));
} elseif ($action==='verify') {
    $sku=$db->san_pham->findOne(['ma_san_pham'=>$id]);
    $checks=[
        'stock_once'=>$sku['so_luong_ton_kho']===6,
        'voucher_once'=>$db->voucher->findOne(['ma_voucher'=>$id])['so_luong_da_dung']===0,
        'checkout_once'=>$db->commerce_checkout_keys->countDocuments(['_id'=>hash('sha256',$id.'@race.test:'.$fixture['nonce'])])===1,
        'refund_once'=>$db->hoa_don->findOne(['ma_hoa_don'=>$id+1])['commerce_refunded_amount']===100000,
        'refund_reference_once'=>$db->order_refund_references->countDocuments(['_id'=>hash('sha256','race-'.$id)])===1,
        'payment_reference_once'=>$db->hoa_don->countDocuments(['ma_hoa_don'=>['$in'=>[$id+2,$id+3]],'payment_status'=>'paid'])===1,
    ];
    echo json_encode(['checks'=>$checks],JSON_PRETTY_PRINT);exit(in_array(false,$checks,true)?1:0);
} else exit(2);
