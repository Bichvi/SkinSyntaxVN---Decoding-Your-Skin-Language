<?php
namespace MongoDB {
 // Test-only constructor fault. Real db.php and Redis breaker execute unchanged.
 class Client {
  public function __construct(...$args){
   $file=getenv('SS_GOIY_BOOTSTRAP_DIR').'/calls';file_put_contents($file,'1',FILE_APPEND|LOCK_EX);
   if(isset($_GET['dns'])){usleep(300000);throw new \MongoDB\Driver\Exception\InvalidArgumentException('Failed to look up SRV record synthetic.invalid');}
  }
  public function selectDatabase($name){return new Database(new \MongoDB\Driver\Manager('mongodb://mongodb:27017'),'unused_bootstrap_fixture');}
 }
}
namespace {
 if(PHP_SAPI!=='cli-server'||getenv('SS_GOIY_BOOTSTRAP_TEST')!=='1'){http_response_code(404);exit;}
 foreach(['DB_MODE'=>'atlas','MONGO_URI'=>'mongodb+srv://synthetic.invalid/fixture','CACHE_PREFIX'=>getenv('SS_GOIY_BOOTSTRAP_PREFIX')] as $key=>$value){$_ENV[$key]=$_SERVER[$key]=$value;putenv($key.'='.$value);}
 require __DIR__.'/../app/config/db.php';
 header('Content-Type: application/json');echo '{"ok":true}';
}
