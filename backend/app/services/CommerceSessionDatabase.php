<?php
declare(strict_types=1);

/** Bind legacy model reads/writes to one transaction without changing their public APIs. */
final class CommerceSessionDatabase
{
    public function __construct(private $db, private $session) {}
    public function __get(string $name): CommerceSessionCollection
    {
        return new CommerceSessionCollection($this->db->$name,$this->session);
    }
    public function raw() { return $this->db; }
}

final class CommerceSessionCollection
{
    public function __construct(private $collection,private $session) {}
    public function __call(string $name,array $arguments): mixed
    {
        $positions=['find'=>1,'findOne'=>1,'aggregate'=>1,'countDocuments'=>1,'insertOne'=>1,'insertMany'=>1,
            'updateOne'=>2,'updateMany'=>2,'findOneAndUpdate'=>2,'replaceOne'=>2,'deleteOne'=>1,'deleteMany'=>1];
        if (isset($positions[$name])) {
            $index=$positions[$name];$arguments[$index]=($arguments[$index] ?? [])+['session'=>$this->session];
        }
        return $this->collection->$name(...$arguments);
    }
}
