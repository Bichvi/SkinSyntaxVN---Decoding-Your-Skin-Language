<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/models/MascotDeal.php';
require_once __DIR__ . '/../../app/services/MascotLiveClock.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$campaign = [
    'started_at_ts' => 1000,
    'ends_at_ts' => 1600,
    'duration_seconds' => 600,
    'status' => 'LIVE',
    'program' => [
        ['segment_id' => 's0', 'kind' => 'intro', 'product_id' => null, 'start' => 0, 'end' => 30],
        ['segment_id' => 's1', 'kind' => 'product', 'product_id' => 'A', 'start' => 30, 'end' => 120],
        ['segment_id' => 's2', 'kind' => 'product', 'product_id' => 'B', 'start' => 120, 'end' => 200],
        ['segment_id' => 's3', 'kind' => 'product', 'product_id' => 'A', 'start' => 200, 'end' => 300],
        ['segment_id' => 's4', 'kind' => 'outro', 'product_id' => null, 'start' => 300, 'end' => 600],
    ],
];

// position
$check('position_before_start', MascotLiveClock::position(900, 1000, 600.0) === 0.0);
$check('position_inside', MascotLiveClock::position(1100, 1000, 600.0) === 100.0);
$check('position_loops_like_js', MascotLiveClock::position(1650, 1000, 600.0) === 50.0);
$check('position_duration_zero', MascotLiveClock::position(1100, 1000, 0.0) === 0.0);
$check('position_duration_negative', MascotLiveClock::position(1100, 1000, -5.0) === 0.0);
$check('position_duration_nan', MascotLiveClock::position(1100, 1000, NAN) === 0.0);

// currentProduct
$check('current_intro_null', MascotLiveClock::currentProduct($campaign, 1010) === null);
$check('current_product_a', MascotLiveClock::currentProduct($campaign, 1030) === 'A');
$check('current_product_end_exclusive', MascotLiveClock::currentProduct($campaign, 1120) === 'B');
$check('current_second_segment_a', MascotLiveClock::currentProduct($campaign, 1250) === 'A');
$check('current_outro_null', MascotLiveClock::currentProduct($campaign, 1400) === null);
$check('current_after_end_null', MascotLiveClock::currentProduct($campaign, 1700) === null);
$check('current_no_program_null', MascotLiveClock::currentProduct(['started_at_ts' => 1000, 'ends_at_ts' => 1600, 'duration_seconds' => 600], 1100) === null);

// dealWindow
$w = MascotLiveClock::dealWindow($campaign, 'A', 1);
$check('window_first_segment_used', $w === ['opens_at' => 1030, 'closes_at' => 1090]);
$w = MascotLiveClock::dealWindow($campaign, 'B', 240);
$check('window_clipped_at_ends_at', $w === ['opens_at' => 1120, 'closes_at' => 1600]);
$check('window_product_not_in_program', MascotLiveClock::dealWindow($campaign, 'Z', 30) === null);

$noProgram = ['started_at_ts' => 1000, 'ends_at_ts' => 1600, 'duration_seconds' => 600, 'status' => 'LIVE'];
$whole = ['opens_at' => 1000, 'closes_at' => 1600];
$check('window_no_program_whole_session', MascotLiveClock::dealWindow($noProgram, 'A', 30) === $whole);
$check('window_empty_program_whole_session', MascotLiveClock::dealWindow($noProgram + ['program' => []], 'A', 30) === $whole);
$check('window_string_program_whole_session', MascotLiveClock::dealWindow($noProgram + ['program' => 'oops'], 'A', 30) === $whole);
$check('window_garbage_program_whole_session', MascotLiveClock::dealWindow($noProgram + ['program' => [1, 'x', null, ['kind' => 'product']]], 'A', 30) === $whole);
$check('window_null_program_whole_session', MascotLiveClock::dealWindow($noProgram + ['program' => null], 'A', 30) === $whole);

// dealState
$deal = ['product_id' => 'A', 'active' => true, 'so_suat' => 10, 'sold' => 0, 'so_phut_mo' => 1, 'holds' => []];

$s = MascotLiveClock::dealState($campaign, $deal, 1000);
$check('state_before_first_intro_upcoming', $s['open'] === false && $s['upcoming'] === true && $s['closes_in'] === 0);

$s = MascotLiveClock::dealState($campaign, $deal, 1020);
$check('state_before_opens_upcoming', $s['open'] === false && $s['upcoming'] === true);

$s = MascotLiveClock::dealState($campaign, $deal, 1030);
$check('state_opens_exactly', $s['open'] === true && $s['upcoming'] === false && $s['closes_in'] === 60);

$s = MascotLiveClock::dealState($campaign, $deal, 1089);
$check('state_last_second_open', $s['open'] === true && $s['closes_in'] === 1);

$s = MascotLiveClock::dealState($campaign, $deal, 1090);
$check('state_closed_after_window', $s['open'] === false && $s['upcoming'] === false && $s['closes_in'] === 0);

$s = MascotLiveClock::dealState($campaign, ['so_suat' => 10, 'sold' => 10, 'holds' => []] + $deal, 1050);
$check('state_sold_out_closed', $s['open'] === false && $s['upcoming'] === false);

$held = ['holds' => [['qty' => 10, 'expires_at' => 1500, 'order_id' => null]]] + $deal;
$s = MascotLiveClock::dealState($campaign, $held, 1050);
$check('state_all_held_closed', $s['open'] === false);

$s = MascotLiveClock::dealState(['status' => 'ENDED'] + $campaign, $deal, 1050);
$check('state_status_not_live_closed', $s['open'] === false);

$s = MascotLiveClock::dealState($campaign, ['active' => false] + $deal, 1050);
$check('state_inactive_closed', $s['open'] === false);

$s = MascotLiveClock::dealState($campaign, ['product_id' => 'Z'] + $deal, 1050);
$check('state_product_not_in_program_no_deal', $s['open'] === false && $s['upcoming'] === false && $s['closes_in'] === 0);

$s = MascotLiveClock::dealState($noProgram + ['program' => 'bad'], ['so_phut_mo' => 30] + $deal, 1500);
$check('state_malformed_program_open_whole_session', $s['open'] === true && $s['closes_in'] === 100);

$s = MascotLiveClock::dealState($noProgram, $deal, 1600);
$check('state_whole_session_closed_at_end', $s['open'] === false);

$s = MascotLiveClock::dealState([], $deal, 1050);
$check('state_empty_campaign_no_throw', $s['open'] === false);

echo "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
