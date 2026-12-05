<?php
// Render the actual admin view without a DB or changes to account tiers.
declare(strict_types=1);
require_once __DIR__.'/../../frontend/views/helpers.php';
$customers = array_map(static fn($tier)=>['loaikh'=>$tier], ['Thuong','Thường','thuong','VIP','Kim Cuong','Kim Cương']);
ob_start();
require __DIR__.'/../../frontend/views/admin/users.php';
$html = (string)ob_get_clean();
preg_match_all('/<span class="loyalty-chip ([^"]+)">([^<]+)<\/span>/u', $html, $matches);
if ($matches[2] !== ['Thường','Thường','Thường','VIP','Kim Cương','Kim Cương']) throw new RuntimeException('Tier display labels differ');
if ($matches[1] !== ['loyalty-chip--regular','loyalty-chip--regular','loyalty-chip--regular','loyalty-chip--vip','loyalty-chip--diamond','loyalty-chip--diamond']) throw new RuntimeException('Tier badge styles differ');
echo "PASS 6 stored tier variants render consistent labels/styles\n";
