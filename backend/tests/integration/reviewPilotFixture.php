<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (getenv('MONGO_URI') !== 'mongodb://127.0.0.1:27105/?directConnection=true' ||
    !preg_match('/^skinsyntax_review_stage_[a-z0-9]+$/D',getenv('MONGO_DB_NAME') ?: '')) exit(2);
function ss_load_env(string $path): void {}
require __DIR__.'/../../app/config/db.php';
require_once __DIR__.'/../../app/models/QuanTri.php';
require_once __DIR__.'/../../app/services/RewardService.php';
if ($db->getDatabaseName()!==getenv('MONGO_DB_NAME') || $db->command(['hello'=>1])->toArray()[0]['setName'] !== 'reviewStage') exit(3);
$mode = $argv[1] ?? '';
putenv('REVIEW_INVITATION_BATCH_ID=' . (getenv('REVIEW_INVITATION_BATCH_ID') ?: 'pilot-stage'));
$model = new DanhGia($db);
$key = $model->reviewPurchaseKey('883','8813');
$now = new MongoDB\BSON\UTCDateTime();
$service = new ReviewInvitationDelivery($db);
$clock = new DateTimeImmutable('2026-11-28 10:00:00',new DateTimeZone('Asia/Ho_Chi_Minh'));
if (in_array($mode,['review-xu','video-xu'],true) && getenv('REVIEW_STAGE_START_AT')) {
    $delay = (float)getenv('REVIEW_STAGE_START_AT')-microtime(true);
    if ($delay > 0 && $delay < 20) usleep((int)($delay*1000000));
}
if ($mode==='seed') {
    if (count(iterator_to_array($db->listCollectionNames()))) exit(4);
    $pwd = getenv('SS_REVIEW_FIXTURE_PASSWORD');
    if (!$pwd) exit(2);
    $hash = password_hash($pwd,PASSWORD_BCRYPT);
    foreach ([81=>'buyer',82=>'empty'] as $id=>$label) {
        $profile=['email'=>$label.'@review-staging.test','ho_ten'=>'Staging '.$id,'is_test_account'=>true];
        $db->khach_hang->insertOne($profile+['ma_kh'=>$id]);
        $db->nguoidung->insertOne($profile+['id'=>$id,'mat_khau'=>$hash]);
    }
    $db->nhan_vien->insertOne(['ma_nv'=>89,'ma_vai_tro'=>1,'email'=>'admin@review-staging.test','ho_ten'=>'Admin staging','mat_khau'=>$hash]);
    $db->san_pham->insertOne(['ma_san_pham'=>990001,'ten_san_pham'=>'Sản phẩm staging','trang_thai'=>'active','gia_ban'=>39000,
        'so_luong_ton_kho'=>20,'diem_danh_gia'=>4.8,'so_luong_danh_gia'=>298,
        'mo_ta'=>"<style>.fixture-css{color:red}</style><p>Mô tả kiểm thử.</p><p>Công dụng: Đặc điểm trong fixture.</p>\nBảo quản: Đậy kín.\nLưu ý: Đọc nhãn.\nThành phần: Thành phần fixture.\nHướng dẫn sử dụng: Làm theo nhãn fixture.",
        'hdsd'=>"Hướng dẫn sử dụng\n• Làm theo nhãn fixture.\nHướng dẫn sử dụng\n• Làm theo nhãn fixture."]);
    foreach ([990002=>[0,0],990003=>[4.8,298],990004=>[0,0],990005=>[5,1]] as $sku=>[$rating,$count]) {
        $db->san_pham->insertOne(['ma_san_pham'=>$sku,'ten_san_pham'=>'Sản phẩm kiểm thử thống kê',
            'trang_thai'=>'active','gia_ban'=>39000,'so_luong_ton_kho'=>20,
            'diem_danh_gia'=>$rating,'so_luong_danh_gia'=>$count]);
    }
    foreach ([990002=>[4],990005=>[5,5]] as $sku=>$ratings) {
        foreach ($ratings as $index=>$stars) {
            $db->danh_gia->insertOne(['ma_san_pham'=>$sku,'ma_danh_gia'=>$sku*10+$index,
                'so_sao'=>$stars,'tieu_de'=>'Nhận xét kiểm thử thống kê','trang_thai'=>'hien_thi']);
        }
    }
    $lines=[];
    foreach ([1=>'completed',2=>'completed',3=>'completed',4=>'cancelled',5=>'shipping',6=>'completed',7=>'completed',8=>'completed',9=>'completed'] as $n=>$status) {
        $order=880+$n; $line=8810+$n;
        $db->hoa_don->insertOne(['ma_hoa_don'=>$order,'ma_kh'=>$order === 883 ? 82 : 81,'trang_thai'=>$status,'ngay_dat'=>new MongoDB\BSON\UTCDateTime($clock->modify('-61 days')),
            'ngay_hoan_thanh'=>new MongoDB\BSON\UTCDateTime($clock->modify('-60 days')),'hinh_thuc_thanh_toan'=>'cod','tong_tien'=>39000]);
        $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don'=>$order,'id'=>$line,'ma_san_pham'=>990001,'so_luong'=>1,'don_gia'=>39000]);
        $lines[]=['customer_id'=>81,'order_id'=>(string)$order,'order_item_id'=>(string)$line,'product_id'=>'990001'];
    }
    $db->review_invitation_batches->insertOne(['_id'=>'pilot-stage','active'=>true,'policy_version'=>'v1','lines'=>$lines]);
    $db->reward_xu_ledger->insertOne(['ma_kh'=>82,'date_vn'=>RewardRules::dateVn(time()),'amount_xu'=>250,'source_key'=>'historical']);
    $db->danh_gia_san_pham->insertOne(['_id'=>$key,'ma_khach_hang'=>82,'review_source'=>'customer_order','ma_san_pham'=>'990001',
        'ma_hoa_don'=>883,'ma_chi_tiet_hoa_don'=>8813,'ma_danh_gia'=>888,'ngay_danh_gia'=>$now,'xu_reward_status'=>'pending',
        'so_sao'=>3,'tieu_de'=>'Nhận xét fixture có sẵn','trang_thai'=>'hien_thi']);
    foreach ([1,2,3] as $sample) {
        $db->danh_gia->insertOne(['ma_san_pham'=>990001,'ma_danh_gia'=>900+$sample,
            'ngay_danh_gia'=>'2025-01-0'.$sample,'so_sao'=>3,
            'tieu_de'=>'Nhận xét fixture phân trang '.$sample,'trang_thai'=>'hien_thi']);
    }
 } elseif ($mode==='edges') {
    // Separate freshly seeded database. Legacy hold and missing date remain independently observable.
    $db->hoa_don->updateOne(['ma_hoa_don'=>888],['$unset'=>['ngay_hoan_thanh'=>'']]);
    $db->danh_gia->insertOne(['ma_kh'=>81,'ma_san_pham'=>990001,'ma_hoa_don'=>889,'so_sao'=>4]);
    $assert = static function ($ok,$label) { if (!$ok) throw new RuntimeException($label); echo 'PASS '.$label.PHP_EOL; };
    $assert($service->process('pilot-stage',81,'prepare',$clock)===4,'missing timestamp and partially linked legacy held');
    $assert($service->process('pilot-stage',81,'publish',$clock)===4,'four independent eligible items published');
    $assert($service->action(81,$model->reviewPurchaseKey('881','8811'),'990001','view'),'view without review');
    $assert($service->action(81,$model->reviewPurchaseKey('882','8812'),'990001','dismiss'),'dismiss without review');
    $assert(!$service->action(82,$model->reviewPurchaseKey('886','8816'),'990001','dismiss'),'other owner rejected');
    $assert($service->process('pilot-stage',81,'publish',$clock->modify('+7 days'))===2,'reminder excludes viewed and dismissed purchases');
    $service->setPreference(81,false);
    (new ProductReviewInvitations($db))->inviteCompletedOrder(888);
    $assert($db->review_invitations->countDocuments([])===4,'muted completion hook leaves invitation count unchanged');
} elseif ($mode==='prepare' || $mode==='publish') {
    echo $service->process('pilot-stage',81,$mode,isset($argv[2]) ? $clock->modify($argv[2]) : $clock),PHP_EOL;
 } elseif ($mode==='mute' || $mode==='unmute') {
    $service->setPreference(81,$mode==='unmute');
    if ($mode==='mute') $service->process('pilot-stage',81,'prepare',$clock,881);
} elseif ($mode==='review-xu') {
    echo (new ProductReviewReward($db))->settle($key,82),PHP_EOL;
} elseif ($mode==='video-xu') {
    $res=(new RewardService($db))->awardVideoXu(['customer_id'=>'82','customer_email'=>'empty@review-staging.test'],['reward_xu'=>100,'campaign_id'=>'race'],'stage');
    echo json_encode($res),PHP_EOL;
 } elseif ($mode==='verify-policy') {
    $expect = static function ($actual,$expected,$name) {
        if ($actual !== $expected) throw new RuntimeException($name.' expected '.json_encode($expected).' got '.json_encode($actual));
        echo 'PASS '.$name.PHP_EOL;
    };
    $emit = static fn ($date) => $service->process('pilot-stage',81,'publish',$date);
    $expect($emit($clock->modify('+6 days 23 hours')),0,'before seven days');
    $service->setPreference(81,false);
    $expect($emit($clock->modify('+7 days')),0,'muted suppresses delivery');
    $expect($service->process('pilot-stage',81,'prepare',$clock->modify('+7 days')),0,'muted prevents prepare');
    $service->setPreference(81,true);
    $expect($emit($clock->modify('+7 days')->setTime(8,59)),0,'before 09:00');
    $expect($emit($clock->modify('+7 days')->setTime(20,0)),0,'at 20:00');
    $expect($emit($clock->modify('+30 days')),0,'at day 30');
    $expect($emit($clock->modify('+7 days')),1,'one untouched line reminded');
    $expect($emit($clock->modify('+14 days')),0,'no second reminder');
    $expect($db->review_invitation_events->countDocuments([]),2,'two grouped events across six lines');
    $expect($db->review_invitations->countDocuments(['reminded_at'=>['$exists'=>true]]),1,'five reviewed lines suppressed');
    $expect($db->danh_gia_san_pham->countDocuments(['ma_khach_hang'=>81,'xu_reward_status'=>'disabled']),5,'off-period permanently ineligible');
    putenv('PRODUCT_REVIEW_XU_ENABLED=1');
    $disabledKey = $model->reviewPurchaseKey('881','8811');
    $expect((new ProductReviewReward($db))->settle($disabledKey,81),0,'retry after re-enable skips disabled review');
    putenv('PRODUCT_REVIEW_XU_ENABLED=0');
    $expect($db->reward_xu_ledger->countDocuments(['ma_kh'=>81]),0,'buyer received zero Xu');
    $nowMillis = (int)(string)$now;
    $old = new MongoDB\BSON\UTCDateTime($nowMillis-35*86400000);
    // Two mature invitations, one response inside the window and another outside.
    foreach ([881,882] as $order) {
        $key = $model->reviewPurchaseKey((string)$order,(string)($order+7930));
        $db->review_invitations->updateOne(['_id'=>$key],['$set'=>['account_sent_at'=>$old]]);
        if ($order===881) $db->danh_gia_san_pham->updateOne(['_id'=>$key],['$set'=>['ngay_danh_gia'=>new MongoDB\BSON\UTCDateTime($nowMillis-34*86400000)]]);
    }
    $report = new ProductReviewInvitations($db);
    foreach (['','reviewed','dismissed'] as $filter) {
        $kpi=$report->summary('990001',$filter,null,null);
        $expect([$kpi['mature'],$kpi['received'],$kpi['rate'],$kpi['immature']],[2,1,50,4],'fixed cohort '.($filter ?: 'all'));
    }
 } elseif ($mode==='verify-paused') {
    $active = $db->review_invitation_batches->findOne(['_id'=>'pilot-stage'])['active'];
    $rows = (new ProductReviewInvitations($db))->pendingItems(81);
    $reviewCount = $db->danh_gia_san_pham->countDocuments(['ma_khach_hang'=>81]);
    if ($active || count($rows)!==1 || in_array('sent',array_column($rows,'state'),true) || $reviewCount!==5 ||
        $db->review_invitation_events->countDocuments([])!==2 || $service->process('pilot-stage',81,'publish',$clock->modify('+15 days'))!==0) {
        throw new RuntimeException('Pause did not preserve purchase rights or suppress delivery.');
    }
    echo "PASS paused batch hides notices, retains purchase right and five reviews, no new event.\n";
} elseif ($mode==='check') {
    $protected=[];
    foreach (['hoa_don','chi_tiet_hoa_don','san_pham'] as $collection) {
        $projection = $collection==='san_pham' ? ['ma_san_pham'=>1,'diem_danh_gia'=>1,'so_luong_danh_gia'=>1,'gia_ban'=>1,'so_luong_ton_kho'=>1] : [];
        $protected[$collection]=hash('sha256',json_encode($db->{$collection}->find([],['sort'=>['_id'=>1],'projection'=>$projection])->toArray(),JSON_THROW_ON_ERROR));
    }
    echo json_encode(['protected'=>$protected,'invites'=>$db->review_invitations->countDocuments([]),'sent'=>$db->review_invitations->countDocuments(['account_sent_at'=>['$exists'=>true]]),
        'displayed'=>$db->review_invitations->countDocuments(['first_displayed_at'=>['$exists'=>true]]),'viewed'=>$db->review_invitations->countDocuments(['account_seen_at'=>['$exists'=>true]]),
        'dismissed'=>$db->review_invitations->countDocuments(['dismissed_at'=>['$exists'=>true]]),'reviewed'=>$db->review_invitations->countDocuments(['reviewed_at'=>['$exists'=>true]]),
        'reminded'=>$db->review_invitations->countDocuments(['reminded_at'=>['$exists'=>true]]),'groups'=>$db->review_invitation_events->countDocuments([]),
        'buyer_xu'=>(new RewardLedger($db,false))->sumXu(81),'race_xu'=>(new RewardLedger($db,false))->sumXu(82),
        'race_rows'=>$db->reward_xu_ledger->countDocuments(['ma_kh'=>82]),'disabled'=>$db->danh_gia_san_pham->countDocuments(['xu_reward_status'=>'disabled']),
        'buyer_reviews'=>$db->danh_gia_san_pham->countDocuments(['ma_khach_hang'=>81])]),PHP_EOL;
} else exit(2);
