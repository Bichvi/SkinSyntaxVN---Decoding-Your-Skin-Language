<?php
// Test-only facade. raw() deliberately cannot escape to a writable driver handle.
final class MongoCollectionGuard extends MongoDB\Collection {
    public static int $blockedWrites=0;
    public function __construct(MongoDB\Collection $collection) {
        parent::__construct($collection->getManager(),$collection->getDatabaseName(),$collection->getCollectionName(),[
            'typeMap'=>$collection->getTypeMap(),'readConcern'=>$collection->getReadConcern(),
            'readPreference'=>$collection->getReadPreference(),'writeConcern'=>$collection->getWriteConcern()]);
    }
    private function refuse(): never { self::$blockedWrites++;throw new RuntimeException('Read-only profile refuses Mongo mutations/driver escape'); }
    public function __debugInfo(): array { return ['database'=>$this->getDatabaseName(),'collection'=>$this->getCollectionName(),'read_only'=>true]; }
    public function aggregate($pipeline,array $options=[]): MongoDB\Driver\CursorInterface { if(!is_array($pipeline))$this->refuse();profileAssertReadOnlyPipeline($pipeline);return parent::aggregate($pipeline,$options); }
    public function withOptions(array $options=[]): MongoDB\Collection { return new self(parent::withOptions($options)); }
    public function getManager(): never { $this->refuse(); }
    public function explain(...$args): never { $this->refuse(); }
    public function bulkWrite(...$args): never { $this->refuse(); }
    public function count(...$args): never { $this->refuse(); }
    public function createIndex(...$args): never { $this->refuse(); }
    public function createIndexes(...$args): never { $this->refuse(); }
    public function createSearchIndex(...$args): never { $this->refuse(); }
    public function createSearchIndexes(...$args): never { $this->refuse(); }
    public function deleteMany(...$args): never { $this->refuse(); }
    public function deleteOne(...$args): never { $this->refuse(); }
    public function drop(...$args): never { $this->refuse(); }
    public function dropIndex(...$args): never { $this->refuse(); }
    public function dropIndexes(...$args): never { $this->refuse(); }
    public function dropSearchIndex(...$args): never { $this->refuse(); }
    public function findOneAndDelete(...$args): never { $this->refuse(); }
    public function findOneAndReplace(...$args): never { $this->refuse(); }
    public function findOneAndUpdate(...$args): never { $this->refuse(); }
    public function insertMany(...$args): never { $this->refuse(); }
    public function insertOne(...$args): never { $this->refuse(); }
    public function mapReduce(...$args): never { $this->refuse(); }
    public function rename(...$args): never { $this->refuse(); }
    public function replaceOne(...$args): never { $this->refuse(); }
    public function updateMany(...$args): never { $this->refuse(); }
    public function updateOne(...$args): never { $this->refuse(); }
    public function updateSearchIndex(...$args): never { $this->refuse(); }
    public function watch(...$args): never { $this->refuse(); }
    public function __call(string $method,array $args): mixed {
        if (!in_array($method,['find','findOne','aggregate','countDocuments','estimatedDocumentCount','distinct','listIndexes','getCollectionName','getDatabaseName'],true)) {
            self::$blockedWrites++;throw new RuntimeException('Read-only profile refuses Mongo mutations');
        }
        if ($method==='aggregate') profileAssertReadOnlyPipeline($args[0]??[]);
        throw new RuntimeException('Unsupported read-only collection method');
    }
}
function profileAssertReadOnlyPipeline($value): void {
    foreach ((array)$value as $key=>$item) {
        if (in_array($key,['$out','$merge'],true)) throw new RuntimeException('Read-only aggregation required');
        if (is_array($item)||is_object($item)) profileAssertReadOnlyPipeline($item);
    }
}
class HomeProfileDatabase extends MongoDB\Database {
    // A session carries causal timestamps, not a writable collection/manager.
    public function startReadOnlySession(): ?MongoDB\Driver\Session {
        $manager=parent::getManager();
        if($manager->selectServer(new MongoDB\Driver\ReadPreference('primary'))->getType()===MongoDB\Driver\Server::TYPE_STANDALONE)return null;
        return $manager->startSession(['causalConsistency'=>true]);
    }
    public function __construct(MongoDB\Database $source) {
        parent::__construct($source->getManager(),$source->getDatabaseName(),[
            'typeMap'=>$source->getTypeMap(),'readConcern'=>$source->getReadConcern(),
            'readPreference'=>$source->getReadPreference(),'writeConcern'=>$source->getWriteConcern()]);
    }
    private function refuse(): never { MongoCollectionGuard::$blockedWrites++;throw new RuntimeException('Read-only database refuses mutation/driver escape'); }
    public function __get(string $name): MongoDB\Collection { return $this->selectCollection($name); }
    public function selectCollection(string $name,array $options=[]): MongoDB\Collection { return new MongoCollectionGuard(parent::selectCollection($name,$options)); }
    public function command($command,array $options=[]): MongoDB\Driver\CursorInterface {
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
    public function aggregate($pipeline,array $options=[]): MongoDB\Driver\CursorInterface { if(!is_array($pipeline))$this->refuse();profileAssertReadOnlyPipeline($pipeline);return parent::aggregate($pipeline,$options); }
    public function getManager(): never { $this->refuse(); }
    public function createCollection(...$args): never { $this->refuse(); }
    public function createEncryptedCollection(...$args): never { $this->refuse(); }
    public function drop(...$args): never { $this->refuse(); }
    public function dropCollection(...$args): never { $this->refuse(); }
    public function modifyCollection(...$args): never { $this->refuse(); }
    public function renameCollection(...$args): never { $this->refuse(); }
    public function selectGridFSBucket(...$args): never { $this->refuse(); }
    public function watch(...$args): never { $this->refuse(); }
    public function withOptions(array $options=[]): MongoDB\Database { return new self(parent::withOptions($options)); }
    public function __debugInfo(): array { return ['database'=>$this->getDatabaseName(),'read_only'=>true]; }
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
