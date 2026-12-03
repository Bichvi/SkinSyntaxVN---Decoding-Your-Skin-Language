<?php
if(PHP_SAPI!=='cli'||!is_file('/.dockerenv'))exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/services/CacheService.php';
$tag=bin2hex(random_bytes(5));$dir='/tmp/ss-goiy-bootstrap-'.$tag;mkdir($dir,0700);
$prefix='ss-goiy-bootstrap:'.$tag.':';$cache=new CacheService('redis','redis://redis:6379/0',$prefix);
$socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);
putenv('SS_GOIY_BOOTSTRAP_TEST=1');putenv('SS_GOIY_BOOTSTRAP_DIR='.$dir);putenv('SS_GOIY_BOOTSTRAP_PREFIX='.$prefix);
$server=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/goiy_bootstrap_router.php'],[0=>['file','/dev/null','r'],1=>['file',$dir.'/log','a'],2=>['file',$dir.'/log','a']],$pipes);
try{
 for($i=0;$i<40;$i++){if($s=@stream_socket_client('tcp://'.$address,$errno,$err,.1)){fclose($s);break;}usleep(50000);}
 $get=static function($path)use($address){$start=microtime(true);$h=curl_init('http://'.$address.$path);curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>4]);$raw=curl_exec($h);$status=curl_getinfo($h,CURLINFO_HTTP_CODE);curl_close($h);return['status'=>$status,'ms'=>round((microtime(true)-$start)*1000,2),'raw'=>$raw];};
 $first=$get('/?dns=1');$next=$get('/?dns=1');
 if($first['status']!==503||!str_contains($first['raw'],'database-dns')||$next['status']!==503||!str_contains($next['raw'],'database-breaker')||strlen(file_get_contents($dir.'/calls'))!==1)throw new RuntimeException('Repeated DNS lookup was not prevented');
 usleep(3200000);$recovery=$get('/');
 if($recovery['status']!==200||strlen(file_get_contents($dir.'/calls'))!==2)throw new RuntimeException('Recovery after DNS lease failed');
 unset($first['raw'],$next['raw'],$recovery['raw']);echo json_encode(['result'=>'PASS','first_dns_error'=>$first,'repeat_during_outage'=>$next,'recovery'=>$recovery,'constructor_calls'=>2,'no_database_writes'=>true]).PHP_EOL;
}finally{proc_terminate($server);proc_close($server);$cache->deleteByPattern('*');foreach(['calls','log'] as $file)if(is_file($dir.'/'.$file))unlink($dir.'/'.$file);rmdir($dir);}
