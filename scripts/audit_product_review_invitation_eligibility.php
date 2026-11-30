<?php
declare(strict_types=1);

// Read-only CLI. All business reads share one Atlas snapshot. No identifiers in output.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$exportPilot = $argc === 3 && $argv[1] === '--pilot-manifest';
if (!$exportPilot && $argc !== 1) {
    fwrite(STDERR, "Usage: php scripts/audit_product_review_invitation_eligibility.php\n");
    exit(2);
}

require_once __DIR__ . '/../backend/app/services/ReviewInvitationEligibilityAudit.php';

try {
    // Use the application's configuration and driver, without bootstrapping a web route or worker.
    require_once dirname(__DIR__) . '/backend/app/config/config.php';
    $uri = ss_env('MONGO_URI');
    $name = ss_env('MONGO_DB_NAME', ss_env('MONGO_DB', 'skinsyntax'));
    if ($name !== 'skinsyntax' || strtolower(ss_env('DB_MODE')) === 'local'
        || !str_starts_with($uri, 'mongodb+srv://')) {
        throw new RuntimeException('Unexpected database configuration.');
    }
    $autoload = dirname(__DIR__) . '/backend/vendor/autoload.php';
    require_once is_file($autoload) ? $autoload : dirname(__DIR__) . '/vendor/autoload.php';
    $client = new MongoDB\Client($uri, ['serverSelectionTimeoutMS' => 5000, 'appName' => 'review-invitation-audit']);
    $db = $client->selectDatabase($name);
    $snapshot = $client->startSession(['snapshot' => true]);
    $started = date(DATE_ATOM);
    $pilot = $exportPilot ? [] : null;
    $report = runInvitationAudit(new InvitationAuditReads($db, $snapshot),$pilot);
    $snapshot->endSession();
    $report['invitation_collection_exists_at_finish'] = count(iterator_to_array(
        $db->listCollectionNames(['filter' => ['name' => 'review_invitations']]), false
    )) === 1;
    if ($exportPilot) {
        $manifest = ['_id'=>'review-pilot-20261130','policy_version'=>'v1','active'=>false,'lines'=>$pilot];
        $json = json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        $handle = fopen($argv[2],'xb');
        if (!$handle || fwrite($handle,$json) !== strlen($json)) throw new RuntimeException('Manifest output failed.');
        fclose($handle);
        $report['pilot_lines'] = count($pilot);
        $report['pilot_customers'] = count(array_unique(array_column($pilot,'customer_id')));
        $report['pilot_sha256'] = hash('sha256',$json);
    }
    echo json_encode(['started' => $started, 'finished' => date(DATE_ATOM), 'database' => $name] + $report,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $e) {
    // Driver exceptions can contain cluster and authentication context. Report only type and number.
    fwrite(STDERR, 'Audit incomplete (' . get_class($e) . ', code ' . (int)$e->getCode() . ").\n");
    exit(1);
}
