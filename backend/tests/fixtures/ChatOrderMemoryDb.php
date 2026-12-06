<?php
// In-memory Mongo subset for checkout contracts; never opens a connection.
final class ChatOrderMemoryDb
{
    private array $collections=[];
    public function __get(string $name): ChatOrderMemoryCollection { return $this->collections[$name] ??= new ChatOrderMemoryCollection(); }
}
final class ChatOrderMemoryCollection
{
    public array $docs=[], $queries=[];
    public function insertOne(array $document): void { $this->docs[]=$document; }
    public function find(array $filter=[],array $options=[]): ArrayIterator
    {
        $this->queries[]=$filter;
        return new ArrayIterator(array_values(array_filter($this->docs,fn($row)=>$this->matches($row,$filter))));
    }
    public function findOne(array $filter,array $options=[]): ?array { foreach($this->find($filter,$options) as $row)return $row;return null; }
    private function value(array $row,string $path) { $value=$row;foreach(explode('.',$path) as $part)$value=is_array($value)?($value[$part]??null):null;return $value; }
    private function matches(array $row,array $filter): bool
    {
        foreach($filter as $key=>$expected){
            if($key==='$or'){if(!array_filter($expected,fn($f)=>$this->matches($row,$f)))return false;continue;}
            if($key==='$and'){foreach($expected as $f)if(!$this->matches($row,$f))return false;continue;}
            $value=$this->value($row,$key);
            if($expected instanceof MongoDB\BSON\Regex){if(!preg_match('~'.str_replace('~','\\~',$expected->getPattern()).'~'.$expected->getFlags(),(string)$value))return false;}
            elseif(is_array($expected))foreach($expected as $op=>$wanted){
                $ok=match($op){'$in'=>in_array($value,$wanted,true),'$nin'=>!in_array($value,$wanted,true),'$ne'=>$value!==$wanted,'$exists'=>($value!==null)===$wanted,default=>throw new RuntimeException('Unsupported fixture operator '.$op)};
                if(!$ok)return false;
            }
            elseif($value!==$expected)return false;
        }
        return true;
    }
    public function updateOne(array $filter,array $update,array $options=[]): object
    {
        foreach($this->docs as &$row){
            if(!$this->matches($row,$filter))continue;
            foreach($update['$set']??[] as $key=>$value)$row[$key]=$value;
            foreach($update['$inc']??[] as $key=>$value)$row[$key]=($row[$key]??0)+$value;
            return new class {public function getMatchedCount():int{return 1;}};
        }
        return new class {public function getMatchedCount():int{return 0;}};
    }
}
