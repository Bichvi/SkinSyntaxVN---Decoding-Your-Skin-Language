<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/models/SanPham.php';
$collection=new class {
 public array $options=[];
 public function countDocuments(array $filter):int{return 1;}
 public function find(array $filter,array $options):ArrayIterator {
  $this->options=$options;
  $doc=['ma_san_pham'=>1,'ten_san_pham'=>'Fixture','gia_ban'=>150,'gia_thi_truong'=>200,
   'link_hinh_anh'=>'https://example.test/first.webp | https://example.test/fallback.webp',
   'so_luong_kho'=>0,'status'=>'active','mo_ta'=>'Full detail body','thanh_phan'=>'Full ingredients'];
  $p=$options['projection']??null;
  if($p!==null)$doc=in_array(1,$p,true)?array_intersect_key($doc,$p):array_diff_key($doc,$p);
  return new ArrayIterator([$doc]);
 }
};
$model=new SanPham((object)['san_pham'=>$collection]);
$check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
$old=$model->paginate(1,24,'','','','',true)['items'][0];
$new=$model->paginateCatalogCards(1,24,'','','','default')['items'][0];
foreach(['id','ten_san_pham','gia_ban','gia_thi_truong','link_hinh_anh','is_available','ton_kho_hien_thi','status'] as $field)$check(($old[$field]??null)===($new[$field]??null),'card preserves '.$field);
$check(!isset($new['thanh_phan']) && !isset($new['mo_ta']),'card excludes unused long fields');
$check($new['is_available']===false && $new['so_luong_ton_kho']===0,'legacy stock alias still disables buying');
$admin=$model->paginate(1,24)['items'][0];
$check($admin['mo_ta']==='Full detail body' && $admin['thanh_phan']==='Full ingredients','admin pagination retains full documents');
(new ReflectionProperty(SanPham::class,'brandLookupMap'))->setValue(null, []);
$pipe=$model->buildRankedSearchPipeline(['x'=>1],['serum'],24,24,SanPham::CARD_PROJECTION);
$check(array_keys($pipe[0])===['$match'] && array_keys($pipe[1])===['$addFields'],'ranking sees original fields before projection');
$facet=$pipe[count($pipe)-1]['$facet'];
$check($facet['total']===[['$count'=>'n']] && $facet['items'][2]===['$project'=>SanPham::CARD_PROJECTION],'ranking projects cards only after skip/limit and preserves total');
