<?php

require_once __DIR__ . '/../../app/services/SurveyService.php';

function surveyAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function surveyThrows(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new RuntimeException($message);
}

$template = SurveyService::templateFor('recommendation', 'khach_hang', 2);
surveyAssert(is_array($template), 'Customer recommendation template must exist.');
surveyAssert(count($template['questions']) === 5, 'Recommendation template must contain five single-criterion questions.');
surveyAssert(SurveyService::templateFor('recommendation', 'admin') === null, 'Admin must not receive the customer recommendation template.');

$rawAnswers = [];
foreach ($template['questions'] as $index => $question) {
    $rawAnswers[$question['id']] = (string)(($index % 5) + 1);
}
$answers = SurveyService::validateAnswers($template, $rawAnswers);
surveyAssert(count($answers) === 5, 'All valid answers must be retained.');

$missing = $rawAnswers;
array_pop($missing);
surveyThrows(fn() => SurveyService::validateAnswers($template, $missing), 'Missing answers must be rejected.');
$outsideRange = $rawAnswers;
$outsideRange[$template['questions'][0]['id']] = '6';
surveyThrows(fn() => SurveyService::validateAnswers($template, $outsideRange), 'Ratings outside 1..5 must be rejected.');
$unknownQuestion = $rawAnswers;
$unknownQuestion['FORGED_QUESTION'] = '5';
surveyThrows(fn() => SurveyService::validateAnswers($template, $unknownQuestion), 'Unknown question IDs must be rejected.');

$session = [];
$interactionId = SurveyService::issueInteraction($session, $template, 'khach_hang', 'account-42', 1_700_000_000);
$resolved = SurveyService::resolveInteraction($session, $interactionId, 'khach_hang', 'account-42', 1_700_000_001);
surveyAssert($resolved['template']['id'] === $template['id'], 'Server-issued interaction must resolve its exact template.');
surveyThrows(fn() => SurveyService::resolveInteraction($session, $interactionId, 'admin', 'account-42', 1_700_000_001), 'A forged role must not resolve another role interaction.');
surveyThrows(fn() => SurveyService::resolveInteraction($session, $interactionId, 'khach_hang', 'account-43', 1_700_000_001), 'Another account must not reuse the interaction.');
surveyThrows(fn() => SurveyService::resolveInteraction($session, $interactionId, 'khach_hang', 'account-42', 1_700_100_000), 'Expired interactions must be rejected.');

$participant = SurveyService::participantHash('khach_hang', 'account-42', 'test-secret-not-for-production');
$submittedAt = new DateTimeImmutable('2026-11-25 12:00:00', new DateTimeZone('Asia/Ho_Chi_Minh'));
$first = SurveyService::buildResponseDocument($template, 'khach_hang', $participant, $interactionId, $answers, 'Hữu ích', $submittedAt);
$retry = SurveyService::buildResponseDocument($template, 'khach_hang', $participant, $interactionId, $answers, 'Hữu ích', $submittedAt);
$another = SurveyService::buildResponseDocument($template, 'khach_hang', $participant, str_repeat('a', 32), $answers, '', $submittedAt);
surveyAssert($first['_id'] === $retry['_id'], 'A retry of the same interaction must have the same idempotency key.');
surveyAssert($first['_id'] !== $another['_id'], 'A different experience interaction must keep separate history.');
surveyAssert(!array_key_exists('user_id', $first), 'Stored responses must not contain raw user IDs.');

$legacy = [
    '_id' => 'legacy-1',
    'participant' => hash('sha256', 'legacy'),
    'feature' => 'recommendation',
    'role' => 'khach_hang',
    'rating' => 4,
    'comment' => 'Dữ liệu cũ',
    'question_version' => 1,
    'submitted_at' => $submittedAt,
];
$summary = SurveyService::summarize([$first, $retry, $legacy]);
surveyAssert($summary['participants'] === 2, 'Unique participants must be counted independently from survey attempts.');
surveyAssert($summary['surveys'] === 3, 'Each valid document must count as one survey response.');
surveyAssert($summary['answers'] === 11, 'Two v2 responses and one legacy response must produce 5 + 5 + 1 answers.');
surveyAssert($summary['average'] === null && $summary['distribution'] === null, 'Different questions must not be pooled.');
$ordered = $first;
$ordered['answers'][0]['rating'] = 4;
$medians = array_column(SurveyService::summarize([$first, $ordered])['criteria'], 'median', 'question_id');
surveyAssert($medians['REC_EASE'] === 2.5, 'Median averages the two center positions for even samples.');
surveyAssert(SurveyService::templateFor('syna_chat', 'admin') === null, 'SYNA survey is limited to customer accounts.');
surveyAssert($summary['legacy_surveys'] === 1, 'Legacy responses must remain explicitly identified.');
$legacyCriteria = array_values(array_filter($summary['criteria'], static fn(array $row): bool => $row['question_id'] === 'LEGACY_OVERALL'));
surveyAssert(count($legacyCriteria) === 1 && $legacyCriteria[0]['count'] === 1, 'A legacy rating must never be expanded into new questions.');
surveyAssert(count(SurveyService::exportRows([$first])) === 5, 'De-identified response export must contain one row per answer.');

$questionIds = [];
foreach (SurveyService::templates() as $registered) {
    surveyAssert(count($registered['questions']) === 5, $registered['id'] . ' must have five questions.');
    array_push($questionIds, ...array_column($registered['questions'], 'id'));
}
surveyAssert(count($questionIds) === count(array_unique($questionIds)), 'Question IDs must be unique across templates.');
foreach (['recommendation' => 'recommendation-v4', 'syna_chat' => 'syna-chat-v4', 'customer_account' => 'customer-account-v4'] as $feature => $id) {
    surveyAssert(SurveyService::templateFor($feature, 'khach_hang')['id'] === $id, 'New interactions use deployed v4.');
}
surveyAssert(SurveyService::templateFor('staff_workspace', 'nhanvien')['version'] === 4, 'Staff uses deployed v4.');
surveyAssert(SurveyService::templateFor('admin_workspace', 'admin')['version'] === 4, 'Admin uses deployed v4.');
surveyThrows(fn() => SurveyService::validateAnswers($template, array_fill_keys(array_keys($rawAnswers), SurveyService::NOT_APPLICABLE)), 'v2 does not accept an inapplicable answer.');

$v3 = SurveyService::templateFor('recommendation', 'khach_hang', 3);
$ratings = ['REC01' => '2', 'REC02' => '3', 'REC03' => SurveyService::NOT_APPLICABLE, 'REC04' => SurveyService::NOT_APPLICABLE, 'REC05' => '5'];
surveyThrows(fn() => SurveyService::validateAnswers($v3, array_replace($ratings, ['REC01' => SurveyService::NOT_APPLICABLE])), 'Core item cannot be skipped as inapplicable.');
surveyThrows(fn() => SurveyService::validateAnswers($v3, array_replace($ratings, ['REC03' => '0'])), 'Zero is never a valid choice.');
$trials = [$first, $legacy];
foreach ([SurveyService::NOT_APPLICABLE, '2', '5'] as $index => $budget) {
    $v3Answers = SurveyService::validateAnswers($v3, array_replace($ratings, ['REC03' => $budget]));
    $trials[] = SurveyService::buildResponseDocument($v3, 'khach_hang', $participant, str_repeat((string)$index, 32), $v3Answers, '', $submittedAt);
}
$v3Summary = SurveyService::summarize($trials);
$perItem = array_column($v3Summary['criteria'], null, 'question_id');
surveyAssert($v3Summary['answers'] === 17 && $v3Summary['not_applicable_count'] === 4, 'Sample counts exclude N/A.');
surveyAssert($perItem['REC03']['count'] === 2 && $perItem['REC03']['not_applicable_count'] === 1, 'Per-question sample size.');
surveyAssert($perItem['REC03']['average'] === 3.5 && $perItem['REC03']['median'] === 3.5 && $perItem['REC03']['satisfaction_rate'] === 50.0, 'N/A must not affect mean, median or top-two rate.');
surveyAssert($perItem['REC04']['count'] === 0 && $perItem['REC04']['average'] === null && $perItem['REC04']['median'] === null && $perItem['REC04']['satisfaction_rate'] === null, 'An item with no ratings has undefined statistics.');
surveyAssert($perItem['REC_RELEVANCE']['version'] === 2 && $perItem['REC02']['version'] === 3, 'Questions from different versions stay separate.');
$rows = SurveyService::exportRows([$trials[2]]);
surveyAssert($rows[2]['rating'] === null && $rows[2]['answer_status'] === SurveyService::NOT_APPLICABLE, 'Export retains N/A without a numeric score.');
$forged = $trials[2];
$forged['answers'][0]['rating'] = null;
$forged['answers'][0]['status'] = SurveyService::NOT_APPLICABLE;
surveyAssert(SurveyService::summarize([$forged])['surveys'] === 0, 'Unexpected stored N/A invalidates the response.');

$v4 = SurveyService::templateFor('recommendation', 'khach_hang');
$v4Ratings = array_fill_keys(array_column($v4['questions'], 'id'), '4');
$v4Answers = SurveyService::validateAnswers($v4, $v4Ratings);
$earliest = SurveyService::buildResponseDocument($v4, 'khach_hang', $participant, str_repeat('e', 32), $v4Answers, 'first response', $submittedAt);
$later = SurveyService::buildResponseDocument($v4, 'khach_hang', $participant, str_repeat('f', 32), $v4Answers, 'later response', $submittedAt);
surveyAssert(SurveyService::firstResponsesForReport([$later, $earliest, $first]) === [$earliest], 'Deployed v4 report retains the first valid response; historical data stays exportable.');
surveyAssert(count(SurveyService::exportRows([$later, $earliest, $first])) === 15, 'Historical and repeat responses remain in full export.');
echo "SurveyServiceTest: PASS\n";
