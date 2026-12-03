<?php
require_once __DIR__ . '/../app/services/RedisLite.php';
require_once __DIR__ . '/../app/services/StorefrontLoadingShell.php';
final class RevisionRedisFixture extends RedisLite {
    public ?string $value = null;
    public bool $unavailable = false;
    public function __construct() { parent::__construct('redis://127.0.0.1:1'); }
    public function get(string $key): ?string { return $this->value; }
    public function lastError(): string { return $this->unavailable ? 'unavailable' : ''; }
}
$check = static function(string $name, bool $ok): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    echo 'PASS ' . $name . PHP_EOL;
};
$redis = new RevisionRedisFixture();
RedisLite::setShared($redis);
$check('fresh Redis uses generation zero without writing a key',StorefrontLoadingShell::catalogRevision()===0);
$redis->value = '123';
$check('catalog revision follows invalidation',StorefrontLoadingShell::catalogRevision()===123);
$redis->unavailable = true;
$check('Redis failure disables document reuse',StorefrontLoadingShell::catalogRevision()===null);
$redis->unavailable=false;
$redis->value='7';
$_SERVER['REQUEST_METHOD']='GET';$_GET['r']='home';
StorefrontLoadingShell::preparePublicCache();
$redis->value='8';
$check('a concurrent admin mutation cannot relabel an older document',StorefrontLoadingShell::documentRevision()===7);
RedisLite::setShared(null);
$check('unconfigured Redis disables document reuse',StorefrontLoadingShell::catalogRevision()===null);
