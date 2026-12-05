<?php
declare(strict_types=1);
require_once __DIR__ . '/../services/ContentCmsDomain.php';
require_once __DIR__ . '/../services/ContentNavigationCache.php';
final class ContentArticle {
 public const COLLECTION='content_articles';
 private $db;
 public function __construct($db){$this->db=$db;}
 public function ensureIndexes(): void { /* Compatibility: schema is provisioned only by CLI. */ }
 public function list(array $filter=[],int $page=1,int $perPage=30):array{$page=max(1,$page);$q=trim((string)($filter['q']??''));$f=[];if($q!=='')$f['$or']=[['title'=>new MongoDB\BSON\Regex(preg_quote($q),'i')],['slug'=>new MongoDB\BSON\Regex(preg_quote($q),'i')]];if(($filter['status']??'')!=='')$f['status']=$filter['status'];if(($filter['category_slug']??'')!=='')$f['category_slug']=$filter['category_slug'];$total=$this->db->{self::COLLECTION}->countDocuments($f);$rows=[];foreach($this->db->{self::COLLECTION}->find($f,['sort'=>['updated_at'=>-1],'skip'=>($page-1)*$perPage,'limit'=>min(100,$perPage)])as$d)$rows[]=(array)$d;return['items'=>$rows,'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/max(1,$perPage)))];}
 private function publicFilter(): array {
  return ['status' => 'published', 'published_at' => ['$lte' => new MongoDB\BSON\UTCDateTime()]];
 }
 public function publicList(int $page = 1, int $perPage = 12, string $category = ''): array {
  $filter = $this->publicFilter();
  if ($category !== '') $filter['category_slug'] = $category;
  return $this->listWithFilter($filter, $page, $perPage);
 }
 public function publicTopics(): array {
  return ContentNavigationCache::read('topics', function (): array {
  $collection = $this->db->{self::COLLECTION};
  $slugs = $collection->distinct('category_slug', $this->publicFilter());
  $names = [
   'skin-knowledge' => 'Kiến thức làn da',
   'ingredients' => 'Thành phần mỹ phẩm',
   'skin-care' => 'Hướng dẫn chăm sóc da',
   'routine' => 'Routine skincare',
   'product-selection' => 'Chọn sản phẩm',
  ];
  foreach ($this->db->content_categories->find(['slug' => ['$in' => $slugs], 'is_active' => ['$ne' => false]]) as $category) {
   $names[(string)$category['slug']] = (string)$category['name'];
  }
  return array_intersect_key($names, array_flip(array_filter($slugs, 'is_string')));
  });
 }
 public function hasPublished(): bool {
  return ContentNavigationCache::read('published', fn(): bool =>
   $this->db->{self::COLLECTION}->findOne($this->publicFilter(), ['projection' => ['_id' => 1]]) !== null);
 }
 private function listWithFilter(array $f,int $page,int $perPage):array{$page=max(1,$page);$total=$this->db->{self::COLLECTION}->countDocuments($f);$rows=[];foreach($this->db->{self::COLLECTION}->find($f,['sort'=>['published_at'=>-1,'updated_at'=>-1],'skip'=>($page-1)*$perPage,'limit'=>$perPage])as$d)$rows[]=(array)$d;return['items'=>$rows,'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/max(1,$perPage)))];}
 public function findBySlug(string $slug,bool $public=true):?array{$f=['slug'=>ContentCmsDomain::slug($slug)];if($public)$f['$and']=[['status'=>'published'],['published_at'=>['$lte'=>new MongoDB\BSON\UTCDateTime()]]];$d=$this->db->{self::COLLECTION}->findOne($f);return$d?(array)$d:null;}
 public function find(string $id):?array{if(!preg_match('/^[a-f0-9]{24}$/i',$id))return null;$d=$this->db->{self::COLLECTION}->findOne(['_id'=>new MongoDB\BSON\ObjectId($id)]);return$d?(array)$d:null;}
 public function save(array $data,?string $id=null):array{
  $id=$id!==null&&trim($id)!==''?trim($id):null;
  $data['slug']=ContentCmsDomain::slug((string)(($data['slug']??'')!==''?$data['slug']:($data['title']??'')));$data['body_html']=ContentCmsDomain::sanitizeHtml((string)($data['body_html']??''));$data['status']='draft';
  $products=array_map('strval',(array)($data['related_product_ids']??[]));$validProducts=[];if($products){$values=[];foreach($products as $product){$values[]=ctype_digit($product)?(int)$product:$product;}foreach($this->db->san_pham->find(['ma_san_pham'=>['$in'=>$values]],['projection'=>['ma_san_pham'=>1]])as$product)$validProducts[]=(string)$product['ma_san_pham'];}
  $categories=ContentCmsDomain::CATEGORIES;foreach($this->db->content_categories->find(['is_active'=>['$ne'=>false]],['projection'=>['slug'=>1]])as$category)$categories[]=(string)($category['slug']??'');$validation=ContentCmsDomain::validateArticle($data,[], $validProducts,array_values(array_unique($categories)));if(!$validation['ok'])return['ok'=>false,'errors'=>$validation['errors']];
  $slugFilter=['slug'=>$data['slug']];if($id!=='')$slugFilter['_id']=['$ne'=>new MongoDB\BSON\ObjectId($id)];if($this->db->{self::COLLECTION}->findOne($slugFilter,['projection'=>['_id'=>1]]))return['ok'=>false,'errors'=>['slug'=>'duplicate']];
  $data['related_product_ids']=$validProducts;$data['updated_at']=new MongoDB\BSON\UTCDateTime();$now=$data['updated_at'];
  try { if($id!==''){if(!preg_match('/^[a-f0-9]{24}$/i',$id))return['ok'=>false,'errors'=>['id'=>'invalid']];$r=$this->db->{self::COLLECTION}->updateOne(['_id'=>new MongoDB\BSON\ObjectId($id)],['$set'=>$data]);ContentNavigationCache::invalidate();return['ok'=>$r->getMatchedCount()===1,'id'=>$id,'document'=>$data];}$data['created_at']=$now;$r=$this->db->{self::COLLECTION}->insertOne($data);ContentNavigationCache::invalidate();return['ok'=>$r->isAcknowledged(),'id'=>(string)$r->getInsertedId(),'document'=>$data];}catch(\Throwable $e){if((int)$e->getCode()===11000)return['ok'=>false,'errors'=>['slug'=>'duplicate']];throw $e;}
 }
 public function transition(string $id,string $to,string $role):bool{$d=$this->db->{self::COLLECTION}->findOne(['_id'=>new MongoDB\BSON\ObjectId($id)]);if(!$d||!ContentCmsDomain::canTransition((string)($d['status']??'draft'),$to,$role))return false;$set=['status'=>$to,'updated_at'=>new MongoDB\BSON\UTCDateTime()];if($to==='published'){$set['published_at']=new MongoDB\BSON\UTCDateTime();}$this->db->{self::COLLECTION}->updateOne(['_id'=>$d['_id']],['$set'=>$set]);ContentNavigationCache::invalidate();return true;}
}
