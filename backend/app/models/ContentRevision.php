<?php
declare(strict_types=1);
final class ContentRevision {
 public const COLLECTION='content_article_revisions'; private $db;
 public function __construct($db){$this->db=$db;}
 public function ensureIndexes():void{$this->db->{self::COLLECTION}->createIndex(['article_id'=>1,'created_at'=>-1]);$this->db->{self::COLLECTION}->createIndex(['actor_id'=>1,'created_at'=>-1]);}
 public function append(string $articleId,string $actorId,string $action,array $snapshot,string $from='',string $to=''):void{$this->db->{self::COLLECTION}->insertOne(['article_id'=>$articleId,'actor_id'=>$actorId,'action'=>$action,'from_status'=>$from,'to_status'=>$to,'snapshot_hash'=>hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),'snapshot'=>$snapshot,'created_at'=>new MongoDB\BSON\UTCDateTime()]);}
 public function list(string $articleId):array{return iterator_to_array($this->db->{self::COLLECTION}->find(['article_id'=>$articleId],['sort'=>['created_at'=>-1],'limit'=>100]));}
}
