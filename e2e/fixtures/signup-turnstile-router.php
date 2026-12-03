<?php
// Only the disposable test server uses this router; production entry points never include it.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/__fixture/')) {
    if (getenv('DB_MODE') !== 'local' || getenv('MONGO_DB_NAME') !== 'skinsyntax_signup_turnstile_fixture') {
        http_response_code(403); exit;
    }
    session_start();
    if ($path === '/__fixture/expire') $_SESSION['signup_email_otp']['expires_at'] = time() - 1;
    elseif ($path === '/__fixture/resend') $_SESSION['signup_email_otp']['sent_at'] = time() - 61;
    else { http_response_code(404); exit; }
    header('Content-Type: application/json');
    echo '{"ok":true}';
    return;
}
return false;
