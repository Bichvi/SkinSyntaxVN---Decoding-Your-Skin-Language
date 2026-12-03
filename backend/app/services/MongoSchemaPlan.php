<?php
declare(strict_types=1);

/** Offline schema definitions and read-only preflight. Never used by HTTP. */
final class MongoSchemaPlan {
    public static function localTarget(string $uri,string $database,string $environment): void {
        $parsed=parse_url($uri);
        if(!in_array($environment,['local','test'],true)
            ||($parsed['scheme']??'')!=='mongodb'
            ||!in_array($parsed['host']??'',['mongodb','skinsyntax-mongo','localhost','127.0.0.1','::1'],true)
            ||isset($parsed['user'])||isset($parsed['pass'])
            ||isset($parsed['query'])||isset($parsed['fragment'])
            ||!preg_match('/^[a-zA-Z0-9_]{1,60}$/D',$database)) {
            throw new RuntimeException('Explicit credential-free local/test target required; remote/production targets are refused');
        }
    }
    public static function definitions(): array {
        $specs=json_decode(file_get_contents(__DIR__.'/../../schema/mongodb-indexes.json'),true,512,JSON_THROW_ON_ERROR);
        foreach($specs as &$spec) {
            $spec['options']=$spec['options']??[];
            if(($spec['options']['expireAfterSeconds']??null)==='$PRODUCT_EVENTS_RETENTION_DAYS') {
                $days=filter_var(getenv('AI_IDOL_PRODUCT_EVENTS_RETENTION_DAYS')?:'120',FILTER_VALIDATE_INT);
                if($days===false||$days<1||$days>3650)throw new RuntimeException('Invalid event retention days');
                $spec['options']['expireAfterSeconds']=$days*86400;
            }
        }
        return $specs;
    }
    private static function canonical($value) {
        if(is_object($value))$value=(array)$value;
        if(!is_array($value))return $value;
        if(!array_is_list($value))ksort($value);
        foreach($value as &$item)$item=self::canonical($item);
        return $value;
    }
    public static function equivalent(array $index,array $spec,?array $defaultCollation=null): bool {
        if((array)$index['key']!==$spec['keys'])return false;
        $actual=$index;$desired=$spec['options']??[];
        foreach(['v','ns','key','name','background','buildUUID'] as $field)unset($actual[$field]);
        unset($desired['name'],$desired['background']);
        foreach(['unique','sparse','hidden'] as $field) {
            $actual[$field]=(bool)($actual[$field]??false);$desired[$field]=(bool)($desired[$field]??false);
        }
        if($defaultCollation!==null)$desired['collation']=$desired['collation']??$defaultCollation;
        // Collation v is server metadata, not an application option.
        if(isset($actual['collation'])){$actual['collation']=(array)$actual['collation'];unset($actual['collation']['version']);}
        if(isset($desired['collation'])){$desired['collation']=(array)$desired['collation'];unset($desired['collation']['version']);}
        return self::canonical($actual)===self::canonical($desired);
    }
    public static function plan(MongoDB\Database $db,array $specs): array {
        $existing=[];$collations=[];
        foreach($db->listCollections() as $info)$collations[$info->getName()]=(array)($info->getOptions()['collation']??[]);
        $plan=[];
        foreach($specs as $spec) {
            $name=$spec['collection'];
            if(!isset($existing[$name])) {
                try{$existing[$name]=array_map(static fn($i)=>(array)$i->__debugInfo(),iterator_to_array($db->$name->listIndexes(),false));}
                catch(MongoDB\Driver\Exception\CommandException $e){if($e->getCode()!==26)throw $e;$existing[$name]=[];}
            }
            $state='missing';$conflicts=[];
            foreach($existing[$name] as $index) {
                if(self::equivalent($index,$spec,($collations[$name]??[])?:null)){$state='present';break;}
                if((array)$index['key']===$spec['keys']||($index['name']??null)===($spec['options']['name']??false)) {
                    $state='conflict';$conflicts[]=$index;
                }
            }
            $row=$spec+['state'=>$state,'conflicting_indexes'=>$conflicts];
            if($name==='customer_vouchers'&&$spec['keys']===['campaign_id'=>1,'customer_id'=>1,'claim_seq'=>1]) {
                foreach($existing[$name] as $index)if((array)$index['key']===['campaign_id'=>1,'customer_id'=>1]&&!empty($index['unique'])) {
                    // This constraint prevents repeat claim slots even if the new
                    // three-field index exists. Provisioning must not silently pass it.
                    $row['state']='legacy_migration_required';
                }
            }
            if($state==='missing'&&!empty($spec['options']['unique'])) {
                $match=$spec['options']['partialFilterExpression']??[];
                if(!empty($spec['options']['sparse'])) {
                    $exists=['$or'=>array_map(static fn($k)=>[$k=>['$exists'=>true]],array_keys($spec['keys']))];
                    $match=$match?['$and'=>[$match,$exists]]:$exists;
                }
                $group=[];foreach(array_keys($spec['keys']) as $field)$group[str_replace('.','_',$field)]='$'.$field;
                $rows=$db->$name->aggregate([['$match'=>(object)$match],['$group'=>['_id'=>$group,'n'=>['$sum'=>1]]],['$match'=>['n'=>['$gt'=>1]]],['$limit'=>1]])->toArray();
                if($rows)$row['state']='duplicates';
                // Multi-key uniqueness requires operator review; do not guess array semantics.
                $arrays=['$or'=>array_map(static fn($k)=>[$k=>['$type'=>'array']],array_keys($spec['keys']))];
                if($db->$name->findOne(['$and'=>[(object)$match,$arrays]],['projection'=>['_id'=>1]]))$row['state']='multikey_review';
            }
            if($state==='missing'&&isset($spec['options']['expireAfterSeconds'])) {
                $cutoff=new MongoDB\BSON\UTCDateTime((int)((microtime(true)-(int)$spec['options']['expireAfterSeconds'])*1000));
                if($db->$name->findOne([array_key_first($spec['keys'])=>['$lt'=>$cutoff]],['projection'=>['_id'=>1]])) {
                    // Adding TTL could delete existing data asynchronously. Never
                    // treat a confirmation to create indexes as permission to delete it.
                    $row['state']='ttl_expired_data_review';
                }
            }
            $plan[]=$row;
        }
        return $plan;
    }
}
