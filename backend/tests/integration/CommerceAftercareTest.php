<?php
declare(strict_types=1);

// Explicit isolated replica-set fixture only. Never loads the application's .env.
require_once dirname(__DIR__,2).'/vendor/autoload.php';
require_once dirname(__DIR__,2).'/app/models/QuanTri.php';
require_once dirname(__DIR__,2).'/app/services/CommerceAftercare.php';
require_once dirname(__DIR__,2).'/app/services/ProductReviewReward.php';
require_once dirname(__DIR__,2).'/app/services/StorePolicyResponder.php';

$uri=getenv('MONGO_URI');$name=getenv('MONGO_DB_NAME');
if ($uri!=='mongodb://commerce-audit-mongo:27017/?replicaSet=commerceAudit' || $name!=='skinsyntax_commerce_audit') exit("REFUSED: isolated fixture required\n");
$db=(new MongoDB\Client($uri))->selectDatabase($name);
if (($db->command(['hello'=>1])->toArray()[0]['setName'] ?? '')!=='commerceAudit') exit("REFUSED: replica set mismatch\n");
date_default_timezone_set('Asia/Ho_Chi_Minh');
$service=new CommerceAftercare($db);$model=new QuanTri($db);$results=[];
$staff=['role'=>'nhanvien','id'=>'92','name'=>'Nhân viên kiểm thử','email'=>'staff@commerce.test'];
function check(bool $condition,string $message): void {if (!$condition) throw new RuntimeException($message);}
function rejects(callable $fn,string $contains): void {
    try {$fn();} catch (DomainException $e) {check(str_contains($e->getMessage(),$contains),'Wrong error: '.$e->getMessage());return;}
    throw new RuntimeException('Expected rejection: '.$contains);
}
function testCase(string $name,callable $fn): void {
    global $results;
    try {$fn();$results[]=['name'=>$name,'status'=>'PASS'];echo 'PASS '.$name."\n";}
    catch (Throwable $e) {$results[]=['name'=>$name,'status'=>'FAIL','error'=>$e->getMessage()];echo 'FAIL '.$name.': '.$e->getMessage()."\n";}
}
function fixture(string $status='completed',bool $paid=true): array {
    global $db;
    $seq=$db->commerce_test_sequences->findOneAndUpdate(['_id'=>'fixture'],['$inc'=>['value'=>1]],['upsert'=>true,'returnDocument'=>MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
    $id=700000+(int)$seq['value'];$customer=$id;$sku=$id;
    $db->khach_hang->insertOne(['ma_kh'=>$customer,'ho_ten'=>'Fixture','email'=>$id.'@commerce.test','diemtl'=>95]);
    $db->san_pham->insertOne(['ma_san_pham'=>$sku,'ten_san_pham'=>'Commerce fixture '.$id,'gia_ban'=>100000,'so_luong_ton_kho'=>17,'trang_thai'=>'active']);
    $db->hoa_don->insertOne(['ma_hoa_don'=>$id+1000000,'ma_kh'=>$customer,'trang_thai'=>'Hoàn thành','diem_cong'=>100,'da_tich_diem'=>true,'diem_su_dung'=>0,'da_hoan_diem'=>false,'tong_tien'=>1000000]);
    $order=['ma_hoa_don'=>$id,'ma_kh'=>$customer,'trang_thai'=>$status,'payment_status'=>$paid?'paid':'pending',
        'status_thanh_toan'=>$paid?'Đã thanh toán':'Chưa thanh toán','hinh_thuc_thanh_toan'=>'cod',
        'tam_tinh'=>500000,'so_tien_giam'=>50000,'tien_giam_diem'=>5000,'diem_su_dung'=>5,'diem_cong'=>$status==='completed'?44:0,
        'da_tich_diem'=>$status==='completed','da_hoan_diem'=>false,'tong_tien'=>475000,'phi_van_chuyen'=>30000,
        'ma_voucher'=>$id,'da_tru_ton_kho'=>true,'da_hoan_ton_kho'=>false,'ngay_hoan_thanh'=>new MongoDB\BSON\UTCDateTime(),
        'ngay_dat'=>new MongoDB\BSON\UTCDateTime()];
    $db->hoa_don->insertOne($order);
    $db->voucher->insertOne(['ma_voucher'=>$id,'ma_code'=>'TEST'.$id,'so_luong_da_dung'=>2,'so_luong'=>10,'trang_thai'=>'active']);
    $db->chi_tiet_hoa_don->insertMany([
        ['id'=>$id*10,'ma_hoa_don'=>$id,'ma_san_pham'=>$sku,'so_luong'=>2,'don_gia'=>100000],
        ['id'=>$id*10+1,'ma_hoa_don'=>$id,'ma_san_pham'=>$sku,'so_luong'=>1,'don_gia'=>300000],
    ]);
    return $order+['sku'=>$sku,'email'=>$id.'@commerce.test','line_id'=>$id*10,'second_line'=>$id*10+1];
}
function inputFor(array $order,int $qty=1,string $reason='defective',string $seal='opened'): array {
    return ['request_key'=>bin2hex(random_bytes(16)),'quantities'=>[(string)$order['line_id']=>$qty],
        'reason'=>$reason,'seal'=>$seal,'resolution'=>'refund','description'=>'Mô tả tình trạng sản phẩm kiểm thử có căn cứ.'];
}
function receiveRequest(array $order,string $key,string $restock='no'): void {
    global $service,$staff;
    $service->process($key,'accept',$staff);
    $service->process($key,'approve',$staff,['note'=>'Đã đối chiếu lý do và hướng dẫn gửi trả','exception_ack'=>'1']);
    $service->process($key,'receive',$staff,['note'=>'Đã nhận hàng, kiểm tra tình trạng thực tế','restock'=>$restock]);
}
function refundData(string $reference,int $amount): array {
    return ['refund_method'=>'bank_transfer','refund_account'=>'Bank TEST - 123456789 - Fixture',
        'transaction_reference'=>$reference,'transferred_amount'=>$amount,'refund_at'=>date('Y-m-d H:i:s'),
        'evidence_confirmed'=>'1','refund_proof'=>['mime'=>'image/png','data'=>new MongoDB\BSON\Binary(
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR5kAAAAASUVORK5CYII='))]];
}

testCase('Cancel paid order exactly once, preserve stock/voucher/points and pending cash',function() use($db,$service,$staff) {
    $o=fixture('pending');$id=$o['ma_hoa_don'];
    $service->transition($id,'cancelled','Khách đổi ý',$staff);
    $service->transition($id,'cancelled','Khách đổi ý',$staff);
    check($db->san_pham->findOne(['ma_san_pham'=>$o['sku']])['so_luong_ton_kho']===20,'Stock restored twice or missing');
    check($db->voucher->findOne(['ma_voucher'=>$id])['so_luong_da_dung']===1,'Voucher use wrong');
    check($db->khach_hang->findOne(['ma_kh'=>$o['ma_kh']])['diemtl']===100,'Used points not restored');
    $r=$db->order_aftercare->findOne(['_id'=>'cancel:'.$id]);check($r['status']==='refund_pending' && $r['refund_amount']===475000,'Paid cancellation not awaiting refund');
    rejects(fn()=>$service->transition($id,'confirmed','',$staff),'thứ tự');
});
testCase('Existing staff transition path, failed delivery, retry and COD completion',function() use($db,$service,$staff,$model) {
    $o=fixture('pending',false);$id=$o['ma_hoa_don'];
    check(!$model->updateOrderStatus($id,'completed','',false,$staff),'Skipped stages accepted');
    check($model->updateOrderStatus($id,'confirmed','',false,$staff),'Confirm failed');
    check($model->updateOrderStatus($id,'shipping','',false,$staff,['carrier'=>'Nội bộ','tracking'=>'AUDIT-123','note'=>'Bàn giao hàng']),'Ship failed');
    $service->transition($id,'shipping','',$staff,['state'=>'failed','note'=>'Không liên hệ được người nhận']);
    rejects(fn()=>$service->transition($id,'completed','',$staff),'giao lại');
    $service->transition($id,'shipping','',$staff,['state'=>'shipping','note'=>'Khách xác nhận nhận lại']);
    $service->transition($id,'completed','',$staff);
    $row=$db->hoa_don->findOne(['ma_hoa_don'=>$id]);check($row['payment_status']==='paid','COD status not paid');
    check(count($row['order_history'])===5,'Timeline missing');check($row['order_history'][2]['actor_id']==='92','Actor missing');
    rejects(fn()=>$service->transition($id,'shipping','',$staff),'thứ tự');
});
testCase('Ownership, online payment and staff permission gates',function() use($db,$service,$staff) {
    $o=fixture('pending',false);$id=$o['ma_hoa_don'];
    rejects(fn()=>$service->transition($id,'cancelled','Đổi ý',['role'=>'khach_hang','email'=>'other@commerce.test']),'Không thể hủy');
    rejects(fn()=>$service->transition($id,'confirmed','',['role'=>'guest']),'quyền');
    $db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['hinh_thuc_thanh_toan'=>'vnpay']]);
    rejects(fn()=>$service->transition($id,'confirmed','',$staff),'đối soát');
    rejects(fn()=>$service->submit($id,$o['email'],inputFor($o)),'hoàn tất');
});
testCase('Partial quantity return: net cash, points, reward reversal and idempotency',function() use($db,$service,$staff) {
    $o=fixture();$id=$o['ma_hoa_don'];$reviewKey=(new DanhGia($db))->reviewPurchaseKey((string)$id,(string)$o['line_id']);
    $db->danh_gia_san_pham->insertOne(['_id'=>$reviewKey,'ma_khach_hang'=>$o['ma_kh'],'ma_hoa_don'=>$id,'ma_chi_tiet_hoa_don'=>$o['line_id'],'xu_reward_status'=>'granted']);
    $db->reward_xu_ledger->insertOne(['_id'=>'review:'.$reviewKey,'source_key'=>'review:'.$reviewKey,'source'=>'review','ma_kh'=>$o['ma_kh'],'amount_xu'=>150,'date_vn'=>date('Y-m-d')]);
    $input=inputFor($o);$key=$service->submit($id,$o['email'],$input);check($service->submit($id,$o['email'],$input)===$key,'Retry not same request');
    rejects(fn()=>$service->submit($id,$o['email'],inputFor($o,1)),'giống hệt');
    rejects(fn()=>$service->submit($id,$o['email'],inputFor($o,2)),'gửi trùng');
    receiveRequest($o,$key);
    $r=$db->order_aftercare->findOne(['_id'=>$key]);check($r['refund_amount']===89000,'Incorrect net refund: '.$r['refund_amount']);
    check($db->san_pham->findOne(['ma_san_pham'=>$o['sku']])['so_luong_ton_kho']===17,'Opened goods restocked');
    check($db->hoa_don->findOne(['ma_hoa_don'=>$id])['commerce_returned_points']===1,'Partial used points not proportional');
    check($db->reward_xu_ledger->countDocuments(['source'=>'review_reversal','ma_kh'=>$o['ma_kh']])===1,'Missing reversal');
    rejects(fn()=>$service->process($key,'receive',$staff,['note'=>'duplicate','restock'=>'no']),'không được phép');
    check($db->reward_xu_ledger->countDocuments(['source'=>'review_reversal','ma_kh'=>$o['ma_kh']])===1,'Duplicate reversal');
    $service->process($key,'refund',$staff);
    $reference='TEST-'.bin2hex(random_bytes(8));
    $data=refundData($reference,89000);
    $bad=$data;unset($bad['refund_proof']);
    rejects(fn()=>$service->process($key,'complete_refund',$staff,$bad),'chứng từ');
    $service->process($key,'complete_refund',$staff,$data);
    check($db->hoa_don->findOne(['ma_hoa_don'=>$id])['commerce_refunded_amount']===89000,'Refund ledger missing');
    rejects(fn()=>$service->process($key,'complete_refund',$staff,$data),'không được phép');
});
testCase('Multiple manual SePay transfers respect the approved cap and original payment',function() use($db,$service,$staff) {
    $o=fixture();$id=$o['ma_hoa_don'];
    $db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['hinh_thuc_thanh_toan'=>'bank_transfer_qr']]);
    $key=$service->submit($id,$o['email'],inputFor($o));
    receiveRequest($o,$key);
    rejects(fn()=>$service->process($key,'refund',$staff),'SePay');
    $db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['transaction_id'=>'SEPAY-ORIGINAL-'.$id]]);
    rejects(fn()=>$service->process($key,'refund',$staff,['approved_amount'=>89001]),'giới hạn');
    $service->process($key,'refund',$staff,['approved_amount'=>80000]);
    $service->process($key,'start_refund',$staff);
    $service->process($key,'fail_refund',$staff,['note'=>'Ngân hàng báo không thực hiện chuyển tiền.']);
    $pending=$db->order_aftercare->findOne(['_id'=>$key]);
    check($pending['refund_state']==='failed' && $pending['refund_payment']['reference']==='SEPAY-ORIGINAL-'.$id,'Missing failure or original transaction');
    $service->process($key,'start_refund',$staff);
    $first=refundData('FIRST-'.$id,30000);
    $service->process($key,'complete_refund',$staff,$first);
    rejects(fn()=>$service->process($key,'complete_refund',$staff,$first),'đã được ghi nhận');
    rejects(fn()=>$service->process($key,'complete_refund',$staff,refundData('SECOND-'.$id,50001)),'vượt khoản');
    $partial=$db->order_aftercare->findOne(['_id'=>$key]);
    check($partial['status']==='refund_pending' && $partial['refund_recorded_amount']===30000,'Partial transfer closed ticket');
    $service->process($key,'complete_refund',$staff,refundData('SECOND-'.$id,50000));
    $complete=$db->order_aftercare->findOne(['_id'=>$key]);
    check($complete['status']==='refunded' && $complete['refund_recorded_amount']===80000,'Second transfer not recorded');
    $updated=$db->hoa_don->findOne(['ma_hoa_don'=>$id]);
    check($updated['transaction_id']==='SEPAY-ORIGINAL-'.$id && $updated['commerce_refunded_amount']===80000,'Original payment changed or wrong total');
    check($updated['payment_status']==='paid' && $updated['status_thanh_toan']==='Đã thanh toán' && $updated['tong_tien']===475000,
        'Refund altered original receipt or gross-revenue inputs');
    $revenueRule=new ReflectionMethod(QuanTri::class,'isRevenueOrder');
    check($revenueRule->invoke(new QuanTri($db),(array)$updated)===true,'Refund excluded QR order from gross revenue');
    check($db->order_refund_references->countDocuments(['request_id'=>$key])===2,'Wrong number of payout entries');
});
testCase('Uncollected COD and sealed defect cannot create cash or resell stock',function() use($db,$service,$staff) {
    $o=fixture('completed',false);$id=$o['ma_hoa_don'];
    $key=$service->submit($id,$o['email'],inputFor($o,1,'defective','sealed'));
    $service->process($key,'accept',$staff);
    $service->process($key,'approve',$staff,['note'=>'Đã kiểm tra lý do']);
    $service->process($key,'await_return',$staff);
    rejects(fn()=>$service->process($key,'receive',$staff,['note'=>'Kiểm tra hàng lỗi','restock'=>'yes']),'Không nhập lại');
    $service->process($key,'receive',$staff,['note'=>'Kiểm tra hàng lỗi','restock'=>'no']);
    check($db->order_aftercare->findOne(['_id'=>$key])['refund_amount']===0,'Unpaid COD allocated cash');
    rejects(fn()=>$service->process($key,'refund',$staff),'giới hạn');
    $service->process($key,'close_no_refund',$staff,['note'=>'Không thu tiền COD']);
    check($db->order_refund_references->countDocuments(['request_id'=>$key])===0,'Unpaid COD has a payout');
    check($db->san_pham->findOne(['ma_san_pham'=>$o['sku']])['so_luong_ton_kho']===17,'Defective item restocked');
});
testCase('Full-return cumulative allocation, shipping and voucher restoration',function() use($db,$service,$staff) {
    $o=fixture();$id=$o['ma_hoa_don'];$a=$service->submit($id,$o['email'],inputFor($o,1));receiveRequest($o,$a);
    $firstAmount=(int)$db->order_aftercare->findOne(['_id'=>$a])['refund_amount'];
    $service->process($a,'refund',$staff,['approved_amount'=>$firstAmount]);
    $service->process($a,'complete_refund',$staff,refundData('CUMULATIVE-'.$id,$firstAmount));
    $bInput=inputFor($o,1);$bInput['quantities'][(string)$o['second_line']]=1;
    $b=$service->submit($id,$o['email'],$bInput);receiveRequest($o,$b);
    $ra=$db->order_aftercare->findOne(['_id'=>$a]);$rb=$db->order_aftercare->findOne(['_id'=>$b]);
    check($ra['refund_amount']+$rb['refund_amount']===475000,'Cash allocation not exact');
    $updated=$db->hoa_don->findOne(['ma_hoa_don'=>$id]);check($updated['commerce_returned_points']===5 && $updated['commerce_revoked_order_points']===44,'Full benefit adjustment incorrect');
    check($db->voucher->findOne(['ma_voucher'=>$id])['so_luong_da_dung']===1,'Voucher not restored');
});
testCase('Mixed change-of-mind and fault returns do not refund original shipping',function() use($db,$service,$staff) {
    $o=fixture();$first=inputFor($o,1,'changed_mind','sealed');$key=$service->submit($o['ma_hoa_don'],$o['email'],$first);receiveRequest($o,$key,'yes');
    $firstAmount=(int)$db->order_aftercare->findOne(['_id'=>$key])['refund_amount'];
    $service->process($key,'refund',$staff,['approved_amount'=>$firstAmount]);
    $service->process($key,'complete_refund',$staff,refundData('MIXED-'.$o['ma_hoa_don'],$firstAmount));
    $second=inputFor($o,1);$second['quantities'][(string)$o['second_line']]=1;$key2=$service->submit($o['ma_hoa_don'],$o['email'],$second);receiveRequest($o,$key2);
    $a=$db->order_aftercare->findOne(['_id'=>$key]);$b=$db->order_aftercare->findOne(['_id'=>$key2]);
    check($a['refund_amount']+$b['refund_amount']===445000,'Mixed reasons incorrectly refunded original shipping');
});

testCase('Active request reserves its line, rejected request frees it, unrelated line remains eligible',function() use($db,$service,$staff) {
    $o=fixture();$id=$o['ma_hoa_don'];
    $first=$service->submit($id,$o['email'],inputFor($o));
    $different=inputFor($o,1,'damaged');
    rejects(fn()=>$service->submit($id,$o['email'],$different),'đang có yêu cầu');
    $unrelated=inputFor($o);
    $unrelated['quantities']=[(string)$o['line_id']=>'',(string)$o['second_line']=>1];
    $second=$service->submit($id,$o['email'],$unrelated);
    $service->process($first,'reject',$staff,['note'=>'Kiểm thử khách gửi lại sau khi bị từ chối']);
    $retry=$service->submit($id,$o['email'],$different);
    check($retry!==$first && $retry!==$second,'Rejected line was not released for a new request');
    check($db->order_aftercare->countDocuments(['order_id'=>$id])===3,'Unexpected number of aftercare tickets');
});

testCase('Change of mind, opened seal, late defect and rejection reasons',function() use($db,$service,$staff) {
    $o=fixture();$id=$o['ma_hoa_don'];
    rejects(fn()=>$service->submit($id,$o['email'],inputFor($o,1,'changed_mind','opened')),'nguyên seal');
    $db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['ngay_hoan_thanh'=>new MongoDB\BSON\UTCDateTime((time()-10*86400)*1000)]]);
    $key=$service->submit($id,$o['email'],inputFor($o));$service->process($key,'accept',$staff);
    rejects(fn()=>$service->process($key,'approve',$staff,['note'=>'Đã kiểm tra']),'ngoài hạn');
    rejects(fn()=>$service->process($key,'reject',$staff,[]),'lý do');
    $service->process($key,'reject',$staff,['note'=>'Cần đối chiếu bảo quản và nhà sản xuất theo kênh hỗ trợ']);
    check($db->order_aftercare->findOne(['_id'=>$key])['status']==='rejected','Rejection missing');
});
testCase('Transaction rolls back order, stock and voucher if later work fails',function() use($db,$service,$staff) {
    $o=fixture('pending');$id=$o['ma_hoa_don'];
    $db->chi_tiet_hoa_don->insertOne(['id'=>$id*10+2,'ma_hoa_don'=>$id,'ma_san_pham'=>'missing-fixture','so_luong'=>1,'don_gia'=>1]);
    rejects(fn()=>$service->transition($id,'cancelled','Đổi ý',$staff),'hoàn kho');
    check($db->hoa_don->findOne(['ma_hoa_don'=>$id])['trang_thai']==='pending','Order failed rollback');
    check($db->san_pham->findOne(['ma_san_pham'=>$o['sku']])['so_luong_ton_kho']===17,'Stock failed rollback');
    check($db->voucher->findOne(['ma_voucher'=>$id])['so_luong_da_dung']===2,'Voucher failed rollback');
});
testCase('Committed review grants are rating-independent, capped, unique and blocked after return',function() use($db,$service) {
    $o=fixture();$id=$o['ma_hoa_don'];$key=(new DanhGia($db))->reviewPurchaseKey((string)$id,(string)$o['line_id']);
    $db->danh_gia_san_pham->insertOne(['_id'=>$key,'ma_danh_gia'=>$id,'review_source'=>'customer_order','ma_khach_hang'=>$o['ma_kh'],
        'ma_san_pham'=>(string)$o['sku'],'ma_hoa_don'=>$id,'ma_chi_tiet_hoa_don'=>$o['line_id'],'so_sao'=>1,'trang_thai'=>'hien_thi',
        'ngay_danh_gia'=>new MongoDB\BSON\UTCDateTime(),'xu_reward_status'=>'pending','xu_reward_amount'=>200]);
    $reward=new ProductReviewReward($db);check($reward->settle($key,$o['ma_kh'])===200,'One-star grant missing');
    check($reward->settle($key,$o['ma_kh'])===0,'Duplicate grant');
    $return=$service->submit($id,$o['email'],inputFor($o));receiveRequest($o,$return);
    check($reward->settle($key,$o['ma_kh'])===0,'Reward re-granted after return');
    $ledger=new RewardLedger($db,false);check($ledger->sumXu($o['ma_kh'])===0,'Net review reward not reversed');
    check($ledger->sumXu($o['ma_kh'],date('Y-m-d'))===200,'Reversal reopened daily allowance');
});
testCase('Policy answers use authored sources, protect orders, reload current policy',function() use($db) {
    $responder=new StorePolicyResponder($db);
    foreach (['Tôi mua hàng rồi có được trả không?','Mỹ phẩm mở seal có được đổi trả không?','Hủy đơn có được hoàn Xu không?',
        'Đánh giá sản phẩm được cộng bao nhiêu Xu?','Bao lâu tôi nhận được tiền hoàn?','Đơn đang giao có hủy được không?',
        'Tôi muốn trả một sản phẩm trong đơn hàng thì làm thế nào?','khui seal r doi tra dc ko','huy don hoan voucher ko'] as $q) {
        $answer=$responder->reply($q,'http://127.0.0.1:18089',null,'guest');
        check($answer!==null && !empty($answer['sources']),'No official answer: '.$q);
        check(!str_contains($answer['answer'],'{{'),'Unrendered policy token');
        check(!str_contains($answer['answer'],'ngày làm việc'),'Unconfirmed refund SLA advertised');
    }
    $return=$responder->reply('Điều kiện đổi trả là gì?','',null,'guest');
    check(str_contains($return['answer'],'7 ngày') && str_contains($return['answer'],'địa chỉ nhận và bên chịu phí'),'Return conditions or shipping instructions missing');
    $refund=$responder->reply('Bao lâu tôi nhận được tiền hoàn?','',null,'guest');
    check(str_contains($refund['answer'],'Đổi trả & hoàn tiền') && str_contains($refund['answer'],'chưa công bố thời hạn'),'Official refund guidance missing');
    $o=fixture();$guest=$responder->reply('Đơn hàng '.$o['ma_hoa_don'],'',null,'guest');check(str_contains($guest['answer'],'đăng nhập'),'Guest order leaked');
    $other=$responder->reply('Đơn hàng '.$o['ma_hoa_don'],'',['email'=>'other@commerce.test'],'khach_hang');check(str_contains($other['answer'],'Không tìm thấy'),'Cross-owner order leaked');
    check($responder->reply('serum cho da dầu có thành phần gì?','',null,'guest')===null,'Product intent hijacked');
});

testCase('Checkout transaction and idempotency preserve legacy order creation',function() use($db) {
    $o=fixture('pending',false);$sku=$o['sku'];$payload=['email'=>$o['email'],'ho_ten_mac_dinh'=>'Fixture checkout',
        'ten_nguoi_nhan'=>'Fixture','sdt_nguoi_nhan'=>'0900000001','dia_chi_giao_hang'=>'Địa chỉ kiểm thử local',
        'hinh_thuc_thanh_toan'=>'cod','phi_van_chuyen'=>30000,'tam_tinh'=>100000,'checkout_items'=>[$sku=>1],
        'checkout_key'=>bin2hex(random_bytes(16))];
    $model=new HoaDon($db);$before=$db->san_pham->findOne(['ma_san_pham'=>$sku])['so_luong_ton_kho'];
    $id=$model->taoDonHang($payload);check($id>0,'Checkout did not return order ID');
    check($model->taoDonHang($payload)===$id,'Duplicate checkout order ID');
    check($db->san_pham->findOne(['ma_san_pham'=>$sku])['so_luong_ton_kho']===$before-1,'Checkout deducted stock twice');
    check($db->hoa_don->findOne(['ma_hoa_don'=>$id])['tong_tien']===130000,'Checkout total wrong');
    $bad=$payload;$bad['checkout_key']=bin2hex(random_bytes(16));$bad['checkout_items']=[$sku=>9999];
    $count=$db->hoa_don->countDocuments([]);
    try {$model->taoDonHang($bad);throw new RuntimeException('Insufficient-stock checkout accepted');} catch(RuntimeException $e) {check(!str_contains($e->getMessage(),'accepted'),'Stock validation missing');}
    check($db->hoa_don->countDocuments([])===$count,'Failed checkout left partial order');
});
testCase('Exchange reserves replacement stock once; rejection reverses actual grant once',function() use($db,$service,$staff) {
    $o=fixture();$id=$o['ma_hoa_don'];$input=inputFor($o);$input['resolution']='exchange';
    $key=$service->submit($id,$o['email'],$input);receiveRequest($o,$key);
    rejects(fn()=>$service->process($key,'exchange',$staff,['note'=>'Thay hàng cùng sản phẩm']),'phiếu xuất');
    $service->process($key,'exchange',$staff,['note'=>'Đã xuất hàng cùng sản phẩm','replacement_reference'=>'AUDIT-EXCHANGE-'.$id,'replacement_dispatched'=>'1']);
    check($db->san_pham->findOne(['ma_san_pham'=>$o['sku']])['so_luong_ton_kho']===16,'Replacement stock not deducted');
    $afterExchange=$db->hoa_don->findOne(['ma_hoa_don'=>$id]);
    check(empty($afterExchange['commerce_returned_points']) && empty($afterExchange['commerce_voucher_restored']),'Exchange refunded purchase benefits');
    rejects(fn()=>$service->process($key,'close_no_refund',$staff,['note'=>'Không xuất hàng']),'không được phép');
    rejects(fn()=>$service->process($key,'exchange',$staff,['note'=>'Gửi lặp']),'không được phép');
    $reviewKey=(new DanhGia($db))->reviewPurchaseKey((string)$id,(string)$o['second_line']);
    $db->danh_gia_san_pham->insertOne(['_id'=>$reviewKey,'ma_danh_gia'=>$id,'review_source'=>'customer_order','ma_khach_hang'=>$o['ma_kh'],
        'ma_san_pham'=>(string)$o['sku'],'ma_hoa_don'=>$id,'ma_chi_tiet_hoa_don'=>$o['second_line'],'xu_reward_status'=>'granted','trang_thai'=>'hien_thi']);
    $db->reward_xu_ledger->insertOne(['_id'=>'review:'.$reviewKey,'source_key'=>'review:'.$reviewKey,'source'=>'review','ma_kh'=>$o['ma_kh'],'amount_xu'=>10,'date_vn'=>date('Y-m-d')]);
    rejects(fn()=>$service->rejectReview($reviewKey,$id,$staff,'Nội dung vi phạm có căn cứ'),'quản trị');
    $admin=['role'=>'admin','id'=>'91','name'=>'Quản trị kiểm thử'];
    $service->rejectReview($reviewKey,$id,$admin,'Nội dung spam đã được đối chiếu, không phải vì sao thấp');
    $service->rejectReview($reviewKey,$id,$admin,'Thử lại cùng thao tác có căn cứ');
    $row=$db->reward_xu_ledger->findOne(['_id'=>'review-reversal:'.$reviewKey]);check($row['amount_xu']===-10,'Reversal used nominal instead of actual grant');
    check($db->danh_gia_san_pham->findOne(['_id'=>$reviewKey])['moderation_decision']==='rejected','Review rejection not stored');
});

testCase('Exchange can switch to refund only after documented customer consent',function() use($db,$service,$staff) {
    $o=fixture();$input=inputFor($o);$input['resolution']='exchange';
    $key=$service->submit($o['ma_hoa_don'],$o['email'],$input);receiveRequest($o,$key);
    rejects(fn()=>$service->process($key,'switch_refund',$staff,['note'=>'Khách chưa xác nhận']),'chủ đơn');
    $service->process($key,'switch_refund',$staff,['note'=>'Đã liên hệ chủ đơn, khách đồng ý hoàn tiền thay vì đổi hàng','customer_refund_consent'=>'1']);
    $request=$db->order_aftercare->findOne(['_id'=>$key]);
    check($request['resolution']==='refund' && $request['refund_amount']===89000,'Agreed refund not allocated');
    check($db->hoa_don->findOne(['ma_hoa_don'=>$o['ma_hoa_don']])['commerce_returned_points']===1,'Changed resolution did not restore points');
});

testCase('Staff can approve a changed resolution with customer consent',function() use($db,$service,$staff) {
    $o=fixture();$key=$service->submit($o['ma_hoa_don'],$o['email'],inputFor($o));
    $service->process($key,'accept',$staff);
    $approval=['note'=>'Chủ đơn đồng ý nhận hàng đổi cùng sản phẩm.','approved_resolution'=>'exchange'];
    rejects(fn()=>$service->process($key,'approve',$staff,$approval),'chủ đơn');
    $service->process($key,'approve',$staff,$approval+['resolution_consent'=>'1']);
    $service->process($key,'await_return',$staff);
    $service->process($key,'receive',$staff,['note'=>'Đã kiểm tra hàng','restock'=>'no']);
    $service->process($key,'manual_exchange',$staff,['note'=>'Nhân viên liên hệ về trường hợp chênh lệch.']);
    $row=$db->order_aftercare->findOne(['_id'=>$key]);
    check($row['status']==='exchange_manual' && $row['resolution']==='exchange' && $row['refund_amount']===0,'Manual exchange routed to refund');
});

testCase('Payment callbacks cannot overwrite refunds or duplicate an existing payment',function() use($db) {
    foreach (['vnpay','bank_transfer_qr'] as $method) {
        $o=fixture();$id=$o['ma_hoa_don'];
        $db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['hinh_thuc_thanh_toan'=>$method,'payment_status'=>'refunded','status_thanh_toan'=>'Đã hoàn tiền','commerce_refunded_amount'=>475000]]);
        $model=new HoaDon($db);
        $result=$method==='vnpay'?$model->updateVnpayPaymentStatus($id,'paid','REPEATED-PAID'):$model->markPaidByTransfer($id,475000,'REPEATED-PAID');
        check(!empty($result['already_paid']),'Refund callback not recognized as settled');
        check($db->hoa_don->findOne(['ma_hoa_don'=>$id])['payment_status']==='refunded','Refund was overwritten');
        if ($method==='vnpay') $model->updateVnpayPaymentStatus($id,'failed');
        check($db->hoa_don->findOne(['ma_hoa_don'=>$id])['payment_status']==='refunded','Late failure overwrote refund');
    }
});

testCase('Late authenticated payments keep cancellation and create one pending refund',function() use($db,$service,$staff) {
    foreach (['vnpay','bank_transfer_qr'] as $method) {
        $o=fixture('pending',false);$id=$o['ma_hoa_don'];
        $db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['hinh_thuc_thanh_toan'=>$method]]);
        $service->transition($id,'cancelled','Khách hủy trước khi chuyển khoản',$staff);
        $model=new HoaDon($db);$ref='LATE-'.$id;
        for ($i=0;$i<2;$i++) $result=$method==='vnpay'?$model->updateVnpayPaymentStatus($id,'paid',$ref):$model->markPaidByTransfer($id,475000,$ref);
        $updated=$db->hoa_don->findOne(['ma_hoa_don'=>$id]);
        check(CommercePolicy::status($updated['trang_thai'])==='cancelled' && $updated['payment_status']==='paid','Late payment revived or lost payment');
        check($db->order_aftercare->countDocuments(['_id'=>'cancel:'.$id])===1,'Late payment missing/duplicated refund');
        check($db->san_pham->findOne(['ma_san_pham'=>$o['sku']])['so_luong_ton_kho']===20,'Late payment changed restored stock');
    }
});

testCase('SupportKnowledge invalidates same-process cache when authored content changes',function() {
    $path=tempnam(sys_get_temp_dir(),'commerce-policy-');
    try {
        $data=json_decode(file_get_contents(dirname(__DIR__,2).'/app/content/support.json'),true,512,JSON_THROW_ON_ERROR);
        file_put_contents($path,json_encode($data,JSON_UNESCAPED_UNICODE));
        $first=new SupportKnowledge($path);check(str_contains($first->article('doi-tra')['answer'],'7'),'Initial policy not loaded');
        $data['commerce_policy']['return_days']=14;$data['version']='test-reloaded';
        foreach ($data['articles'] as &$article) if ($article['slug']==='hoan-tien') $article['answer']='Nội dung thử nghiệm mới, không phải chính sách cửa hàng.';
        unset($article);file_put_contents($path,json_encode($data,JSON_UNESCAPED_UNICODE));
        $second=new SupportKnowledge($path);
        check($second->data()['version']==='test-reloaded','Old cached policy version');
        check($second->article('hoan-tien')['answer']==='Nội dung thử nghiệm mới, không phải chính sách cửa hàng.','Old cached policy answer');
        check(str_contains($second->article('doi-tra')['answer'],'14'),'Policy value token not refreshed');
    } finally {if (is_file($path)) unlink($path);}
});

echo json_encode(['results'=>$results,'database'=>$name],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
exit(count(array_filter($results,fn($r)=>$r['status']==='FAIL'))?1:0);
