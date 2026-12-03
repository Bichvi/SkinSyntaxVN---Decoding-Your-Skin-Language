<?php
/** Opt-in local profiler. Never emits identities, queries, tokens or HTML. */
final class StorefrontTiming
{
    private static ?bool $enabled=null;
    private static array $spans=[];
    private static array $controls=[];
    public static function enabled(): bool {
        return self::$enabled ??= (in_array(PHP_SAPI,['cli','cli-server'],true)
            || (PHP_SAPI==='fpm-fcgi' && getenv('SS_HOME_PROFILE_FCGI')==='1')) && getenv('SS_STOREFRONT_PROFILE')==='1';
    }
    public static function measure(string $name, callable $work): mixed {
        if (!self::enabled()) return $work();
        $start=microtime(true);
        try { return isset(self::$controls[$name]) ? (self::$controls[$name])() : $work(); }
        finally { self::finish($name,$start); }
    }
    public static function finish(string $name,float $start): void {
        if(self::enabled()) self::$spans[]=['name'=>$name,'start_ms'=>round(($start-($_SERVER['REQUEST_TIME_FLOAT']??$start))*1000,3),'ms'=>round((microtime(true)-$start)*1000,3)];
    }
    /** Only an explicitly enabled CLI harness can replace a component for A/B. */
    public static function control(string $name, callable $work): void {
        if (PHP_SAPI!=='cli' || !self::enabled()) throw new LogicException('CLI profiling only');
        self::$controls[$name]=$work;
    }
    public static function spans(): array { return self::$spans; }
    public static function controlled(string $name): bool { return self::enabled() && isset(self::$controls[$name]); }
}
