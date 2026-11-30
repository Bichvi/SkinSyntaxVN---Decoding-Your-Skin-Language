<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/services/ContentCmsDomain.php';

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $ok) use (&$checks, &$failures): void {
    $checks++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
};

$payload = ContentCmsDomain::sanitizeHtml(
    '<p onclick="alert(1)" onmouseover="evil()">ok</p>'
    . '<a href="javascript:alert(1)" onclick="evil()">bad</a>'
    . "<a href='https://example.test'>safe</a>"
    . '<script>alert(1)</script><iframe src="x"></iframe>'
);
$check('sanitizer removes quoted and single-quoted event handlers', !str_contains($payload, 'onclick') && !str_contains($payload, 'onmouseover'));
$check('sanitizer removes unsafe URL schemes', !str_contains($payload, 'javascript:'));
$check('sanitizer preserves safe links', str_contains($payload, 'https://example.test'));
$check('sanitizer removes active content blocks', !str_contains($payload, '<script') && !str_contains($payload, '<iframe'));
$check('sanitizer keeps approved text markup', str_contains($payload, '<p>ok</p>'));

$check('writer cannot publish', !ContentCmsDomain::canTransition('pending_review', 'published', 'writer'));
$check('editor can publish review queue', ContentCmsDomain::canTransition('pending_review', 'published', 'editor'));
$check('editor can archive published article', ContentCmsDomain::canTransition('published', 'archived', 'editor'));
$check('editor cannot restore archived article', !ContentCmsDomain::canTransition('archived', 'draft', 'editor'));
$check('admin can restore archived article', ContentCmsDomain::canTransition('archived', 'draft', 'admin'));

echo PHP_EOL . $checks . ' checks, ' . $failures . ' failures' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
