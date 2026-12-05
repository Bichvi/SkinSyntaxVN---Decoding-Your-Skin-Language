<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/models/QuanTri.php';
$lines=new class {
 public function aggregate(array $pipeline):ArrayIterator {
  if(array_keys($pipeline[0])!==['$match'] || ($pipeline[1]['$project']??[])!==['_id'=>0,'p'=>'$ma_san_pham','q'=>'$so_luong','a'=>'$don_gia'])throw new RuntimeException('Unexpected wire projection');
  $rows=[];for($i=1;$i<=500;$i++)$rows[]=['p'=>(string)$i,'q'=>1,'a'=>$i];
  $rows[]=['p'=>'500','q'=>'2.8','a'=>'10.9']; // Preserve PHP integer casts per line.
  $rows[]=['p'=>'499','q'=>-3,'a'=>999]; // Negative quantity remains zero.
  $rows[]=['p'=>'','q'=>10,'a'=>100000]; // Missing product remains excluded.
  return new ArrayIterator($rows);
 }
};
$products=new class {
 public array $requests=[];
 public function find(array $filter,array $options):ArrayIterator {
  $ids=$filter['$or'][0]['ma_san_pham']['$in'];$this->requests[]=$ids;$rows=[];
  foreach($ids as $id)if(is_string($id) && $id!=='499')$rows[]=['ma_san_pham'=>$id,'ten_san_pham'=>'Name '.$id];
  return new ArrayIterator($rows);
 }
};
$m=new QuanTri((object)['chi_tiet_hoa_don'=>$lines,'san_pham'=>$products]);
(new ReflectionProperty(QuanTri::class,'allOrdersMemo'))->setValue($m,[['ma_hoa_don'=>1,'trang_thai'=>'completed','ngay_dat'=>'2026-12-01','hinh_thuc_thanh_toan'=>'cod']]);
$rows=$m->getTopProductsByRevenue(8);
$check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
$check(count($rows)===8 && $rows[0]['ma_san_pham']==='500' && $rows[0]['doanh_thu']===520 && $rows[0]['so_don_vi']===3,'revenue and per-line integer/quantity rules are unchanged');
$check($rows[0]['ten_san_pham']==='Name 500' && $rows[1]['ten_san_pham']==='499','selected names and missing-name fallback are preserved');
$check(count($products->requests)===1 && count($products->requests[0])===16,'only eight selected products are hydrated across 500 distinct products');
$rows=$m->getTopProductsByRevenue(30);
$check(count($rows)===30 && count($products->requests[1])===60,'export keeps its requested thirty names');
