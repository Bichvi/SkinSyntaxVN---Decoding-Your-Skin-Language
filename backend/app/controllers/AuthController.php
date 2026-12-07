<?php
// backend/app/controllers/AuthController.php

require_once __DIR__ . "/../models/NguoiDung.php";
require_once __DIR__ . "/../models/TaiKhoan.php";
require_once __DIR__ . "/../services/AuthThrottle.php";
require_once __DIR__ . "/../services/Mailer.php";
require_once __DIR__ . "/../services/SocialOAuth.php";
require_once __DIR__ . "/../services/AccountAccess.php";
require_once __DIR__ . "/../services/SignupTurnstile.php";
require_once __DIR__ . "/../services/StaffAccount.php";

class AuthController {
    private $pdo;
    private NguoiDung $model;
    private AccountAccess $accountAccess;
    private ?Closure $oauthTransport;

    public function __construct($pdo, ?callable $oauthTransport = null) {
        $this->pdo = $pdo;
        $this->model = new NguoiDung($pdo);
        $this->accountAccess = new AccountAccess($pdo);
        $this->oauthTransport = $oauthTransport === null ? null : Closure::fromCallable($oauthTransport);
    }

    private function render(string $view, array $data = []) {
        extract($data);
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        require $viewDir . '/layouts/header.php';
        require $viewDir . '/' . $view . '.php';
        require $viewDir . '/layouts/footer.php';
    }

    private function appBaseUrl(): string {
        $configuredAppUrl = defined('APP_URL') ? trim((string)APP_URL) : '';
        if ($configuredAppUrl !== '') {
            return rtrim($configuredAppUrl, '/');
        }

        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        $scheme = $isHttps ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host . rtrim((string)BASE_URL, '/');
    }

    private function buildRouteUrl(string $route, array $params = []): string {
        $query = http_build_query(array_merge(['r' => $route], $params));
        return $this->appBaseUrl() . '/index.php?' . $query;
    }

    private function resolveOAuthRedirectUri(string $provider): string {
        $canonical = $this->buildRouteUrl('auth_social_callback', ['provider' => $provider]);
        if (parse_url($canonical, PHP_URL_HOST) === 'skinsyntaxvn.app') {
            return $canonical;
        }
        $constantName = strtoupper(trim($provider)) . '_OAUTH_REDIRECT_URI';
        if (defined($constantName)) {
            $configured = trim((string)constant($constantName));
            if ($configured !== '') {
                return $configured;
            }
        }

        return $canonical;
    }

    private function validSignupToken(mixed $token): bool {
        $expected = $_SESSION['signup_form_token'] ?? '';
        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }

    private function sendHtmlEmail(string $to, string $subject, string $html): bool {
        // Docker has no XAMPP sendmail transport. Share the SMTP settings used by order OTP.
        if (DIRECTORY_SEPARATOR !== "\\" || ss_env('SMTP_HOST', '') !== '') {
            return Mailer::fromEnv()->send($to, $subject, $html);
        }
        $fromName = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'SkinSyntax';
        $fromAddress = defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : 'no-reply@skinsyntax.local';
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromAddress . '>',
            'Reply-To: ' . $fromAddress,
            'X-Mailer: PHP/' . phpversion(),
        ];

        if (DIRECTORY_SEPARATOR === "\\") {
            $sendmailPath = 'D:\\xampp\\sendmail\\sendmail.exe';
            if (is_file($sendmailPath)) {
                $message = implode("\r\n", [
                    'To: ' . $to,
                    'From: ' . $fromName . ' <' . $fromAddress . '>',
                    'Subject: ' . $encodedSubject,
                    ...$headers,
                    '',
                    $html,
                    '',
                ]);

                $tmpFile = tempnam(sys_get_temp_dir(), 'skinsyntax-mail-');
                if ($tmpFile !== false) {
                    file_put_contents($tmpFile, $message);
                    $command = 'cmd /C ""' . $sendmailPath . '" -t < "' . $tmpFile . '""';
                    $output = [];
                    $exitCode = 1;
                    @exec($command, $output, $exitCode);
                    @unlink($tmpFile);

                    if ($exitCode === 0) {
                        return true;
                    }

                    error_log('SkinSyntax sendmail.exe failed. Exit code: ' . $exitCode . ' | output: ' . trim(implode(' ', $output)));
                }
            }
        }

        return @mail($to, $encodedSubject, $html, implode("\r\n", $headers));
    }

    private function httpRequest(string $url, array $options = []): array {
        $method = strtoupper((string)($options['method'] ?? 'GET'));
        $headers = $options['headers'] ?? [];
        $body = $options['body'] ?? null;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_TIMEOUT, 7);
            $caBundle = 'D:\\xampp\\php\\extras\\ssl\\cacert.pem';
            if (!is_file($caBundle)) {
                $caBundle = 'D:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
            }
            if (is_file($caBundle)) {
                curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
            }
            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $responseBody = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ['status' => $status, 'body' => (string)$responseBody];
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body ?? '',
                'ignore_errors' => true,
                'timeout' => 7,
                'follow_location' => 0,
            ],
        ]);
        $responseBody = @file_get_contents($url, false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $headerLine) {
            if (preg_match('#HTTP/\S+\s+(\d{3})#', $headerLine, $matches)) {
                $status = (int)$matches[1];
                break;
            }
        }
        return ['status' => $status, 'body' => (string)$responseBody];
    }

    private function getOAuthConfig(string $provider): ?array {
        $provider = strtolower(trim($provider));
        if ($provider === 'google') {
            return [
                'provider' => 'google',
                'client_id' => defined('GOOGLE_OAUTH_CLIENT_ID') ? GOOGLE_OAUTH_CLIENT_ID : '',
                'client_secret' => defined('GOOGLE_OAUTH_CLIENT_SECRET') ? GOOGLE_OAUTH_CLIENT_SECRET : '',
                'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token_url' => 'https://oauth2.googleapis.com/token',
                'scope' => 'openid email profile',
            ];
        }

        if ($provider === 'facebook') {
            return [
                'provider' => 'facebook',
                'client_id' => defined('FACEBOOK_OAUTH_CLIENT_ID') ? FACEBOOK_OAUTH_CLIENT_ID : '',
                'client_secret' => defined('FACEBOOK_OAUTH_CLIENT_SECRET') ? FACEBOOK_OAUTH_CLIENT_SECRET : '',
                'auth_url' => 'https://www.facebook.com/v25.0/dialog/oauth',
                'token_url' => 'https://graph.facebook.com/v25.0/oauth/access_token',
                'graph_url' => 'https://graph.facebook.com/v25.0',
                'scope' => 'email,public_profile',
            ];
        }

        return null;
    }

    private function socialEnabled(string $provider): bool {
        $config = $this->getOAuthConfig($provider);
        return $config !== null && trim((string)($config['client_id'] ?? '')) !== '' && trim((string)($config['client_secret'] ?? '')) !== '';
    }

    private function loginCustomerSession(array $user): void {
        $context = $this->requireLoginContext('nguoidung', $user);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user'] = [
            'id' => $user['id'] ?? (isset($user['_id']) ? (string)$user['_id'] : null),
            'ho_ten' => $user['ho_ten'],
            'email' => $user['email'],
            'role' => 'khach_hang',
            'vai_tro' => 'khach_hang',
            'avatar_key' => $user['avatar_key'] ?? '',
            'avatar_version' => $user['avatar_version'] ?? '',
        ];
        $_SESSION['auth_context'] = $context;
    }

    private function requireLoginContext(string $collection, array $account): array {
        try {
            return $this->accountAccess->contextForAccount($collection, $account);
        } catch (AccountAccessDenied $error) {
            unset($_SESSION['user'], $_SESSION['auth_context'], $_SESSION['oauth_pending_link']);
            $this->loginFailure('Tài khoản hiện đang bị tạm khóa hoặc ngừng hoạt động.', 403);
        }
    }

    private function recordSuccessfulLoginMethod(string $method): void {
        if (in_array($method, ['google', 'facebook', 'email'], true)) {
            $_SESSION['successful_login_method'] = $method;
        }
    }

    private const SAFE_RETURN_ROUTES = ['live'];

    /**
     * Validate a post-login "return" target. Only same-site relative
     * `index.php?...` / `?...` URLs whose `r` is allow-listed are accepted.
     * Returns the normalized relative target, or null when unsafe.
     */
    public static function safeReturnTarget(?string $raw): ?string {
        if ($raw === null) {
            return null;
        }
        $raw = trim($raw);
        if ($raw === '' || strlen($raw) > 500) {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $raw) || str_contains($raw, '//')) {
            return null;
        }
        if (str_starts_with($raw, '?')) {
            $query = substr($raw, 1);
        } elseif (str_starts_with($raw, 'index.php?')) {
            $query = substr($raw, strlen('index.php?'));
        } else {
            return null;
        }
        if ($query === '' || str_contains($query, '#')) {
            return null;
        }
        parse_str($query, $params);
        $route = $params['r'] ?? null;
        if (!is_string($route) || !in_array($route, self::SAFE_RETURN_ROUTES, true)) {
            return null;
        }
        return 'index.php?' . $query;
    }

    private function redirectCustomerAfterLogin(): void {
        $returnRoute = trim((string)($_SESSION['auth_return_route'] ?? ''));
        unset($_SESSION['auth_return_route']);
        $returnTarget = self::safeReturnTarget(isset($_SESSION['auth_return_target']) ? (string)$_SESSION['auth_return_target'] : null);
        unset($_SESSION['auth_return_target']);

        // Only resume the server-created checkout handoff. Never trust an
        // arbitrary URL from the login request, which would create an open
        // redirect after authentication.
        if ($returnRoute === 'thanhtoan'
            && !empty($_SESSION['checkout_items'])
            && is_array($_SESSION['checkout_items'])) {
            $this->loginRedirect(BASE_URL . '/index.php?r=thanhtoan');
        }

        if ($returnTarget !== null) {
            $this->loginRedirect(BASE_URL . '/' . $returnTarget);
        }

        $this->loginRedirect(BASE_URL . '/index.php?r=home');
    }

    private function inlinePasswordLogin(): bool {
        return ($_GET['r'] ?? '') === 'xulydangnhap'
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            && str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    private function loginFailure(string $message, int $status = 401): never {
        if ($this->inlinePasswordLogin()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        set_flash('error', $message);
        header('Location: ' . BASE_URL . '/index.php?auth=login');
        exit;
    }

    private function loginRedirect(string $url): never {
        if ($this->inlinePasswordLogin()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => true, 'redirect' => $url], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . $url);
        exit;
    }

    private function normalizeStaffRole(array $staff): string {
        $roleId = (int)($staff['ma_vai_tro'] ?? 0);
        if ($roleId === 1) {
            return 'admin';
        }
        if ($roleId === 2) {
            return 'nhanvien';
        }

        $rawRole = trim((string)($staff['ten_vai_tro'] ?? $staff['vai_tro'] ?? ''));
        $normalized = function_exists('mb_strtolower')
            ? mb_strtolower($rawRole, 'UTF-8')
            : strtolower($rawRole);
        $normalized = str_replace(['_', '-'], ' ', $normalized);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?: $normalized;

        if (
            in_array($normalized, ['admin', 'administrator', 'quantri', 'quan tri', 'quản trị', 'quan tri vien', 'quản trị viên'], true)
            || str_contains($normalized, 'quan tri')
            || str_contains($normalized, 'quản trị')
        ) {
            return 'admin';
        }

        return 'nhanvien';
    }

    private function shouldUseLocalSocialFallback(string $provider): bool {
        $configuredHost = strtolower((string)parse_url(defined('APP_URL') ? APP_URL : '', PHP_URL_HOST));
        if (!in_array($configuredHost, ['localhost', '127.0.0.1', '[::1]'], true)
            || !defined('SOCIAL_LOCAL_FALLBACK') || (string)SOCIAL_LOCAL_FALLBACK !== '1') {
            return false;
        }
        $mode = strtolower(trim((string)($_GET['oauth_mode'] ?? '')));
        return !in_array($mode, ['real', 'oauth'], true);
    }

    private function getLocalSocialIdentity(string $provider): array {
        $provider = strtolower(trim($provider));
        if ($provider === 'facebook') {
            return [
                'ho_ten' => 'Facebook Local User',
                'email' => 'facebook.local@skinsyntax.local',
            ];
        }

        return [
            'ho_ten' => 'Google Local User',
            'email' => 'google.local@skinsyntax.local',
        ];
    }

    private function completeLocalSocialLogin(string $provider): void {
        $identity = $this->getLocalSocialIdentity($provider);
        $existing = $this->model->timTheoEmail($identity['email']);
        if ($existing) $this->requireLoginContext('nguoidung', $existing);
        $account = $this->model->findOrCreateCustomerAccount($identity['ho_ten'], $identity['email']);
        if (!$account) {
            set_flash('error', 'Khong the khoi tao tai khoan dang nhap local cho ' . ucfirst($provider) . '.');
            header('Location: ' . BASE_URL . '/index.php?auth=login');
            exit;
        }

        $this->loginCustomerSession($account);
        $this->recordSuccessfulLoginMethod($provider);
        set_flash('success', 'Đăng nhập local bằng ' . ucfirst($provider) . ' thành công.');
        $this->redirectCustomerAfterLogin();
    }

    private function completeLocalSocialLink(string $provider): never {
        $current = current_user() ?? [];
        $email = strtolower(trim((string)($current['email'] ?? '')));
        $account = $email !== '' ? $this->model->timTheoEmail($email) : null;
        if (!$account || !isset($account['_id'])) {
            $this->oauthFail('Không xác định được tài khoản đang đăng nhập để liên kết.');
        }
        if (!$this->accountAccess->validateWebSession($_SESSION)) $this->oauthFail('Phiên đăng nhập đã hết hạn.');
        $this->requireLoginContext('nguoidung', $account);
        $subject = 'local:' . hash('sha256', $provider . '|' . $email);
        if (!$this->model->linkSocialCustomer($provider, $subject, $account['_id'])) {
            $this->oauthFail('Không thể liên kết tài khoản ' . ucfirst($provider) . ' trong môi trường local.');
        }
        set_flash('success', 'Đã liên kết ' . ucfirst($provider) . '.');
        header('Location: ' . BASE_URL . '/index.php?r=hoso#tab-settings');
        exit;
    }

    public function dangnhap() {
        $returnTarget = self::safeReturnTarget(isset($_GET['return']) && is_string($_GET['return']) ? $_GET['return'] : null);
        if ($returnTarget !== null) {
            $_SESSION['auth_return_target'] = $returnTarget;
        } else {
            unset($_SESSION['auth_return_target']);
        }
        header('Location: ' . BASE_URL . '/index.php?auth=login');
        exit;
    }

    public function xulydangnhap() {
        $email = trim($_POST['email'] ?? '');
        $matkhau = $_POST['mat_khau'] ?? '';

        // Giới hạn số lần thử đăng nhập (chống dò mật khẩu).
        $t = AuthThrottle::check('login', $email);
        if (!$t['allowed']) {
            $this->loginFailure(AuthThrottle::message($t['retry_after']), 429);
        }

        try {
            $staff = $this->model->timNhanVienTheoEmail($email);
            $u = $staff ? null : $this->model->timTheoEmail($email);
        } catch (\MongoDB\Driver\Exception\ConnectionException $e) {
            // Mất kết nối CSDL (thường là Atlas chập chờn): báo gọn thay vì trang Fatal error.
            error_log('[auth] MongoDB connection error on login: ' . get_class($e));
            $this->loginFailure('Không kết nối được cơ sở dữ liệu. Vui lòng thử lại sau ít giây.', 503);
        }
        if ($staff && !empty($staff['mat_khau']) && password_verify($matkhau, (string)$staff['mat_khau'])) {

            $staffStatus = strtolower(trim((string)($staff['trang_thai'] ?? 'active')));
            $isDeleted = !empty($staff['deleted_at'] ?? null);
            if ($isDeleted || in_array($staffStatus, ['inactive', 'deleted', 'locked', 'disabled', 'tam_khoa'], true)) {
                $this->loginFailure('Tài khoản nhân viên hiện đang bị tạm khóa hoặc ngừng hoạt động.', 403);
            }

            $context = $this->requireLoginContext('nhan_vien', $staff);

            $roleName = $this->normalizeStaffRole($staff);
            unset($_SESSION['oauth_pending_link']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }

            $_SESSION['user'] = [
                'id' => 'staff-' . (int)$staff['ma_nv'],
                'ma_nv' => (int)$staff['ma_nv'],
                'ho_ten' => $staff['ho_ten'],
                'email' => $staff['email'],
                'role' => $roleName,
                'vai_tro' => $roleName,
                'cms_role' => (string)($staff['cms_role'] ?? $staff['content_role'] ?? ''),
                'avatar_key' => $staff['avatar_key'] ?? '',
                'avatar_version' => $staff['avatar_version'] ?? '',
            ];
            $_SESSION['auth_context'] = $context;

            $this->recordSuccessfulLoginMethod('email');
            set_flash('success', 'Đăng nhập thành công.');
            unset($_SESSION['auth_return_target']);
            $target = $roleName === 'admin' ? 'admin_dashboard' : 'staff_dashboard';
            $this->loginRedirect(BASE_URL . "/index.php?r={$target}");
        }

        if ($staff) {
            $this->loginFailure('Email hoặc mật khẩu không đúng.');
        }

        if ($u && password_verify($matkhau, (string)$u['mat_khau'])) {
            $this->loginCustomerSession($u);
            $this->recordSuccessfulLoginMethod('email');

            set_flash('success', 'Đăng nhập thành công.');
            $this->linkPendingSocialLogin($u);
            $this->redirectCustomerAfterLogin();
        }

        $this->loginFailure('Email hoặc mật khẩu không đúng.');
    }

    public function quenMatKhau(): void {
        header('Location: ' . BASE_URL . '/index.php?auth=forgot');
        exit;
    }

    public function guiLienKetDatLai(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/index.php?r=quen_mat_khau');
            exit;
        }

        $returnToSettings = (string)($_POST['return_to'] ?? '') === 'hoso_settings'
            && !empty($_SESSION['user']['email']);
        $redirectAfterRequest = static function (string $fallbackUrl) use ($returnToSettings): void {
            $targetUrl = $returnToSettings
                ? BASE_URL . '/index.php?r=hoso#tab-settings'
                : $fallbackUrl;
            header('Location: ' . $targetUrl);
            exit;
        };
        $setResetFlash = static function (string $type, string $message) use ($returnToSettings): void {
            set_flash($returnToSettings ? 'password_reset_' . $type : $type, $message);
        };

        // Từ trang hồ sơ, luôn dùng email của phiên đăng nhập thay vì tin vào dữ liệu form.
        $email = $returnToSettings
            ? trim((string)$_SESSION['user']['email'])
            : trim((string)($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $setResetFlash('error', 'Vui lòng nhập email hợp lệ để nhận liên kết đặt lại mật khẩu.');
            $redirectAfterRequest(BASE_URL . '/index.php?auth=forgot');
        }

        // Giới hạn gửi mail đặt lại (áp dụng dù email có tồn tại hay không).
        $t = AuthThrottle::check('reset', $email);
        if (!$t['allowed']) {
            $setResetFlash('error', AuthThrottle::message($t['retry_after']));
            $redirectAfterRequest(BASE_URL . '/index.php?auth=forgot');
        }

        $staff = $this->model->timNhanVienTheoEmail($email);
        $account = $staff ?? $this->model->timTheoEmail($email);
        if (!$account || ($staff && !AccountAccess::allowed($staff))) {
            $setResetFlash('success', 'Nếu email tồn tại trong hệ thống, liên kết đặt lại mật khẩu sẽ được gửi tới hộp thư của bạn.');
            $redirectAfterRequest(BASE_URL . '/index.php?r=dangnhap');
        }

        $token = $staff ? (new StaffAccount($this->pdo))->createResetToken($staff) : $this->model->createPasswordResetToken($email);
        if (!$token) {
            $setResetFlash('error', 'Không thể tạo yêu cầu đặt lại mật khẩu lúc này.');
            $redirectAfterRequest(BASE_URL . '/index.php?auth=forgot');
        }

        $resetUrl = $this->buildRouteUrl('dat_lai_mat_khau', ['token' => $token]);
        $subject = 'SkinSyntax - Đặt lại mật khẩu';
        $html = '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#1f2937">'
            . '<h2 style="margin-bottom:12px">Đặt lại mật khẩu</h2>'
            . '<p>Xin chào ' . h((string)($account['ho_ten'] ?? 'bạn')) . ',</p>'
            . '<p>Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản SkinSyntax. Nhấn vào nút bên dưới để tiếp tục:</p>'
            . '<p><a href="' . h($resetUrl) . '" style="display:inline-block;padding:12px 20px;background:#0f6b3e;color:#fff;border-radius:999px;text-decoration:none;font-weight:700">Đặt lại mật khẩu</a></p>'
            . '<p>Hoặc mở trực tiếp liên kết này:</p>'
            . '<p><a href="' . h($resetUrl) . '">' . h($resetUrl) . '</a></p>'
            . '<p>Liên kết có hiệu lực trong 30 phút.</p>'
            . '</div>';

        if (!$this->sendHtmlEmail($email, $subject, $html)) {
            $setResetFlash('error', 'Không gửi được email đặt lại mật khẩu. Vui lòng thử lại sau.');
            $redirectAfterRequest(BASE_URL . '/index.php?auth=forgot');
        }

        $setResetFlash('success', 'Đã gửi email khôi phục mật khẩu. Vui lòng kiểm tra hộp thư đến.');
        $redirectAfterRequest(BASE_URL . '/index.php?r=dangnhap');
    }

    public function datLaiMatKhau(): void {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = trim((string)($_POST['token'] ?? ''));
            $matKhauMoi = (string)($_POST['mat_khau_moi'] ?? '');
            $xacNhan = (string)($_POST['xac_nhan_mat_khau'] ?? '');
            if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
                set_flash('error', 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.');
                header('Location: ' . BASE_URL . '/index.php?auth=forgot');
                exit;
            }

            if (strlen($matKhauMoi) < 6) {
                set_flash('error', 'Mật khẩu mới phải có ít nhất 6 ký tự.');
                header('Location: ' . BASE_URL . '/index.php?r=dat_lai_mat_khau&token=' . urlencode($token));
                exit;
            }

            if ($matKhauMoi !== $xacNhan) {
                set_flash('error', 'Xác nhận mật khẩu không khớp.');
                header('Location: ' . BASE_URL . '/index.php?r=dat_lai_mat_khau&token=' . urlencode($token));
                exit;
            }

            $previewToken = $this->model->validatePasswordResetToken($token);
            if (($previewToken['account_collection'] ?? '') === 'nhan_vien' && !StaffAccount::validPassword($matKhauMoi)) {
                set_flash('error', 'Mật khẩu mới cần từ 10 đến 72 ký tự.');
                header('Location: ' . BASE_URL . '/index.php?r=dat_lai_mat_khau&token=' . urlencode($token));
                exit;
            }
            $tokenRow = $this->model->consumePasswordResetToken($token);
            if (!$tokenRow) {
                set_flash('error', 'Liên kết đặt lại mật khẩu đã hết hạn hoặc đã được sử dụng.');
                header('Location: ' . BASE_URL . '/index.php?auth=forgot');
                exit;
            }
            $result = ($tokenRow['account_collection'] ?? '') === 'nhan_vien'
                ? (new StaffAccount($this->pdo))->resetPassword($tokenRow, $matKhauMoi)
                : $this->model->capNhatMatKhauTheoEmail((string)($tokenRow['email'] ?? ''), $matKhauMoi);
            if (!empty($result['ok'])) {
                set_flash('success', 'Đặt lại mật khẩu thành công. Bạn có thể đăng nhập ngay bây giờ.');
                header('Location: ' . BASE_URL . '/index.php?r=dangnhap');
                exit;
            }

            set_flash('error', (string)($result['message'] ?? 'Không thể đặt lại mật khẩu.'));
            header('Location: ' . BASE_URL . '/index.php?auth=forgot');
            exit;
        }

        $token = trim((string)($_GET['token'] ?? ''));
        $tokenValid = $token !== '' && $this->model->validatePasswordResetToken($token) !== null;
        $this->render('auth/quenmatkhau', [
            'mode' => 'reset',
            'tokenValid' => $tokenValid,
            'token' => $token,
        ]);
    }

    public function authSocial(): void {
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->confirmSocialEmail();
        }
        $provider = is_string($_GET['provider'] ?? null) ? strtolower(trim($_GET['provider'])) : '';
        $linkIntent = (string)($_GET['intent'] ?? '') === 'link';
        if (in_array($provider, ['google', 'facebook'], true) && $this->shouldUseLocalSocialFallback($provider)) {
            if ($linkIntent && !empty($_SESSION['user'])) $this->completeLocalSocialLink($provider);
            $this->completeLocalSocialLogin($provider);
        }
        $config = $this->getOAuthConfig($provider);
        if (!$config || !$this->socialEnabled($provider)) {
            $this->oauthFail('Phương thức đăng nhập này chưa được cấu hình.');
        }
        if (!empty($_SESSION['user']) && !$linkIntent) {
            $this->oauthFail('Bạn cần đăng xuất trước khi đăng nhập bằng tài khoản khác.');
        }
        if ($linkIntent && (empty($_SESSION['user']) || current_role() !== 'khach_hang')) {
            $this->oauthFail('Vui lòng đăng nhập tài khoản khách hàng trước khi liên kết mạng xã hội.');
        }

        $flow = SocialOAuth::begin($this->resolveOAuthRedirectUri($provider));
        if ($linkIntent) {
            $currentEmail = strtolower(trim((string)($_SESSION['user']['email'] ?? '')));
            $currentAccount = $this->model->timTheoEmail($currentEmail);
            if (!$currentAccount || !isset($currentAccount['_id'])) {
                $this->oauthFail('Không xác định được tài khoản đang đăng nhập để liên kết.');
            }
            $flow['intent'] = 'link';
            $flow['customer_email'] = $currentEmail;
            $flow['customer_id'] = (string)$currentAccount['_id'];
            $flow['session_user_id'] = (string)($_SESSION['user']['id'] ?? '');
        }
        $_SESSION['oauth_flow_' . $provider] = $flow;
        unset($_SESSION['oauth_pending_link'], $_SESSION['oauth_exchange_state']);
        $params = [
            'client_id' => $config['client_id'],
            'redirect_uri' => $flow['redirect'],
            'response_type' => 'code',
            'scope' => $config['scope'],
            'state' => $flow['state'],
        ];
        if ($provider === 'google') {
            $params += [
                'prompt' => 'select_account',
                'nonce' => $flow['nonce'],
                'code_challenge' => SocialOAuth::challenge($flow['verifier']),
                'code_challenge_method' => 'S256',
            ];
        }
        header('Location: ' . $config['auth_url'] . '?' . http_build_query($params));
        exit;
    }

    public function authSocialCallback(): void {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $provider = is_string($_GET['provider'] ?? null) ? strtolower(trim($_GET['provider'])) : '';
        $config = $this->getOAuthConfig($provider);
        if (!$config || !$this->socialEnabled($provider)) {
            $this->oauthFail('Phiên đăng nhập OAuth hiện không khả dụng.');
        }

        $state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
        $code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';
        $flow = SocialOAuth::consume($_SESSION, $provider, $state);
        if (!$flow || $code === '' || strlen($code) > 4096 || isset($_GET['error'])) {
            $this->oauthFail('Yêu cầu đăng nhập đã hết hạn hoặc bị hủy. Vui lòng thử lại.');
        }
        $linkIntent = ($flow['intent'] ?? '') === 'link';
        if ($linkIntent) {
            $sessionEmail = strtolower(trim((string)($_SESSION['user']['email'] ?? '')));
            $sessionId = (string)($_SESSION['user']['id'] ?? '');
            if ($sessionEmail === '' || !hash_equals((string)($flow['customer_email'] ?? ''), $sessionEmail)
                || !hash_equals((string)($flow['session_user_id'] ?? ''), $sessionId)) {
                $this->oauthFail('Phiên đăng nhập đã thay đổi. Vui lòng bắt đầu liên kết lại.');
            }
        } elseif (!empty($_SESSION['user'])) {
            $this->oauthFail('Phiên đăng nhập OAuth hiện không khả dụng.');
        }

        // Commit state consumption before contacting the external provider.
        $_SESSION['oauth_exchange_state'] = $flow['state'];
        session_write_close();
        $identity = $provider === 'google'
            ? $this->exchangeGoogleIdentity($config, $flow, $code)
            : $this->exchangeFacebookIdentity($config, $flow, $code);
        session_start();
        $exchangeState = $_SESSION['oauth_exchange_state'] ?? '';
        $sessionChanged = $linkIntent
            ? !hash_equals((string)($flow['customer_email'] ?? ''), strtolower(trim((string)($_SESSION['user']['email'] ?? ''))))
                || !hash_equals((string)($flow['session_user_id'] ?? ''), (string)($_SESSION['user']['id'] ?? ''))
            : !empty($_SESSION['user']);
        if (!hash_equals($flow['state'], $exchangeState) || $sessionChanged) {
            $this->oauthFail('Phiên đăng nhập đã thay đổi. Vui lòng thử lại.');
        }
        unset($_SESSION['oauth_exchange_state']);
        if (!$identity) {
            $this->oauthFail('Không xác minh được tài khoản với nhà cung cấp. Vui lòng thử lại.');
        }

        if ($linkIntent) {
            try {
                if (!$this->accountAccess->validateWebSession($_SESSION)) $this->oauthFail('Phiên đăng nhập đã hết hạn.');
                $account = $this->model->timTheoEmail((string)$flow['customer_email']);
                if (!$account || !isset($account['_id'])
                    || (string)$account['_id'] !== (string)$flow['customer_id']) {
                    $this->oauthFail('Tài khoản đang đăng nhập không còn khớp với yêu cầu liên kết.');
                }
                $this->requireLoginContext('nguoidung', $account);
                $linkedAccount = $this->model->findSocialCustomer($provider, $identity['subject']);
                if ($linkedAccount && (string)($linkedAccount['_id'] ?? '') !== (string)$account['_id']) {
                    $this->oauthFail('Tài khoản ' . ucfirst($provider) . ' này đã liên kết với một tài khoản SkinSyntax khác.');
                }
                if (!$this->model->linkSocialCustomer($provider, $identity['subject'], $account['_id'])) {
                    $this->oauthFail('Không thể liên kết tài khoản lúc này. Vui lòng thử lại.');
                }
                set_flash('success', 'Đã liên kết ' . ucfirst($provider) . '.');
                header('Location: ' . BASE_URL . '/index.php?r=hoso#tab-settings');
                exit;
            } catch (Throwable $error) {
                error_log('[auth] authenticated social link failed: ' . get_class($error));
                $this->oauthFail('Không thể liên kết tài khoản lúc này. Vui lòng thử lại.');
            }
        }

        try {
            $account = $this->model->findSocialCustomer($provider, $identity['subject']);
            if ($account) $this->finishSocialLogin($account, $provider);
            $email = $identity['email'];
            if ($email === '' || $this->model->timNhanVienTheoEmail($email)) {
                $this->oauthFail('Hãy dùng tài khoản cá nhân có địa chỉ email hoặc đăng nhập bằng mật khẩu.');
            }

            $account = $this->model->createSocialCustomer($provider, $identity['subject'], $email, explode('@', $email, 2)[0]);
            if ($account) $this->finishSocialLogin($account, $provider);
            $existing = $this->model->timTheoEmail($email);
            if (!$existing || !isset($existing['_id'])) {
                $this->oauthFail('Hãy liên hệ SkinSyntax để xác minh hồ sơ hiện có của email này.');
            }
            $context = $this->requireLoginContext('nguoidung', $existing);
            $_SESSION['oauth_pending_link'] = [
                'auth_version' => $context['auth_version'],
                'provider' => $provider,
                'subject' => $identity['subject'],
                'email' => $email,
                'customer_id' => (string)$existing['_id'],
                'form_token' => bin2hex(random_bytes(32)),
                'expires' => time() + SocialOAuth::FLOW_TTL,
            ];
        } catch (Throwable $error) {
            error_log('[auth] social account lookup failed: ' . get_class($error));
            $this->oauthFail('Không thể kết nối tài khoản lúc này. Vui lòng thử lại.');
        }

        header('Location: ' . BASE_URL . '/index.php?auth=login');
        exit;
    }

    private function finishSocialLogin(array $account, string $provider): never {
        $this->requireLoginContext('nguoidung', $account);
        unset($_SESSION['oauth_pending_link']);
        require_once __DIR__ . '/../services/AccountCartBridge.php';
        AccountCartBridge::attachLoginMerge($this->pdo);
        $this->loginCustomerSession($account);
        $this->recordSuccessfulLoginMethod($provider);
        set_flash('success', 'Đăng nhập bằng ' . ucfirst($provider) . ' thành công.');
        $this->redirectCustomerAfterLogin();
        exit;
    }

    private function confirmSocialEmail(): never {
        $pending = $_SESSION['oauth_pending_link'] ?? null;
        if (!empty($_SESSION['user']) || !$this->validSocialLinkPost($pending) || empty($pending['customer_id'])) {
            $this->oauthFail('Phiên xác nhận liên kết không hợp lệ hoặc đã hết hạn. Vui lòng mở lại nút đăng nhập.');
        }
        $email = $pending['email'];
        try {
            $account = $this->model->timTheoEmail($email);
            if (!$account || (string)$account['_id'] !== $pending['customer_id']
                || AccountAccess::version($pending) !== AccountAccess::version($account)
                || $this->model->timNhanVienTheoEmail($email)) {
                unset($_SESSION['oauth_pending_link']);
                $this->oauthFail('Tài khoản đã thay đổi. Vui lòng bắt đầu lại.');
            }
            $this->requireLoginContext('nguoidung', $account);
            $action = $_POST['oauth_link_action'] ?? '';
            if ($action === 'send_code') {
                $this->sendSocialLinkCode($pending);
            }
            $code = $_POST['oauth_link_code'] ?? '';
            if ($action !== 'verify_code' || !is_string($code)) {
                $this->oauthFail('Yêu cầu xác nhận không hợp lệ.');
            }
            $valid = SocialOAuth::consumeLinkCode($pending, trim($code));
            $_SESSION['oauth_pending_link'] = $pending;
            if (!$valid) {
                $this->oauthFail('Mã không đúng, đã hết hạn hoặc đã dùng. Hãy thử lại hoặc lấy mã mới.');
            }
            if ($this->model->linkSocialCustomer($pending['provider'], $pending['subject'], $account['_id'])) {
                $this->finishSocialLogin($account, $pending['provider']);
            }
        } catch (Throwable $error) {
            error_log('[auth] social email confirmation failed: ' . get_class($error));
        }
        $this->oauthFail('Không thể xác nhận liên kết lúc này. Vui lòng thử lại.');
    }

    private function sendSocialLinkCode(array $pending): never {
        $time = time();
        if (($pending['email_sent_at'] ?? 0) + 60 > $time) {
            $this->oauthFail('Vui lòng đợi một phút trước khi lấy mã mới.');
        }
        $throttle = AuthThrottle::check('social_link_otp', $pending['email']);
        if (!$throttle['allowed']) $this->oauthFail(AuthThrottle::message($throttle['retry_after']));

        $code = (string)random_int(100000, 999999);
        $subject = 'SkinSyntax - Mã xác nhận liên kết ' . ucfirst($pending['provider']);
        $html = '<p>Mã xác nhận liên kết tài khoản SkinSyntax của bạn là <strong>' . $code . '</strong>.</p>'
            . '<p>Mã có hiệu lực tối đa 5 phút và chỉ dùng được một lần.</p>';
        if (!$this->sendHtmlEmail($pending['email'], $subject, $html)) {
            $this->oauthFail('Không gửi được mã qua email. Vui lòng thử lại sau.');
        }
        $pending['email_sent_at'] = $time;
        $pending['email_challenge'] = [
            'hash' => password_hash($code, PASSWORD_BCRYPT),
            'expires' => min($pending['expires'], $time + 300),
            'failed_attempts' => 0,
        ];
        $_SESSION['oauth_pending_link'] = $pending;
        set_flash('success', 'Đã gửi mã xác nhận. Hãy kiểm tra hộp thư của bạn.');
        header('Location: ' . BASE_URL . '/index.php?auth=login');
        exit;
    }

    private function oauthFail(string $message): never {
        set_flash('error', $message);
        $target = !empty($_SESSION['user'])
            ? BASE_URL . '/index.php?r=hoso#tab-settings'
            : BASE_URL . '/index.php?auth=login';
        header('Location: ' . $target);
        exit;
    }

    private function oauthJson(string $url, array $options = []): array {
        if ($this->oauthTransport !== null) return ($this->oauthTransport)($url, $options);
        $result = $this->httpRequest($url, $options);
        if ($result['status'] !== 200) return [];
        $payload = json_decode($result['body'], true);
        return is_array($payload) ? $payload : [];
    }

    private function exchangeGoogleIdentity(array $config, array $flow, string $code): ?array {
        $token = $this->oauthJson($config['token_url'], [
            'method' => 'POST',
            'headers' => ['Content-Type: application/x-www-form-urlencoded'],
            'body' => http_build_query([
                'code' => $code,
                'client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'],
                'redirect_uri' => $flow['redirect'],
                'grant_type' => 'authorization_code',
                'code_verifier' => $flow['verifier'],
            ]),
        ]);
        if (!is_string($token['id_token'] ?? null)) return null;
        return SocialOAuth::googleIdentity(
            $token['id_token'], $config['client_id'], $flow['nonce'],
            fn(): array => $this->oauthJson('https://www.googleapis.com/oauth2/v1/certs')
        );
    }

    private function exchangeFacebookIdentity(array $config, array $flow, string $code): ?array {
        $graph = $config['graph_url'];
        $token = $this->oauthJson($config['token_url'] . '?' . http_build_query([
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $flow['redirect'],
            'code' => $code,
        ]));
        $access = $token['access_token'] ?? null;
        if (!is_string($access) || $access === '' || preg_match('/[\x00-\x20\x7f]/', $access)) return null;

        $debug = $this->oauthJson($graph . '/debug_token?' . http_build_query(['input_token' => $access]),
            ['headers' => ['Authorization: Bearer ' . $config['client_id'] . '|' . $config['client_secret']]]);
        if (!is_array($debug['data'] ?? null) || ($debug['data']['is_valid'] ?? false) !== true) return null;
        $profile = $this->oauthJson($graph . '/me?' . http_build_query([
            'fields' => 'id,email',
            'appsecret_proof' => hash_hmac('sha256', $access, $config['client_secret']),
        ]), ['headers' => ['Authorization: Bearer ' . $access]]);
        return SocialOAuth::facebookIdentity($debug['data'], $profile, $config['client_id']);
    }

    private function linkPendingSocialLogin(array $account): void {
        $link = $_SESSION['oauth_pending_link'] ?? null;
        unset($_SESSION['oauth_pending_link']);
        if (!is_array($link)) return;
        if (!$this->validSocialLinkPost($link) || AccountAccess::version($link) !== AccountAccess::version($account)) {
            set_flash('error', 'Phiên xác nhận liên kết đã hết hạn. Hãy mở lại nút đăng nhập Google hoặc Facebook để thử lại.');
            return;
        }
        if (!hash_equals($link['email'], strtolower(trim((string)$account['email']))) || !isset($account['_id'])
            || (isset($link['customer_id']) && $link['customer_id'] !== (string)$account['_id'])) {
            set_flash('error', 'Hãy dùng đúng email của tài khoản đã chọn trên Google hoặc Facebook để liên kết.');
            return;
        }

        try {
            if ($this->model->linkSocialCustomer($link['provider'], $link['subject'], $account['_id'])) {
                set_flash('success', 'Đã liên kết đăng nhập ' . ucfirst($link['provider']) . '.');
                return;
            }
        } catch (Throwable $error) {
            error_log('[auth] social account link failed: ' . get_class($error));
        }
        set_flash('error', 'Không thể liên kết tài khoản này. Bạn vẫn có thể dùng email và mật khẩu.');
    }

    private function validSocialLinkPost(mixed $link): bool {
        if (!is_array($link) || ($link['expires'] ?? 0) <= time()) return false;
        $token = $_POST['oauth_link_token'] ?? '';
        $expectedToken = $link['form_token'] ?? '';
        if (!is_string($token) || $expectedToken === '' || !hash_equals($expectedToken, $token)) return false;

        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $base = parse_url($this->appBaseUrl());
        $expectedOrigin = ($base['scheme'] ?? 'https') . '://' . ($base['host'] ?? '')
            . (isset($base['port']) ? ':' . $base['port'] : '');
        return is_string($origin) && ($origin === '' || $origin === 'null' || hash_equals($expectedOrigin, $origin));
    }

    public function dangky() {
        header('Location: ' . BASE_URL . '/index.php?auth=register');
        exit;
    }

    private function buildSignupOldInput(): array {
        return [
            'ho_ten' => trim((string)($_POST['ho_ten'] ?? '')),
            'email' => trim((string)($_POST['email'] ?? '')),
            'gioi_tinh' => trim((string)($_POST['gioi_tinh'] ?? 'Khong xac dinh')),
            'ngay_sinh' => trim((string)($_POST['ngay_sinh'] ?? '')),
            'thang_sinh' => trim((string)($_POST['thang_sinh'] ?? '')),
            'nam_sinh' => trim((string)($_POST['nam_sinh'] ?? '')),
            'terms_agree' => isset($_POST['terms_agree']) ? '1' : '0',
            'email_opt_in' => isset($_POST['email_opt_in']) ? '1' : '0',
            'privacy_consent' => isset($_POST['privacy_consent']) ? '1' : '0',
        ];
    }

    private function validatePasswordStrength(string $password): bool {
        return (bool)preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z\d]).{8,32}$/', $password);
    }

    private function jsonResponse(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function buildSignupOtpSession(): array {
        $data = $_SESSION['signup_email_otp'] ?? [];
        return is_array($data) ? $data : [];
    }

    private function generateSignupOtpCode(): string {
        return (string)random_int(100000, 999999);
    }

    private function clearSignupOtp(): void {
        unset($_SESSION['signup_email_otp']);
    }

    private function sendSignupOtpEmail(string $email, string $otpCode): bool {
        $subject = 'SkinSyntax - Mã OTP đăng ký';
        $html = '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#1f2937">'
            . '<h2 style="margin-bottom:12px">Xác thực đăng ký tài khoản</h2>'
            . '<p>Chào bạn,</p>'
            . '<p>Đây là mã OTP để hoàn tất đăng ký tài khoản SkinSyntax:</p>'
            . '<div style="display:inline-block;padding:14px 20px;background:#0f6b3e;color:#fff;border-radius:12px;font-size:28px;font-weight:800;letter-spacing:0.2em">' . h($otpCode) . '</div>'
            . '<p style="margin-top:16px">Mã có hiệu lực trong 10 phút. Vui lòng không chia sẻ mã này cho người khác.</p>'
            . '</div>';

        return $this->sendHtmlEmail($email, $subject, $html);
    }

    public function guiCaptchaDangKy(): void {
        $this->jsonResponse([
            'ok' => false,
            'message' => 'Vui lòng tải lại trang để dùng xác minh bảo mật mới.',
        ], 410);
    }

    public function guiOtpDangKy(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonResponse(['ok' => false, 'message' => 'Method not allowed.'], 405);
        }

        $raw = file_get_contents('php://input');
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            $data = $_POST;
        }

        if (!$this->validSignupToken($data['signup_token'] ?? null)) {
            $this->jsonResponse(['ok' => false, 'field' => '', 'message' => 'Phiên đăng ký đã hết hạn. Vui lòng tải lại trang.'], 403);
        }
        $email = is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Vui lòng nhập email hợp lệ để nhận OTP.'], 422);
        }

        // Giới hạn gửi OTP đăng ký (không phụ thuộc cooldown theo phiên).
        $t = AuthThrottle::check('signup_otp', $email);
        if (!$t['allowed']) {
            $this->jsonResponse(['ok' => false, 'message' => AuthThrottle::message($t['retry_after']), 'retry_after' => $t['retry_after']], 429);
        }

        $verification = SignupTurnstile::fromEnv()->verify($data['cf-turnstile-response'] ?? null);
        if (!$verification['ok']) {
            $this->jsonResponse(['ok' => false, 'field' => 'captcha', 'message' => $verification['message']], $verification['status']);
        }

        if ($this->model->timTheoEmail($email)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Email này đã tồn tại trong hệ thống.'], 409);
        }

        $otpState = $this->buildSignupOtpSession();
        $lastSentAt = (int)($otpState['sent_at'] ?? 0);
        if ($lastSentAt > 0 && (time() - $lastSentAt) < 60 && strcasecmp((string)($otpState['email'] ?? ''), $email) === 0) {
            $remaining = 60 - (time() - $lastSentAt);
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Bạn vừa yêu cầu OTP. Vui lòng chờ ' . max(1, $remaining) . ' giây rồi thử lại.',
                'retry_after' => max(1, $remaining),
            ], 429);
        }

        $otpCode = $this->generateSignupOtpCode();
        if (!$this->sendSignupOtpEmail($email, $otpCode)) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Không gửi được email OTP. Hãy kiểm tra cấu hình mail của PHP/XAMPP rồi thử lại.',
            ], 500);
        }

        $_SESSION['signup_email_otp'] = [
            'email' => $email,
            'otp_hash' => hash('sha256', $otpCode),
            'expires_at' => time() + (10 * 60),
            'sent_at' => time(),
            'verified' => false,
            'turnstile_verified' => true,
        ];

        $this->jsonResponse([
            'ok' => true,
            'message' => 'OTP đã được gửi tới email của bạn. Mã có hiệu lực trong 10 phút.',
        ]);
    }

    public function xulydangky() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            return;
        }
        if (!$this->validSignupToken($_POST['signup_token'] ?? null)) {
            set_flash('error', 'Phiên đăng ký đã hết hạn. Vui lòng tải lại trang.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }
        $hoTen = trim($_POST['ho_ten'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $matkhau = $_POST['mat_khau'] ?? '';
        $matkhau2 = $_POST['mat_khau2'] ?? '';
        $otp = trim((string)($_POST['otp'] ?? ''));

        $_SESSION['signup_old'] = $this->buildSignupOldInput();

        if ($hoTen === '' || $email === '' || $matkhau === '' || $matkhau2 === '') {
            set_flash('error', 'Vui lòng nhập đầy đủ thông tin.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        $otpState = $this->buildSignupOtpSession();
        if ($otp === '' || ($otpState['turnstile_verified'] ?? false) !== true) {
            set_flash('error', 'Vui lòng nhập mã OTP đã được gửi về email.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if (strcasecmp((string)($otpState['email'] ?? ''), $email) !== 0) {
            set_flash('error', 'OTP hiện tại không khớp với email đăng ký. Vui lòng lấy lại mã mới.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if ((int)($otpState['expires_at'] ?? 0) <= time()) {
            $this->clearSignupOtp();
            set_flash('error', 'OTP đã hết hạn. Vui lòng lấy mã mới.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        // Nhập sai OTP quá nhiều lần -> bắt lấy mã mới.
        if (AuthThrottle::otpLocked($otpState)) {
            $this->clearSignupOtp();
            set_flash('error', 'Bạn đã nhập sai OTP quá nhiều lần. Vui lòng lấy mã OTP mới.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if (!hash_equals((string)($otpState['otp_hash'] ?? ''), hash('sha256', $otp))) {
            $r = AuthThrottle::otpFailed($otpState);
            if ($r['locked']) {
                $this->clearSignupOtp();
                set_flash('error', 'Bạn đã nhập sai OTP quá nhiều lần. Vui lòng lấy mã OTP mới.');
            } else {
                $_SESSION['signup_email_otp'] = $r['state'];
                set_flash('error', 'OTP không đúng. Vui lòng kiểm tra lại email của bạn.');
            }
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if (!$this->validatePasswordStrength($matkhau)) {
            set_flash('error', 'Mật khẩu phải dài 8-32 ký tự và có chữ in hoa, chữ in thường, số, ký tự đặc biệt.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if ($matkhau !== $matkhau2) {
            set_flash('error', 'Mật khẩu nhập lại không khớp.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if (!isset($_POST['terms_agree']) || !isset($_POST['privacy_consent'])) {
            set_flash('error', 'Bạn cần đồng ý với điều kiện giao dịch và chính sách dữ liệu của SkinSyntax để đăng ký.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        if ($this->model->timTheoEmail($email)) {
            set_flash('error', 'Email đã tồn tại.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }

        try {
            $created = $this->model->taoMoi($hoTen, $email, $matkhau, [
                'terms_agree' => isset($_POST['terms_agree']),
                'privacy_consent' => isset($_POST['privacy_consent']),
            ]);
        } catch (Throwable $e) {
            error_log('[auth] customer registration failed: ' . get_class($e));
            $created = false;
        }
        if (!$created) {
            set_flash('error', 'Không thể tạo tài khoản lúc này. Vui lòng thử lại sau.');
            header('Location: ' . BASE_URL . '/index.php?auth=register');
            exit;
        }
        unset($_SESSION['signup_old']);
        unset($_SESSION['signup_captcha'], $_SESSION['signup_form_token']);
        $this->clearSignupOtp();

        $_SESSION['pending_survey'] = [
            'ho_ten' => $hoTen,
            'email' => $email,
            'source' => 'signup',
        ];

        set_flash('success', 'Đăng ký thành công. Bạn có thể làm khảo sát để nhận gợi ý chính xác hơn.');
        header("Location: " . BASE_URL . "/index.php?r=khaosat");
        exit;
    }

    public function khaosat() {
        $pending = $_SESSION['pending_survey'] ?? null;

        if (!$pending) {
            $user = $_SESSION['user'] ?? null;
            if ($user && !empty($user['email'])) {
                $pending = [
                    'ho_ten' => (string)($user['ho_ten'] ?? ''),
                    'email' => (string)($user['email'] ?? ''),
                    'source' => 'login',
                ];
                $_SESSION['pending_survey'] = $pending;
            } else {
                set_flash('error', 'Vui lòng đăng ký hoặc đăng nhập trước khi làm khảo sát.');
                header("Location: " . BASE_URL . "/index.php?r=dangnhap");
                exit;
            }
        }

        $khachHang = [];
        $skinProfile = [];
        $email = trim((string)($pending['email'] ?? ''));
        $profileId = trim((string)($_GET['profile_id'] ?? ($pending['profile_id'] ?? '')));
        if ($email !== '') {
            try {
                $taiKhoanModel = new TaiKhoan($this->pdo);
                $khachHang = $taiKhoanModel->getKhachHangByEmail($email) ?? [];
                $skinProfile = $profileId !== ''
                    ? ($this->findOwnedSkinProfile($taiKhoanModel, $email, $profileId) ?? [])
                    : ($taiKhoanModel->getSkinProfileByEmail($email) ?? []);
                if ($profileId !== '' && empty($skinProfile)) {
                    $profileId = '';
                }
            } catch (Throwable $e) {
                $khachHang = [];
                $skinProfile = [];
                $profileId = '';
            }
        }
        if ($profileId !== '') {
            $pending['profile_id'] = $profileId;
            $_SESSION['pending_survey'] = $pending;
        } else {
            unset($pending['profile_id']);
            $_SESSION['pending_survey'] = $pending;
        }

        $this->render('auth/khaosat', [
            'pending' => $pending,
            'khachHang' => $khachHang,
            'skinProfile' => $skinProfile,
        ]);
    }

    private function findOwnedSkinProfile(TaiKhoan $model, string $email, string $profileId): ?array {
        foreach ($model->getSkinProfilesByEmail($email) as $profile) {
            if ((string)($profile['profile_id'] ?? '') === $profileId && empty($profile['is_primary'])) {
                return $profile;
            }
        }
        return null;
    }

    public function xulykhaosat() {
        $pending = $_SESSION['pending_survey'] ?? null;
        if (!$pending) {
            set_flash('error', 'Phiên khảo sát đã hết hạn.');
            header("Location: " . BASE_URL . "/index.php?r=dangnhap");
            exit;
        }

        $hoTen = trim((string)($pending['ho_ten'] ?? ''));
        $email = trim((string)($pending['email'] ?? ''));

        if ($hoTen === '' || $email === '') {
            set_flash('error', 'Không xác định được người dùng khảo sát.');
            header("Location: " . BASE_URL . "/index.php?r=dangnhap");
            exit;
        }

        if (($_POST['skip'] ?? '') === '1') {
            $this->model->ensureKhachHang($hoTen, $email);
            $source = (string)($pending['source'] ?? 'signup');
            unset($_SESSION['pending_survey']);
            set_flash('success', 'Bạn đã bỏ qua khảo sát. Có thể cập nhật lại sau bất kỳ lúc nào.');
            if ($source === 'login') {
                header("Location: " . BASE_URL . "/index.php?r=home");
            } else {
                header("Location: " . BASE_URL . "/index.php?r=dangnhap");
            }
            exit;
        }

        $q5 = $_POST['q5'] ?? [];
        $q7 = $_POST['q7'] ?? [];
        $q8 = $_POST['q8'] ?? [];
        $q9 = $_POST['q9'] ?? [];
        $q11 = $_POST['q11'] ?? [];
        $q12 = $_POST['q12'] ?? [];

        if (!is_array($q5)) $q5 = [$q5];
        if (!is_array($q7)) $q7 = [$q7];
        if (!is_array($q8)) $q8 = [$q8];
        if (!is_array($q9)) $q9 = [$q9];
        if (!is_array($q11)) $q11 = [$q11];
        if (!is_array($q12)) $q12 = [$q12];

        $q5 = array_values(array_filter(array_map('trim', $q5), fn($v) => $v !== ''));
        $q7 = array_values(array_filter(array_map('trim', $q7), fn($v) => $v !== ''));
        $q8 = array_values(array_filter(array_map('trim', $q8), fn($v) => $v !== ''));
        $q9 = array_values(array_filter(array_map('trim', $q9), fn($v) => $v !== ''));
        $q11 = array_values(array_filter(array_map('trim', $q11), fn($v) => $v !== ''));
        $q12 = array_values(array_filter(array_map('trim', $q12), fn($v) => $v !== ''));

        $q1 = trim((string)($_POST['q1'] ?? '')); // gioi_tinh
        $q2 = trim((string)($_POST['q2'] ?? '')); // nam_sinh
        $q3 = trim((string)($_POST['q3'] ?? '')); // loai_da
        $q4 = trim((string)($_POST['q4'] ?? '')); // nhay cam
        $q6 = trim((string)($_POST['q6'] ?? '')); // muc tieu
        $q10 = trim((string)($_POST['q10'] ?? '')); // ngan_sach bucket

        $requiredFailed = ($q1 === '' || $q2 === '' || $q3 === '' || $q4 === '' || empty($q5) || empty($q9) || $q10 === '' || ($_POST['confirm_profile_save'] ?? '') !== '1');
        if ($requiredFailed) {
            set_flash('error', 'Vui lòng trả lời đầy đủ, xác nhận lại dữ liệu và bấm Bỏ qua nếu chưa muốn lưu hồ sơ.');
            header("Location: " . BASE_URL . "/index.php?r=khaosat");
            exit;
        }

        $budgetMap = [
            'duoi_200k' => 200000,
            '200_500k' => 500000,
            '500_1000k' => 1000000,
            'tren_1000k' => 1500000,
        ];

        $currentYear = (int)date('Y');
        $namSinh = ctype_digit($q2) ? (int)$q2 : null;
        if ($namSinh === null || $namSinh < 1970 || $namSinh > max($currentYear, 2010)) {
            set_flash('error', 'Năm sinh không hợp lệ. Vui lòng chọn lại.');
            header("Location: " . BASE_URL . "/index.php?r=khaosat");
            exit;
        }

        $thanhPhanTranh = $q9;
        if (in_array('KhongCo', $thanhPhanTranh, true)) {
            $thanhPhanTranh = ['Không có / Không quan tâm'];
        }

        $tieuChiUuTienParts = [];
        if (!empty($q7)) $tieuChiUuTienParts[] = 'Kết cấu: ' . implode(', ', $q7);
        if (!empty($q8)) $tieuChiUuTienParts[] = 'Hoạt chất: ' . implode(', ', $q8);

        $tinhTrangParts = ['Khảo sát đăng nhập'];
        if (!empty($q11)) $tinhTrangParts[] = 'Xuất xứ ưa thích: ' . implode(', ', $q11);
        if (!empty($q12)) $tinhTrangParts[] = 'Thương hiệu ưu tiên: ' . implode(', ', $q12);

        $payload = [
            'gioi_tinh' => $q1,
            'loai_da' => $q3,
            'nam_sinh' => $namSinh,
            'muc_do_nhay_cam' => $q4,
            'van_de_da' => implode(', ', $q5),
            'muc_do_mun' => null,
            'muc_tieu_cham_soc' => ($q6 !== '' ? $q6 : null),
            'tieu_chi_uu_tien' => (!empty($tieuChiUuTienParts) ? implode(' | ', $tieuChiUuTienParts) : null),
            'tinh_trang_dac_biet' => implode(' | ', $tinhTrangParts),
            'kinh_nghiem_skincare' => (!empty($q11) ? implode(', ', $q11) : null),
            'so_buoc_skincare' => (!empty($q12) ? implode(', ', $q12) : null),
            'thanh_phan_tranh' => (!empty($thanhPhanTranh) ? implode(', ', $thanhPhanTranh) : null),
            'ngan_sach' => $budgetMap[$q10] ?? null,
        ];
        $targetProfileId = trim((string)($pending['profile_id'] ?? ''));
        if ($targetProfileId !== '') {
            $payload['_profile_id'] = $targetProfileId;
        }

        try {
            $ok = $this->model->luuKhaoSatKhachHang($hoTen, $email, $payload);
        } catch (Throwable $e) {
            error_log('luuKhaoSatKhachHang failed: ' . $e->getMessage());
            $ok = false;
        }
        if (!$ok) {
            set_flash('error', 'Không thể lưu khảo sát. Vui lòng thử lại.');
            header("Location: " . BASE_URL . "/index.php?r=khaosat");
            exit;
        }

        $source = (string)($pending['source'] ?? 'signup');
        unset($_SESSION['pending_survey']);
        $_SESSION['syna_survey_success'] = 1;
        set_flash('success', 'Cảm ơn bạn đã hoàn thành khảo sát. Dữ liệu đã được lưu để cải thiện gợi ý.');
        if ($source === 'login') {
            header("Location: " . BASE_URL . "/index.php?r=goiy");
        } else {
            header("Location: " . BASE_URL . "/index.php?r=dangnhap");
        }
        exit;
    }

    public function dangxuat() {
        unset($_SESSION['user'], $_SESSION['auth_context']);
        $_SESSION['flash'] = [];
        set_flash('success', 'Đã đăng xuất.');
        header("Location: " . BASE_URL . "/index.php?r=home");
        exit;
    }

    public function logout() {
        $this->dangxuat();
    }
}
