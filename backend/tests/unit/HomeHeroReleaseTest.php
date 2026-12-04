<?php
declare(strict_types=1);

// Exercise the exact shared view used by streamed and ordinary home responses.
// No database, network, application configuration or real session is loaded.
define('BASE_URL', 'https://store.example.test');
require_once __DIR__ . '/../../../frontend/views/helpers.php';
$root = dirname(__DIR__, 3);
$partial = $root . '/frontend/views/partials/home_hero.php';
if (!is_file($partial)) throw new RuntimeException('Release omitted the shared home hero.');

set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
try {
    foreach ([false, true] as $isLoggedIn) {
        $_SESSION = $isLoggedIn ? ['user' => ['nickname' => '<img src=x onerror=alert(1)>']] : [];
        $userProfile = [];
        $synaSurveyCompleted = $isLoggedIn;
        ob_start();
        require $partial;
        $html = ob_get_clean();
        foreach (['data-syna-hero', 'data-syna-open-chat', 'r=tatca', 'r=khaosat', 'r=khaosatnhanh',
                  'syna-mascot.js', 'syna_talking_2-storefront-v1.webp', '</section>'] as $marker) {
            if (!str_contains($html, $marker)) throw new RuntimeException('Missing hero behavior: ' . $marker);
        }
        if (str_contains($html, '<img src=x')) throw new RuntimeException('Greeting was not escaped.');
        if (!preg_match('/data-syna-speech="([^"]+)"/', $html, $match)) throw new RuntimeException('Speech missing.');
        $sentences = json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
        if (count($sentences) !== 4) throw new RuntimeException('Speech sequence changed.');
        if (!str_contains($html, 'data-syna-survey-completed="' . ($isLoggedIn ? '1' : '0') . '"')) {
            throw new RuntimeException('Survey state changed.');
        }
    }
    foreach (['assets/js/syna-mascot.js', 'assets/images/syna_talking_2-storefront-v1.webp'] as $asset) {
        if (!is_file($root . '/frontend/public/' . $asset)) throw new RuntimeException('Hero asset omitted: ' . $asset);
    }
    echo "PASS released home hero renders guest/account states, safe speech, survey, chat and real assets\n";
} finally {
    restore_error_handler();
}
