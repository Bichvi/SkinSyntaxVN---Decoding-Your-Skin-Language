<?php
// Synthetic browser fixture only: no database, account login, OTP or real order.
if (PHP_SAPI !== 'cli') exit(2);
define('BASE_URL', '');
$_SESSION = ['user' => ['id' => 'history-fixture', 'email' => 'history@example.test', 'ho_ten' => 'History fixture']];
$pdo = (object)[];
require __DIR__ . '/../../../frontend/views/helpers.php';
ob_start();
require __DIR__ . '/../../../frontend/views/components/ai_chat_widget.php';
$html = (string)ob_get_clean();
echo '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>', str_replace('data-agent-v2="0"', 'data-agent-v2="1"', $html), '</body></html>';
