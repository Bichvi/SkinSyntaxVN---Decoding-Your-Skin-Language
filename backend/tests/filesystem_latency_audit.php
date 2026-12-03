<?php
// Metadata only; no source contents, environment values or secrets are copied.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$native=tempnam(sys_get_temp_dir(),'ss-fs-probe-');file_put_contents($native,'probe');
try{
    $paths=['windows_bind'=>__DIR__.'/../app/controllers/HomeController.php','container_tmp'=>$native];$report=[];
    foreach($paths as $name=>$path){
        $start=microtime(true);
        for($i=0;$i<100;$i++){clearstatcache(true,$path);filemtime($path);}
        $report[$name]=['calls'=>100,'ms'=>round((microtime(true)-$start)*1000,2)];
    }
    echo json_encode($report).PHP_EOL;
}finally{unlink($native);}
