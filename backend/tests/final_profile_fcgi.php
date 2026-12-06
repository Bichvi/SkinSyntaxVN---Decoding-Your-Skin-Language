<?php
// Test-only bridge into the EXISTING dev FPM; isolated cache namespaces, GET only.
function finalProfileFcgi(string $query,string $case,string $variant): void {
 if(getenv('SS_HOME_PROFILE_FIXTURE')!=='1'||!preg_match('/^[a-z0-9-]{1,70}$/D',$case))throw new RuntimeException('Profiling bridge disabled');
 parse_str($query,$args);$route=$args['r']??'home';
 if(!in_array($variant,['before','after'],true))throw new RuntimeException('Unknown variant');
 $params=['GATEWAY_INTERFACE'=>'CGI/1.1','SERVER_PROTOCOL'=>'HTTP/1.1','REQUEST_METHOD'=>'GET',
  'SCRIPT_FILENAME'=>'/tmp/ss-final-'.$variant.'/backend/tests/home_pipeline_profile.php','SCRIPT_NAME'=>'/index.php','DOCUMENT_ROOT'=>'/var/www/html/public',
  'QUERY_STRING'=>$query,'REQUEST_URI'=>'/index.php'.($query?'?'.$query:''),'HTTP_HOST'=>$_SERVER['HTTP_HOST'],
  'SERVER_NAME'=>'localhost','SERVER_PORT'=>'80','REMOTE_ADDR'=>'127.0.0.1','CONTENT_LENGTH'=>'0',
  'SS_HOME_PROFILE_FCGI'=>'1','SS_STOREFRONT_PROFILE'=>'1','CACHE_PREFIX'=>'ss-home-pipeline:'.$case.':',
  'HTTP_X_HOME_AUDIT_CASE'=>$case,'HTTP_PURPOSE'=>'prefetch',
  'SS_COLD_SNAPSHOT'=>'final-'.$variant,'DB_MODE'=>'local','DOCKER_USE_ATLAS'=>'0','MONGO_URI'=>'mongodb://mongodb:27017','MONGO_DB_NAME'=>'skinsyntax','SS_GOIY_FIXTURE'=>'1'];
 if(isset($_SERVER['HTTP_COOKIE']))$params['HTTP_COOKIE']=$_SERVER['HTTP_COOKIE'];
 $socket=fsockopen('skinsyntax-php',9000,$errno,$error,5);if(!$socket){http_response_code(503);echo 'Dev FPM unavailable';return;}
 stream_set_timeout($socket,90);
 $send=static function(int $type,string $data)use($socket):void{fwrite($socket,pack('CCnnCC',1,$type,1,strlen($data),0,0).$data);};
 $len=static fn(int $n):string=>$n<128?chr($n):pack('N',$n|0x80000000);
 $encoded='';foreach($params as $key=>$value)$encoded.=$len(strlen($key)).$len(strlen($value)).$key.$value;
 $send(1,pack('nCxxxxx',1,0));$send(4,$encoded);$send(4,'');$send(5,'');
 $read=static function(int $n)use($socket):string{$result='';while(strlen($result)<$n&&!feof($socket)){$part=fread($socket,$n-strlen($result));if($part===false||$part==='')break;$result.=$part;}return $result;};
 $headers='';$sent=false;
 while(!feof($socket)){
  $raw=$read(8);if(strlen($raw)!==8)break;$record=unpack('Cversion/Ctype/nid/nlength/Cpadding/Creserved',$raw);
  $content=$read($record['length']);if($record['padding'])$read($record['padding']);
  if($record['type']===3)break;if($record['type']!==6)continue;
  if(!$sent){$headers.=$content;$at=strpos($headers,"\r\n\r\n");if($at===false)continue;
   foreach(explode("\r\n",substr($headers,0,$at)) as $line){
    if(str_starts_with(strtolower($line),'status:')){http_response_code((int)substr($line,7));continue;}
    if(preg_match('/^(content-length|transfer-encoding|connection):/i',$line))continue;
    if(str_contains($line,':'))header($line,false);
   }
   $content=substr($headers,$at+4);$sent=true;
  }
  echo $content;flush();
 }
 fclose($socket);if(!$sent){http_response_code(503);echo 'Dev profiling response unavailable';}
}
