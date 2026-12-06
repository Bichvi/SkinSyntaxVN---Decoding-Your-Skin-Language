<?php
/** Resolves shared feedback assets without an extra document request. */
final class StorefrontLoadingShell
{
    private static string $assets = '';
    private static bool $revisionCaptured = false;
    private static ?int $documentRevision = null;

    /** Capture before controller reads; an admin mutation during render must
     * never label an old snapshot with a newer generation. */
    public static function preparePublicCache(): void
    {
        require_once __DIR__ . '/AdminPreviewContext.php';
        AdminPreviewContext::prepare();
        require_once __DIR__ . '/SitePreviewContext.php';
        SitePreviewContext::prepare();
        // This hook runs AFTER AccountAccess in every web entrypoint. A private
        // RAM snapshot must pass the current session/account guard before replay.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['r'] ?? '') === 'storefront_context') {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: private, no-store');
            echo json_encode(['scope'=>self::sessionCacheScope(), 'revision'=>self::catalogRevision()]);
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || !in_array($_GET['r'] ?? 'home', ['home','tatca','danhmuc','danhsach','product_collection','chitiet'], true)) return;
        self::$documentRevision = self::catalogRevision();
        self::$revisionCaptured = true;
    }

    public static function documentRevision(): ?int
    {
        return self::$revisionCaptured ? self::$documentRevision : self::catalogRevision();
    }
    public static function assetBase(): string
    {
        return self::$assets;
    }

    /** Opaque cache partition, never an authentication credential. */
    public static function sessionCacheScope(): string
    {
        if (session_id() === '') return '';
        $user = $_SESSION['user'] ?? [];
        return hash('sha256', "storefront-tab-v2\0" . session_id() . "\0" . json_encode([
            $user['id'] ?? $user['ma_kh'] ?? $user['email'] ?? '',
            $user['role'] ?? $user['vai_tro'] ?? $user['ma_vai_tro'] ?? '',
            $user['auth_version'] ?? 0,
        ]));
    }

    /** Missing generation is the initial catalog; an unavailable Redis is not. */
    public static function catalogRevision(): ?int
    {
        require_once __DIR__ . '/RedisLite.php';
        $redis = RedisLite::shared();
        $revision = $redis?->get('search:cachegen:v1');
        return $redis === null || $redis->lastError() !== '' ? null : (int)($revision ?? 0);
    }

    /** Called after the account guard. A speculative read never owns the session. */
    public static function releasePrefetchSession(): void
    {
        $prefetch = strtolower(trim((string)($_SERVER['HTTP_PURPOSE'] ?? ''))) === 'prefetch'
            || stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? ''), 'prefetch') !== false;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['r'] ?? '') === 'chitiet'
            && $prefetch && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public static function respondIfNeeded(string $entryDirectory): void
    {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        self::$assets = $base . (is_dir($entryDirectory . '/frontend/public/assets') ? '/frontend/public' : '') . '/assets';
        // The router has no pretty-path aliases. Do not run the homepage and
        // database queries for an unknown document path or an explicit 404.
        $path=rawurldecode((string)(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/'));
        $indexPath=(string)($_SERVER['SCRIPT_NAME']??'/index.php');
        $unknownPath=$path!==($base?:'').'/' && $path!==$indexPath && !str_ends_with($path,'/index.php');
        if(($_SERVER['REQUEST_METHOD']??'')==='GET' && ($_SERVER['CHAT_AGENT_INTERNAL_LISTENER']??'')!=='1'
            && (($_GET['r']??'')==='404' || (!isset($_GET['r']) && $unknownPath))) {
            require_once __DIR__.'/StorefrontErrorPage.php';
            StorefrontErrorPage::notFound();exit;
        }
        // PWA metadata is public static content. It must not acquire a session
        // lock or wait for database bootstrap on every worker update.
        $route = $_GET['r'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && $route === 'catalog_revision'
            && ($_SERVER['CHAT_AGENT_INTERNAL_LISTENER'] ?? '') !== '1') {
            require_once __DIR__ . '/../config/config.php';
            $revision = self::catalogRevision();
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            if ($revision === null) { http_response_code(503); echo '{"available":false}'; }
            else echo json_encode(['revision'=>(int)$revision]);
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && ($_SERVER['CHAT_AGENT_INTERNAL_LISTENER'] ?? '') !== '1'
            && in_array($route, ['pwa_manifest', 'pwa_sw'], true)) {
            foreach ([$entryDirectory, dirname($entryDirectory), dirname($entryDirectory, 2)] as $candidate) {
                if (!is_file($candidate . '/manifest.webmanifest') || !is_file($candidate . '/sw.js')) continue;
                if ($route === 'pwa_manifest') {
                    header('Content-Type: application/manifest+json; charset=utf-8');
                    header('Cache-Control: public, max-age=3600');
                    readfile($candidate . '/manifest.webmanifest');
                } else {
                    header('Content-Type: application/javascript; charset=utf-8');
                    header('Cache-Control: no-cache');
                    if (is_dir($entryDirectory . '/frontend/public/assets')) {
                        echo "self.skinSyntaxAssetPath = 'frontend/public/assets/';\n";
                    }
                    readfile($candidate . '/sw.js');
                }
                exit;
            }
        }
        // Render the real page in this request. Loading must never postpone data retrieval.
    }
}
