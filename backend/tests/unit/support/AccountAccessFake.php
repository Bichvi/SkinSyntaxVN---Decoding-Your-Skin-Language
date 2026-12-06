<?php
declare(strict_types=1);

final class AccountAccessFakeDb
{
    private array $collections = [];
    public function __get(string $name): AccountAccessFakeCollection { return $this->collections[$name] ??= new AccountAccessFakeCollection(); }
}

function fixtureAgentAccountAccess(string $email = 'owner@example.test'): AccountAccess
{
    $db = new AccountAccessFakeDb();
    $db->nguoidung->rows = [['_id' => 'fixture-agent-account', 'email' => $email]];
    return new AccountAccess($db);
}

final class AccountAccessFakeResult
{
    public function __construct(private int $count) {}
    public function getMatchedCount(): int { return $this->count; }
}

/** A strict in-memory adapter. Unknown operators fail rather than silently passing. */
final class AccountAccessFakeCollection
{
    public array $rows = [];
    public bool $failReads = false;
    public bool $failUpdates = false;
    public ?Closure $beforeUpdate = null;
    public function insertOne(array $row): void { $this->rows[] = $row; }
    public function find(array $filter, array $options = []): ArrayIterator
    {
        if ($this->failReads) throw new RuntimeException('Fixture DB unavailable');
        $rows = array_values(array_filter($this->rows, fn($row) => $this->matches($row, $filter)));
        return new ArrayIterator(isset($options['limit']) ? array_slice($rows, 0, $options['limit']) : $rows);
    }
    public function findOne(array $filter): ?array { return $this->find($filter, ['limit' => 1])->getArrayCopy()[0] ?? null; }
    public function updateOne(array $filter, array $update): AccountAccessFakeResult { return $this->update($filter, $update, false); }
    public function updateMany(array $filter, array $update): AccountAccessFakeResult { return $this->update($filter, $update, true); }
    private function update(array $filter, array $update, bool $many): AccountAccessFakeResult
    {
        if ($this->failUpdates) throw new RuntimeException('Fixture write failure');
        if ($this->beforeUpdate !== null) { $f = $this->beforeUpdate; $this->beforeUpdate = null; $f($this); }
        $count = 0;
        foreach ($this->rows as &$row) {
            if (!$this->matches($row, $filter)) continue;
            foreach ($update['$set'] ?? [] as $k => $v) $row[$k] = $v;
            foreach ($update['$inc'] ?? [] as $k => $v) $row[$k] = ($row[$k] ?? 0) + $v;
            $count++;
            if (!$many) break;
        }
        unset($row);
        return new AccountAccessFakeResult($count);
    }
    private function same(mixed $a, mixed $b): bool
    {
        if ($a instanceof \MongoDB\BSON\ObjectId && $b instanceof \MongoDB\BSON\ObjectId) return (string)$a === (string)$b;
        return $a === $b;
    }
    private function matches(array $row, array $filter): bool
    {
        foreach ($filter as $key => $value) {
            if ($key === '$or') {
                if (!array_filter($value, fn($part) => $this->matches($row, $part))) return false;
                continue;
            }
            if ($value instanceof \MongoDB\BSON\Regex) {
                if (!preg_match('~' . str_replace('~', '\\~', $value->getPattern()) . '~' . $value->getFlags(), (string)($row[$key] ?? ''))) return false;
            } elseif (is_array($value)) {
                foreach ($value as $op => $operand) {
                    if ($op === '$exists') { if (array_key_exists($key, $row) !== $operand) return false; }
                    elseif ($op === '$in') { if (!array_filter($operand, fn($v) => $this->same($row[$key] ?? null, $v))) return false; }
                    elseif ($op === '$lt') { if (!isset($row[$key]) || $row[$key] >= $operand) return false; }
                    else throw new RuntimeException('Unsupported fixture filter operator: ' . $op);
                }
            } elseif (!$this->same($row[$key] ?? null, $value)) return false;
        }
        return true;
    }
}
