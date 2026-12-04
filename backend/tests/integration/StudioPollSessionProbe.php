<?php
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') throw new RuntimeException('Local fixture required.');
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/models/QuanTri.php';
$mode = $argv[1] ?? '';
$id = $argv[2] ?? '';
if (!preg_match('/^ss-poll-fixture-[a-f0-9]{16}$/D', $id)) throw new RuntimeException('Fixture session required.');
session_id($id);
session_start();
if ($mode === 'read') {
    echo ($_SESSION['user']['role'] ?? '') === 'admin' ? 'SESSION_READ_PASS' : 'SESSION_READ_FAIL';
    session_write_close(); exit;
}
$method = $argv[3] ?? '';
if (!in_array($method, ['getJobStatus','listAgentRuns','getAgentRun','getCampaign'], true)) throw new RuntimeException('Read-only poll required.');
$_SESSION['user'] = ['role'=>'admin'];
if ($mode === 'before') {
    $source = file_get_contents('/tmp/studio-poll-before.php');
    $source = preg_replace('/^require_once .*;\s*$/m', '', $source);
    eval(str_replace(['<?php','class AdminAiIdolController {','__DIR__'],['','class PollBaseline {',
        var_export(dirname(__DIR__,2).'/app/controllers',true)],$source));
    $controller = new PollBaseline(new stdClass());
} elseif ($mode === 'after') {
    require_once __DIR__ . '/../../app/controllers/AdminAiIdolController.php';
    $controller = new AdminAiIdolController(new stdClass());
} else throw new RuntimeException('Fixture mode required.');
$property = new ReflectionProperty($controller,'flaskUrl');
$property->setValue($controller,'http://admin-demo-slow-ai:5003');
$_GET = ['job_id'=>'fixture','run_id'=>'fixture','campaign_id'=>'fixture'];
$controller->$method();
