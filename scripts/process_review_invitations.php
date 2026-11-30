<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once __DIR__.'/../backend/app/config/db.php';
require_once __DIR__.'/../backend/app/services/ProductReviewInvitations.php';
[$script,$action,$batch,$target] = array_pad($argv,4,'');
$approvedBatch = trim((string)(getenv('REVIEW_INVITATION_BATCH_ID') ?: 'review-pilot-20261130'));
if ($target !== MONGO_DB_NAME || $batch !== $approvedBatch || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$batch) ||
    !in_array($action,['prepare','publish','pause'],true)) {
    fwrite(STDERR,"Usage: php scripts/process_review_invitations.php prepare|publish|pause BATCH DATABASE\n");
    exit(2);
}
try {
    $match = ['_id'=>$batch,'active'=>true];
    if ($action === 'pause') {
        $paused = $db->review_invitation_batches->updateOne($match,['$set'=>['active'=>false]]);
        printf("Paused %d batch.\n",$paused->getModifiedCount()); exit;
    }
    $manifest = $db->review_invitation_batches->findOne($match);
    if (!$manifest || !ProductReviewInvitations::enabled()) exit(3);
    $owners = [];
    foreach ($manifest['lines'] as $line) $owners[(int)$line['customer_id']] = true;
    if (count($owners)>10 || count($manifest['lines'])>30) exit(2);
    $delivery = new ReviewInvitationDelivery($db);
    foreach (array_keys($owners) as $i=>$owner) {
        if ($i) sleep(12);
        if (!$delivery->activeBatch($batch)) break;
        printf("%s %s lines=%d\n",$batch,$action,$delivery->process($batch,$owner,$action));
    }
} catch (Throwable $e) {
    fwrite(STDERR,'Review invitation worker failed: '.get_class($e).' code '.(int)$e->getCode().PHP_EOL);
    exit(1);
}
