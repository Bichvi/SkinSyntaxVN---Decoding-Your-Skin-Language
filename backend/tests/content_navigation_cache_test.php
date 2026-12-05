<?php
// Mongo-free contract fixture: metadata reuse, publication filters and write invalidation.
if (PHP_SAPI !== 'cli') exit(2);
require __DIR__.'/../vendor/autoload.php';
class CacheService {
    public static array $entries=[];
    public static bool $available=true;
    public static int $invalidations=0;
    public static function getInstance(): self { return new self(); }
    public function rememberPublicData(string $key,int $fresh,int $stale,callable $load): array {
        if ($fresh!==30 || $stale!==120 || !str_starts_with($key,'catalog:cms:')) throw new RuntimeException('Unexpected cache boundary');
        if (!self::$available) return $load();
        return self::$entries[$key] ??= $load();
    }
    public function deleteByPattern(string $pattern): int {
        if ($pattern!=='catalog:cms:*') throw new RuntimeException('Unrelated invalidation');
        self::$invalidations++;$count=count(self::$entries);self::$entries=[];return $count;
    }
}
require __DIR__.'/../app/models/ContentArticle.php';
require __DIR__.'/../app/models/ContentCategory.php';
class NavigationCollection {
    public int $reads=0;
    public array $documents=[];
    public function __construct(private bool $articles) {}
    private function matches(array $d,array $f): bool {
        if (is_array($f['slug']??null)) {
            if (!in_array($d['slug']??'', $f['slug']['$in']??[], true)) return false;
        } elseif (isset($f['slug']) && ($d['slug']??'')!==$f['slug']) return false;
        if (isset($f['_id']) && !is_array($f['_id']) && (string)$d['_id']!==(string)$f['_id']) return false;
        if (is_array($f['_id']??null) && isset($f['_id']['$ne']) && (string)$d['_id']===(string)$f['_id']['$ne']) return false;
        if (isset($f['status']) && ($d['status']??'')!==$f['status']) return false;
        if (isset($f['published_at']['$lte']) && (int)(string)($d['published_at']??0)>(int)(string)$f['published_at']['$lte']) return false;
        return true;
    }
    public function find(array $filter,array $options=[]): ArrayIterator {
        $this->reads++;return new ArrayIterator(array_values(array_filter($this->documents,fn($d)=>$this->matches($d,$filter))));
    }
    public function findOne(array $filter,array $options=[]): ?array { return $this->find($filter,$options)->getArrayCopy()[0]??null; }
    public function distinct(string $field,array $filter): array { return array_values(array_unique(array_column($this->find($filter)->getArrayCopy(),$field))); }
    public function updateOne(array $filter,array $update,array $options=[]): object {
        $matched=false;
        foreach($this->documents as &$d)if($this->matches($d,$filter)){$d=array_replace($d,$update['$set']);$matched=true;break;}
        unset($d);
        if(!$matched && !empty($options['upsert']))$this->documents[]=$update['$set'];
        return new class($matched){public function __construct(private bool $matched){}public function getMatchedCount(): int{return (int)$this->matched;}};
    }
}
$articles=new NavigationCollection(true);$categories=new NavigationCollection(false);
$db=(object)['content_articles'=>$articles,'content_categories'=>$categories];
$model=new ContentArticle($db);
$check=static function(bool $ok,string $name):void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
$check(!$model->hasPublished() && !$model->hasPublished() && $articles->reads===1,'empty publication result is cached');
$check($model->publicTopics()===[] && $model->publicTopics()===[] && $articles->reads===2,'empty topics are cached');
$id='000000000000000000000001';
$articles->documents[]=['_id'=>new MongoDB\BSON\ObjectId($id),'slug'=>'fixture','title'=>'Fixture','category_slug'=>'routine','status'=>'pending_review','published_at'=>new MongoDB\BSON\UTCDateTime()];
$check(!$model->transition($id,'published','writer') && CacheService::$invalidations===0,'unauthorized transition preserves authorization and cache');
$check($model->transition($id,'published','admin') && $model->hasPublished(),'publishing invalidates cached empty navigation');
$check(($model->publicTopics()['routine']??'')==='Routine skincare','only published topics appear');
$check((new ContentCategory($db))->save(['slug'=>'routine','name'=>'New label']) && ($model->publicTopics()['routine']??'')==='New label','category edits refresh public labels immediately');
$result=$model->save(['title'=>'Fixture','slug'=>'fixture','category_slug'=>'routine','body_html'=>'<p>Updated</p>'],$id);
$check(!empty($result['ok']) && !$model->hasPublished() && $model->publicTopics()===[],'editing back to draft removes public navigation immediately');
$articles->documents[0]['status']='published';$articles->documents[0]['published_at']=new MongoDB\BSON\UTCDateTime((int)(microtime(true)*1000)+60000);
CacheService::$entries=[];
$check(!$model->hasPublished() && $model->publicTopics()===[],'future publication never appears early');
CacheService::$available=false;$articles->documents[0]['published_at']=new MongoDB\BSON\UTCDateTime(0);
$before=$articles->reads;
$check($model->hasPublished() && $model->hasPublished() && $articles->reads===$before+2,'unavailable cache falls back to current database reads');
