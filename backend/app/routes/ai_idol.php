<?php
// Explicit AI Idol routes only. All handlers keep AdminAiIdolController's auth guard.
$idolRoutes = [
    'admin_ai_idol' => ['GET', 'index'],
    'admin_ai_product_videos' => ['GET', 'productVideosPage'],
    'admin_ai_idol_campaigns' => ['GET', 'listCampaigns'],
    'admin_ai_idol_campaign' => ['GET', 'getCampaign'],
    'admin_ai_idol_stream_campaign' => ['GET', 'streamCampaignVideo'],
    'admin_ai_idol_create_campaign' => ['POST', 'createCampaign'],
    'admin_ai_idol_upload_asset' => ['POST', 'uploadAsset'],
    'admin_ai_idol_retry_campaign' => ['POST', 'retryCampaign'],
    'admin_ai_idol_approve_script' => ['POST', 'approveScript'],
    'admin_ai_idol_job_retry_repair' => ['POST', 'retryRepairJobScript'],
    'admin_ai_idol_job_rewrite' => ['POST', 'rewriteJobScript'],
    'admin_ai_idol_job_cancel' => ['POST', 'cancelJob'],
    'admin_ai_idol_agent_runs' => ['GET', 'listAgentRuns'],
    'admin_ai_idol_agent_create' => ['POST', 'createAgentRun'],
    'admin_ai_idol_agent_run' => ['GET', 'getAgentRun'],
    'admin_ai_idol_agent_confirm' => ['POST', 'confirmAgentRun'],
    'admin_ai_idol_agent_retry' => ['POST', 'retryAgentRun'],
    'admin_ai_idol_agent_cancel' => ['POST', 'cancelAgentRun'],
    'admin_ai_idol_health' => ['GET', 'health'],
    'admin_ai_idol_cancel_campaign' => ['POST', 'cancelCampaign'],
    'admin_ai_idol_reschedule_campaign' => ['POST', 'rescheduleCampaign'],
    'admin_ai_idol_products' => ['GET', 'getProducts'],
    'admin_ai_idol_products_query' => ['POST', 'queryProducts'],
    'admin_ai_idol_approve_platform' => ['POST', 'approvePlatform'],
    'admin_ai_idol_video_visibility' => ['POST', 'videoVisibility'],
    'admin_ai_idol_product_videos' => ['GET', 'listProductVideos'],
    'admin_ai_idol_search_products' => ['GET', 'searchProducts'],
    'admin_ai_idol_publish_video' => ['POST', 'publishProductVideo'],
    'admin_ai_idol_toggle_publish' => ['POST', 'togglePublishProductVideo'],
    'admin_ai_idol_reward_campaign' => ['GET', 'getRewardCampaign'],
    'admin_ai_idol_save_reward_campaign' => ['POST', 'saveRewardCampaign'],
    'admin_ai_idol_toggle_reward_campaign' => ['POST', 'toggleRewardCampaign'],
    'admin_ai_idol_live_deals' => ['GET', 'liveDeals'],
    'admin_ai_idol_save_live_deal' => ['POST', 'saveLiveDeal'],
    'admin_ai_idol_reruns' => ['GET', 'reruns'],
    'admin_ai_idol_rerun_start' => ['POST', 'startRerun'],
    'admin_ai_idol_rerun_stop' => ['POST', 'stopRerun'],
];
if (!isset($idolRoutes[$r])) {
    return false;
}
[$idolMethod, $idolAction] = $idolRoutes[$r];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $idolMethod) {
    http_response_code(405);
    header('Allow: ' . $idolMethod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Phương thức không được hỗ trợ.']);
    return true;
}
require_once __DIR__ . '/../controllers/AdminAiIdolController.php';
(new AdminAiIdolController($pdo))->{$idolAction}();
return true;
