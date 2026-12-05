<?php
declare(strict_types=1);

/** Browser-only read snapshots; this value grants no account or API access. */
final class SitePreviewContext
{
    public static function context(): string
    {
        if (session_id() === '') return '';
        return hash('sha256', "site-preview-v1\0" . StorefrontLoadingShell::sessionCacheScope());
    }

    public static function prepare(): void
    {
        if (headers_sent()) return;
        $route = (string)($_GET['r'] ?? '');
        $authChange = preg_match('/auth|oauth|dangnhap|dangxuat|xulydangky|callback|logout/', $route)
            || isset($_GET['auth']);
        // Failed inline login keeps the current document and its partition.
        // A successful login rotates the session; the destination prepares a new one.
        if ($route === 'xulydangnhap' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') $authChange = false;
        $context = $authChange ? '' : self::context();
        if (($_COOKIE['ss_site_context'] ?? '') !== $context) {
            setcookie('ss_site_context', $context, [
                'expires' => $context === '' ? time()-3600 : 0, 'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => false, 'samesite' => 'Lax',
            ]);
        }
    }
}
