<?php
declare(strict_types=1);

/**
 * Static contract test for the account-page password recovery entry point.
 * It intentionally avoids sending email or mutating reset-token data.
 */

$projectRoot = dirname(__DIR__, 2);
$profileView = file_get_contents($projectRoot . '/frontend/views/hoso.php') ?: '';
$authController = file_get_contents($projectRoot . '/backend/app/controllers/AuthController.php') ?: '';

$passed = 0;
$failed = 0;
$check = static function (string $title, bool $condition) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "PASS {$title}\n";
        return;
    }

    $failed++;
    echo "FAIL {$title}\n";
};

$check(
    'account settings posts to the existing reset-email route',
    str_contains($profileView, 'action="<?= BASE_URL ?>/index.php?r=gui_lien_ket_dat_lai"')
);
$check(
    'account settings identifies the safe return target',
    str_contains($profileView, 'name="return_to" value="hoso_settings"')
);
$check(
    'reset request uses the authenticated session email on the account page',
    str_contains($authController, "? trim((string)\$_SESSION['user']['email'])")
);
$check(
    'reset result returns to the account settings tab',
    str_contains($authController, "'/index.php?r=hoso#tab-settings'")
);
$check(
    'account settings renders dedicated success and error feedback',
    str_contains($profileView, "get_flash('password_reset_success')")
        && str_contains($profileView, "get_flash('password_reset_error')")
);

$total = $passed + $failed;
echo "\nAccount password recovery contract: {$passed}/{$total} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
