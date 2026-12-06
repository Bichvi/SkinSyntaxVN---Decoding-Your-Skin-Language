<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/models/QuanTri.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
$orders=new class {
 public array $pipelines=[];
 public array $rows=[
  ['ma_hoa_don'=>1,'trang_thai'=>'completed','tong_tien'=>100,'ngay_dat'=>'2026-12-01'],
  ['ma_hoa_don'=>2,'trang_thai'=>' HoÀN_-THÀNH ','tong_tien'=>'20.9','ngay_dat'=>'2026-12-02'],
  ['ma_hoa_don'=>3,'trang_thai'=>'HOAN-THANH','tong_tien'=>30,'ngay_dat'=>'2026-12-03','hinh_thuc_thanh_toan'=>'qr','status_thanh_toan'=>'','payment_status'=>'paid'],
  ['ma_hoa_don'=>4,'trang_thai'=>'completed','tong_tien'=>40,'ngay_dat'=>'2026-12-04','hinh_thuc_thanh_toan'=>'qr','status_thanh_toan'=>'unpaid'],
  ['ma_hoa_don'=>5,'trang_thai'=>'pending','tong_tien'=>10000,'ngay_dat'=>'2026-12-01'],
  ['ma_hoa_don'=>6,'trang_thai'=>'cancelled','tong_tien'=>9000,'ngay_dat'=>'2026-12-01'],
  ['ma_hoa_don'=>7,'trang_thai'=>'completed','tong_tien'=>500,'ngay_dat'=>'invalid-date'],
 ];
 public function aggregate(array $pipeline):ArrayIterator{
  $this->pipelines[]=$pipeline;$match=$pipeline[0]['$match'];$filter=$match['$and'][1]??$match;
  $states=$filter['trang_thai']['$in']??throw new RuntimeException('Completed-state prefilter missing');
  $project=$pipeline[count($pipeline)-1]['$project'];$out=[];
  foreach($this->rows as $doc){if(!in_array($doc['trang_thai'],$states,true))continue;$r=[];foreach($project as $key=>$field)if(is_string($field)&&array_key_exists(substr($field,1),$doc))$r[$key]=$doc[substr($field,1)];$out[]=$r;}
  return new ArrayIterator($out);
 }
};
$m=new QuanTri((object)['hoa_don'=>$orders]);
(new ReflectionProperty(QuanTri::class,'orderGroupsMemo'))->setValue($m,array_map(static fn($r)=>['_id'=>['trang_thai'=>$r['trang_thai']]],$orders->rows));
$check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
$all=$m->getRevenueByMonth(120);
$check(count($all)===1 && $all[0]['doanh_thu']===150 && $all[0]['so_don']===3,'legacy statuses, integer casts, QR paid fallback and invalid dates retain their rules');
$filter=$orders->pipelines[0][0]['$match']['trang_thai']['$in'];
$check(!in_array('pending',$filter,true)&&!in_array('cancelled',$filter,true),'non-revenue states are excluded before transfer');
$again=$m->getRevenueByMonth(120);
$check($again===$all && count($orders->pipelines)===1,'revenue reads reuse the request snapshot');
$bounded=$m->getRevenueByMonth(120,'2026-12-02','2026-12-02');
$check(count($bounded)===1 && $bounded[0]['doanh_thu']===20 && $bounded[0]['so_don']===1,'date filtering remains authoritative in PHP');
$check(isset($orders->pipelines[1][0]['$match']['$and'][0]['$expr']),'bounded read combines conservative date and completed-state filters');
