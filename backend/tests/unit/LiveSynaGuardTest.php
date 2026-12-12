<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/services/SupportKnowledge.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveSynaGuard.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$P = [['id' => '103', 'price' => 380000, 'live_price' => 299000], ['id' => '101', 'price' => 120000, 'live_price' => null]];
$F = ['bioderma', 'la roche-posay'];
$acc = static fn(string $a, array $ids = ['103'], ?array $f = null): bool => LiveSynaGuard::accept($a, $ids, $GLOBALS['P'], $f ?? $GLOBALS['F']);

$check('accepts_clean', $acc('Serum Klairs hợp da dầu, giá trong phiên 299.000 đ.'));
$check('accepts_k_suffix', $acc('chỉ 299k thôi'));
$check('accepts_nghin', $acc('299 nghìn'));
$check('accepts_no_space_d', $acc('299.000đ'));
$check('rejects_wrong_price', !$acc('199.000 đ'));
$check('rejects_260k', !$acc('260k'));
$check('rejects_empty', !$acc(''));
$check('rejects_601_chars', !$acc(str_repeat('a', 601)));
$check('accepts_600_chars', $acc(str_repeat('a', 600)));
$check('rejects_foreign_id', !$acc('Serum hợp da dầu.', ['104']));
$check('rejects_url', !$acc('xem https://x.vn'));
$check('rejects_email', !$acc('mail a@b.vn'));
$check('rejects_phone', !$acc('gọi 0901234567'));
$check('rejects_foreign_brand', !$acc('Bioderma cũng tốt'));
$check('ignores_short_brand', $acc('ab là ab', ['103'], ['ab']));
$check('rejects_medical', !$acc('dùng là chữa khỏi mụn'));
$check('allows_dermatologist', $acc('nên gặp bác sĩ da liễu'));
$check('amounts_parse', LiveSynaGuard::amounts('299.000 đ và 120k') === [299000, 120000]);

$check('rejects_bare_9_digits', !$acc('Gọi 1900123456 nhé'));
$check('rejects_123456789', !$acc('Số 123456789'));
$check('rejects_grouped_phone', !$acc('Gọi 0912 345 678'));
$check('accepts_2m_price', LiveSynaGuard::accept('Giá 2.000.000đ', ['103'], [['id' => '103', 'price' => 2000000, 'live_price' => null]], $F));
$check('ignores_3D', $acc('Hyaluronic 3D thấm sâu'));
$check('ignores_5d', $acc('Serum 5d mỗi ngày'));
$check('ignores_10_d', $acc('Dùng 10 d'));
$check('still_rejects_199k_d', !$acc('Giá 199.000đ'));
$check('accepts_15k_counts', LiveSynaGuard::amounts('15k') === [15000]);
$check('accepts_percent_spf', $acc('Vitamin C 10%, SPF 50+, 0.5% retinol'));
$check('accepts_ph_grams', $acc('pH 5.5, dung tích 340g'));

// F2: common-word brands and diacritic-aware medical phrases
$accF = static fn(string $a, array $f): bool => LiveSynaGuard::accept($a, ['103'], $GLOBALS['P'], $f);
$check('f2_oxy_hoa_accepted', $accF('Vitamin C giúp chống oxy hóa rất tốt.', ['OXY']));
$check('f2_oxy_brand_rejected', !$accF('OXY Deep Wash rất hợp da dầu.', ['OXY']));
$check('f2_p_acnes_accepted', $accF('Mụn do vi khuẩn P. acnes gây ra.', ['Acnes']));
$check('f2_p_acnes_cap_accepted', $accF('Mụn do vi khuẩn P. Acnes gây ra.', ['Acnes']));
$check('f2_acnes_brand_rejected', !$accF('Acnes Sealing Jell cũng hợp da dầu.', ['Acnes']));
$check('f2_simple_word_accepted', $accF('Quy trình simple thôi bạn nhé.', ['Simple']));
$check('f2_simple_brand_rejected', !$accF('Simple Kind to Skin rất dịu nhẹ.', ['Simple']));
$check('f2_chua_khoi_accepted', $accF('Nếu mụn chưa khỏi thì bạn nên gặp bác sĩ da liễu.', []));
$check('f2_chua_khoi_cured_rejected', !$accF('Sản phẩm giúp chữa khỏi mụn.', []));
$check('f2_folded_chua_khoi_rejected', !$accF('san pham giup chua khoi mun', []));
$check('f2_dac_tri_rejected', !$accF('Kem này đặc trị mụn.', []));
$check('f2_khoi_han_rejected', !$accF('Dùng là khỏi hẳn mụn.', []));
$check('f2_normal_brand_still_rejected', !$accF('Bioderma cũng tốt', ['Bioderma']));
$check('f2_folded_brand_list_still_works', !$accF('Bioderma cũng tốt', ['bioderma']));

// F6: money parsing
$check('f6_space_sep_rejected', !$acc('Giá 199 000 đ'));
$check('f6_space_sep_accepted', LiveSynaGuard::accept('Giá 439 000 đ', ['103'], [['id' => '103', 'price' => 439000, 'live_price' => null]], $F));
$check('f6_dong_rejected', !$acc('199.000 đồng'));
$check('f6_dong_accepted', $acc('299.000 đồng'));
$check('f6_trieu_rejected', !$acc('1,2 triệu'));
$check('f6_tr_rejected', !$acc('chỉ 1.2tr thôi'));
$check('f6_trieu_accepted', LiveSynaGuard::accept('Giá 1,2 triệu', ['103'], [['id' => '103', 'price' => 1200000, 'live_price' => null]], $F));
$check('f6_amounts_trieu', LiveSynaGuard::amounts('1,2 triệu và 2tr') === [1200000, 2000000]);
$check('f6_amounts_space', LiveSynaGuard::amounts('199 000 đ') === [199000]);
$check('f6_small_still_ignored', LiveSynaGuard::amounts('Dùng 10 d, 5 triệu') === [5000000]);

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
