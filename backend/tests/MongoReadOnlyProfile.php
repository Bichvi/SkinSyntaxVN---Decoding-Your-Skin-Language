<?php
// Test-only facade. raw() deliberately cannot escape to a writable driver handle.
final class MongoCollectionGuard {
    public static int $blockedWrites=0;
    public function __construct(private MongoDB\Collection $collection) {}
    public function __call(string $method,array $args): mixed {
        if (!in_array($method,['find','findOne','aggregate','countDocuments','estimatedDocumentCount','distinct','listIndexes','getCollectionName','getDatabaseName'],true)) {
            self::$blockedWrites++;throw new RuntimeException('Read-only profile refuses Mongo mutations');
        }
        if ($method==='aggregate') profileAssertReadOnlyPipeline($args[0]??[]);
        return $this->collection->$method(...$args);
    }
}
function profileAssertReadOnlyPipeline($value): void {
    foreach ((array)$value as $key=>$item) {
        if (in_array($key,['$out','$merge'],true)) throw new RuntimeException('Read-only aggregation required');
        if (is_array($item)||is_object($item)) profileAssertReadOnlyPipeline($item);
    }
}
class HomeProfileDatabase extends MongoDB\Database {
    public function __construct(MongoDB\Database $source) {
        parent::__construct($source->getManager(),$source->getDatabaseName(),[
            'typeMap'=>$source->getTypeMap(),'readConcern'=>$source->getReadConcern(),
            'readPreference'=>$source->getReadPreference(),'writeConcern'=>$source->getWriteConcern()]);
    }
    private function refuse(): never { MongoCollectionGuard::$blockedWrites++;throw new RuntimeException('Read-only database refuses mutation/driver escape'); }
    public function __get(string $name) { return $this->selectCollection($name); }
    public function selectCollection(string $name,array $options=[]) { return new MongoCollectionGuard(parent::selectCollection($name,$options)); }
    public function command($command,array $options=[]) {
        $parts=(array)$command;$name=array_key_first($parts);
        if(!in_array($name,['find','count','distinct','listIndexes','listCollections','ping','aggregate','explain'],true))$this->refuse();
        if($name==='explain') {
            $inner=(array)$parts['explain'];$op=array_key_first($inner);
            if(!in_array($op,['find','aggregate'],true))$this->refuse();
            if($op==='aggregate')profileAssertReadOnlyPipeline($inner['pipeline']??[]);
        }
        if($name==='aggregate')profileAssertReadOnlyPipeline($parts['pipeline']??[]);
        return parent::command($command,$options);
    }
    public function aggregate(array $pipeline,array $options=[]) { profileAssertReadOnlyPipeline($pipeline);return parent::aggregate($pipeline,$options); }
    public function getManager() { $this->refuse(); }
    public function createCollection(...$args) { $this->refuse(); }
    public function createEncryptedCollection(...$args): array { $this->refuse(); }
    public function drop(...$args) { $this->refuse(); }
    public function dropCollection(...$args) { $this->refuse(); }
    public function modifyCollection(...$args) { $this->refuse(); }
    public function renameCollection(...$args) { $this->refuse(); }
    public function selectGridFSBucket(...$args) { $this->refuse(); }
    public function watch(...$args) { $this->refuse(); }
    public function withOptions(array $options=[]) { return new self(parent::withOptions($options)); }
    public function __debugInfo() { return ['database'=>$this->getDatabaseName(),'read_only'=>true]; }
}
class MongoDatabaseCompat {
    private HomeProfileDatabase $database;
    public function __construct(MongoDB\Database $database) { $this->database=new HomeProfileDatabase($database); }
    public function raw(): MongoDB\Database { return $this->database; }
    public function __get(string $name): MongoCollectionGuard { return $this->selectCollection($name); }
    public function selectCollection(string $name,array $options=[]): MongoCollectionGuard {
        return $this->database->selectCollection($name,$options);
    }
    public function __call(string $method,array $args): mixed {
        if (in_array($method,['listCollections','listCollectionNames','getDatabaseName'],true)) return $this->database->$method(...$args);
        if ($method==='command') {
            $command=(array)($args[0]??[]);$name=array_key_first($command);
            if (in_array($name,['find','count','distinct','listIndexes','listCollections','ping','aggregate','explain'],true)) {
                if ($name==='aggregate') profileAssertReadOnlyPipeline($command['pipeline']??[]);
                return $this->database->command(...$args);
            }
        }
        MongoCollectionGuard::$blockedWrites++;
        throw new RuntimeException('Read-only profile refuses database/driver escape');
    }
}
