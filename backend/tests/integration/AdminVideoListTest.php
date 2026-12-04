<?php
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') throw new RuntimeException('Local fixture required.');
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/models/ProductVideo.php';
$source = file_get_contents('/var/www/baseline/app/models/ProductVideo.php');
eval(str_replace(['<?php','declare(strict_types=1);','class ProductVideo {'], ['', '', 'class VideoBaseline {'], $source));
$client = new MongoDB\Client(getenv('MONGO_URI'));
$db = $client->selectDatabase('skinsyntax_admin_perf_video_' . bin2hex(random_bytes(6)));
try {
    $campaign = new MongoDB\BSON\ObjectId();
    $db->ai_idol_campaigns->insertOne(['_id'=>$campaign,'name'=>'Fixture program','large'=>str_repeat('x',100000)]);
    $db->san_pham->insertOne(['ma_san_pham'=>'fixture','ten_san_pham'=>'Fixture product',
        'hinh_anh'=>'fixture.webp|' . str_repeat('gallery-unused',10000),'large'=>str_repeat('y',100000)]);
    foreach (['product_video','live_and_product','live_only','unknown'] as $i=>$purpose) {
        $video = new MongoDB\BSON\ObjectId();
        $db->ai_idol_videos->insertOne(['_id'=>$video,'purpose'=>$purpose,'product_page_backfill'=>$i===3,
            'product_id'=>'fixture','created_at'=>new MongoDB\BSON\UTCDateTime(1000+$i), 'duration'=>42,'large'=>str_repeat('z',100000)]);
        $db->ai_idol_segments->insertOne(['video_id'=>(string)$video,'campaign_id'=>(string)$campaign,'product_id'=>'fixture','status'=>'READY','script_text'=>'Fixture script']);
        if ($i%2) $db->ai_product_videos->insertOne(['video_id'=>(string)$video,'title'=>'Fixture published',
            'associated_product_ids'=>['fixture'],'is_published'=>true,'source'=>'auto']);
    }
    $before = (new VideoBaseline($db))->getManageableVideos();
    $after = (new ProductVideo($db))->getManageableVideos();
    if ($before !== $after) throw new RuntimeException('Video list contract changed.');
    if (count($after)!==4 || !$after[3]['product_page_eligible']) throw new RuntimeException('Fixture eligibility failed.');
    echo "PASS video list output parity including legacy backfill and publications\n";
} finally {$client->dropDatabase($db->getDatabaseName());}
