<?php
declare(strict_types=1);
// Runs in existing LOCAL PHP 8.2 only; creates/drops a random fixture namespace.
if (!is_file('/.dockerenv') || getenv('DB_MODE') !== 'local') exit("REFUSED: local Docker fixture required\n");
$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require $root . '/app/services/AccountAccess.php';
require $root . '/app/models/QuanTri.php';
$tag = bin2hex(random_bytes(8));
$name = 'skinsyntax_account_access_fixture_' . $tag;
$client = new MongoDB\Client('mongodb://mongodb:27017', ['serverSelectionTimeoutMS' => 2000]);
$db = $client->selectDatabase($name);
$server = null; $dir = sys_get_temp_dir() . '/ss-account-fixture-' . $tag; $status = 1; $count = 0;
mkdir($dir, 0700); $handles = [];
function accountCheck(bool $ok, string $label): void { global $count; if (!$ok) throw new RuntimeException($label); $count++; echo 'PASS ' . $label . PHP_EOL; }
function requestAccount(CurlHandle $curl, string $url, ?array $body = null, string $token = ''): array {
    $headers = ['Accept: application/json'];
    if ($body !== null) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($curl, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_CUSTOMREQUEST => $body === null ? 'GET' : 'POST', CURLOPT_POSTFIELDS => $body === null ? null : http_build_query($body)]);
    $raw = curl_exec($curl); if (!is_string($raw)) throw new RuntimeException('Fixture HTTP connection failed');
    $n = curl_getinfo($curl, CURLINFO_HEADER_SIZE); $head = substr($raw, 0, $n); $body = substr($raw, $n);
    preg_match('/^Location:\s*(.+)$/mi', $head, $loc);
    preg_match('/^X-Fixture-Route:\s*(.+)$/mi', $head, $trace);
    return ['http' => curl_getinfo($curl, CURLINFO_HTTP_CODE), 'body' => $body, 'json' => json_decode($body, true), 'location' => trim($loc[1] ?? ''), 'fixture_route' => trim($trace[1] ?? '')];
}
function accountBrowser(string $dir, string $key): CurlHandle {
    $h = curl_init();curl_setopt_array($h, [CURLOPT_COOKIEFILE => $dir . '/' . $key . '.cookies', CURLOPT_COOKIEJAR => $dir . '/' . $key . '.cookies']); return $h;
}
try {
    $password = 'fixture-' . bin2hex(random_bytes(12)); $digest = password_hash($password, PASSWORD_BCRYPT);
    $users = [];
    foreach (['customer','other','staff','admin','google-local','facebook-local'] as $index => $key) {
        $email = $key . '-' . $tag . '@example.test';
        if ($key === 'google-local') $email = 'google.local@skinsyntax.local';
        if ($key === 'facebook-local') $email = 'facebook.local@skinsyntax.local';
        $id = new MongoDB\BSON\ObjectId();$users[$key] = ['_id' => (string)$id, 'email' => $email, 'google_sub' => 'google-' . $key . '-' . $tag, 'facebook_sub' => 'facebook-' . $key . '-' . $tag];
        $row = ['_id' => $id, 'email' => $email, 'ho_ten' => 'Fixture ' . $key, 'mat_khau' => $digest, 'is_test_account' => true, 'acceptance_run' => $tag];
        if (in_array($key, ['staff','admin'], true)) {
            unset($row['acceptance_run']); // Exercise the ordinary staff form and toggle.
            $row += ['ma_nv' => $index + 10, 'ma_vai_tro' => $key === 'admin' ? 1 : 2, 'trang_thai' => 'active'];$users[$key]['ma_nv'] = $row['ma_nv'];$db->nhan_vien->insertOne($row);
        } else {
            $db->nguoidung->insertOne($row);$db->khach_hang->insertOne(['ma_kh' => 101 + $index, 'email' => $email, 'ho_ten' => $row['ho_ten'], 'xu' => 17]);
            foreach (['google','facebook'] as $provider) $db->customer_social_identities->insertOne(['_id' => hash('sha256', $provider . ':' . $users[$key][$provider . '_sub']), 'provider' => $provider, 'customer_id' => $id]);
        }
    }
    $db->hoa_don->insertOne(['fixture' => $tag, 'ma_kh' => 101, 'amount' => 12345]);
    $db->danh_gia->insertOne(['fixture' => $tag, 'ma_kh' => 101, 'stars' => 4]);
    $baseline = [];foreach (['khach_hang','hoa_don','danh_gia'] as $c) $baseline[$c] = iterator_to_array($db->{$c}->find($c === 'khach_hang' ? ['ma_kh'=>['$in'=>[101,102]]] : []));
    $xuBefore=[];foreach($db->khach_hang->find([]) as $profile)$xuBefore[$profile['ma_kh']]=$profile['xu'];
    $listener = stream_socket_server('tcp://127.0.0.1:0');$address = stream_socket_get_name($listener, false);fclose($listener);$base = 'http://' . $address;
    $private = openssl_pkey_new(['private_key_bits' => 2048]);openssl_pkey_export($private, $privatePem);$publicPem = openssl_pkey_get_details($private)['key'];
    $fixtureFile = $dir . '/fixture.json';file_put_contents($fixtureFile, json_encode(['base' => $base, 'users' => $users, 'password' => $password, 'private_key' => $privatePem, 'public_key' => $publicPem, 'delegated_secret' => bin2hex(random_bytes(32))], JSON_THROW_ON_ERROR));chmod($fixtureFile, 0600);
    putenv('MONGO_DB_NAME=' . $name);putenv('ACCOUNT_ACCESS_FIXTURE_FILE=' . $fixtureFile);putenv('CACHE_DRIVER=none');putenv('CACHE_PREFIX=' . $name . ':');putenv('APP_URL=' . $base);
    $server = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $dir, '-S', $address, '-t', $root . '/public', __DIR__ . '/support/account-access-router.php'], [0 => ['file','/dev/null','r'], 1 => ['file',$dir . '/server.log','a'], 2 => ['file',$dir . '/server.log','a']], $pipes);
    if (!is_resource($server)) throw new RuntimeException('Fixture server failed');
    for ($i=0;$i<40;$i++) { $fp=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($fp){fclose($fp);break;}usleep(100000); }
    if (getenv('ACCOUNT_ACCESS_BROWSER') === '1') {
        // Only fixture location is emitted; synthetic password/key material stays
        // in the existing 0600 file and is read by the local browser driver in memory.
        echo 'ACCOUNT_BROWSER_READY ' . json_encode(['base'=>$base,'fixture_file'=>$fixtureFile]) . PHP_EOL;
        while (($command = fgets(STDIN)) !== false) {
            $command = trim($command);
            if ($command === 'STOP') { $status=0; break; }
            if (!in_array($command,['LOCK','UNLOCK'],true)) throw new RuntimeException('Unknown browser fixture command');
            (new AccountAccess($db))->changeStatus('nguoidung',$users['customer']['_id'],$command==='LOCK'?'disabled':'active',$tag);
            echo 'ACCOUNT_BROWSER_' . $command . PHP_EOL;
        }
        if ($status!==0) throw new RuntimeException('Browser fixture interrupted');
        echo 'Account browser fixture cleanup: PASS' . PHP_EOL;
    } else {
    foreach (['a','b','staff','admin','oauthG','oauthF','legacy','fresh','localG','localF','api','midflight','link'] as $key) $handles[$key]=accountBrowser($dir,$key);
    $who = fn($h) => requestAccount($h, $base . '/who')['json'];
    $login = fn($h,$key) => requestAccount($h,$base.'/index.php?r=xulydangnhap',['email'=>$users[$key]['email'],'mat_khau'=>$password]);
    $oauth = static function($h,$provider,$target) use($base): array {
        $begin=requestAccount($h,$base.'/oauth/begin?provider='.$provider.'&target='.$target.'&oauth_mode=real');
        parse_str((string)parse_url($begin['location'],PHP_URL_QUERY),$q);
        if(empty($q['state']))throw new RuntimeException('OAuth flow did not start');
        return requestAccount($h,$base.'/oauth/callback?provider='.$provider.'&state='.rawurlencode($q['state']).'&code=fixture-code');
    };
    $api = static function($action,?array $body=null,string $token='') use($handles,$base): array {
        $h=$handles['api'];$headers=['Accept: application/json','Content-Type: application/json'];if($token!=='')$headers[]='Authorization: Bearer '.$token;
        curl_setopt_array($h,[CURLOPT_URL=>$base.'/index.php?r=mobile_api&action='.$action,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CUSTOMREQUEST=>$body===null?'GET':'POST',CURLOPT_POSTFIELDS=>$body===null?null:json_encode($body),CURLOPT_TIMEOUT=>12]);
        $raw=curl_exec($h);return ['http'=>curl_getinfo($h,CURLINFO_HTTP_CODE),'json'=>json_decode((string)$raw,true)];
    };
    $access=new AccountAccess($db);
    foreach(['a'=>'customer','b'=>'other','staff'=>'staff','admin'=>'admin'] as $h=>$key){$r=$login($handles[$h],$key);$identity=$who($handles[$h]);accountCheck($r['http']===302&&!str_contains($r['location'],'auth=login')&&!empty($identity['logged_in']),'normal '.$key.' web password login [HTTP '.$r['http'].', route '.$r['fixture_route'].', session '.(!empty($identity['logged_in'])?'present':'missing').', response keys '.implode(',',array_keys($r['json']??[])).', message '.($r['json']['message']??'').']');}
    $outage=requestAccount($handles['b'],$base.'/outage');accountCheck($outage['http']===503&&($outage['json']['code']??'')==='authentication_unavailable'&&$who($handles['b'])['logged_in'],'authentication outage fails closed over HTTP without logging healthy account out');
    accountCheck(requestAccount($handles['api'],$base.'/outage')['http']===200,'guest requests do not depend on account lookup');
    $ma=$api('auth.login',['email'=>$users['customer']['email'],'password'=>$password]);$mb=$api('auth.login',['email'=>$users['other']['email'],'password'=>$password]);
    accountCheck($ma['http']===200&&$mb['http']===200,'normal mobile logins issue independent bearers');$ta=$ma['json']['token'];$tb=$mb['json']['token'];
    $delegated=requestAccount($handles['a'],$base.'/delegated')['json']['token'];
    $pendingBrowser = $handles['pending'] = accountBrowser($dir, 'pending');
    $pending = requestAccount($pendingBrowser, $base.'/seed-pending')['json'];
    accountCheck(requestAccount($handles['api'],$base.'/delegated-check',['token'=>$delegated])['http']===200,'actual internal controller accepts normal delegated token');
    requestAccount($handles['legacy'],$base.'/legacy?kind=customer');
    accountCheck($who($handles['legacy'])['logged_in'],'pre-version session can migrate while version is zero');
    $savedCookieFiles=glob($dir.'/sess_*');$savedSessionHashes=[];foreach($savedCookieFiles as $file)$savedSessionHashes[$file]=hash_file('sha256',$file);
    foreach(['google'=>'oauthG','facebook'=>'oauthF'] as $provider=>$handle){$r=$oauth($handles[$handle],$provider,'customer');accountCheck($r['http']===302&&$who($handles[$handle])['logged_in'],'actual '.$provider.' callback verifier signs in normal account');}
    $staffBefore=$db->nhan_vien->findOne(['_id'=>new MongoDB\BSON\ObjectId($users['staff']['_id'])]);
    $otherBefore=$db->nguoidung->findOne(['_id'=>new MongoDB\BSON\ObjectId($users['other']['_id'])]);
    $lock=$access->changeStatus('nguoidung',$users['customer']['_id'],'disabled',$tag);
    accountCheck($lock['revocation_complete']&&$lock['revoked_count']===1,'lock soft revokes only target mobile bearer');
    accountCheck(count(glob($dir.'/sess_*'))>=count($savedCookieFiles),'old PHP session files still exist after lock');
    accountCheck(!array_filter($savedSessionHashes,static fn($hash,$file)=>!is_file($file)||hash_file('sha256',$file)!==$hash,ARRAY_FILTER_USE_BOTH),'lock enforcement does not depend on deleting or rewriting old PHP session files');
    $protected=requestAccount($handles['a'],$base.'/index.php?r=hoso');
    accountCheck($protected['http']===302&&str_contains($protected['location'],'dangnhap'),'actual protected web profile redirects locked identity to login');
    accountCheck(!$who($handles['a'])['logged_in']&&!$who($handles['oauthG'])['logged_in']&&!$who($handles['oauthF'])['logged_in'],'password and OAuth browser sessions lose access on next HTTP request');
    accountCheck(!$who($handles['legacy'])['logged_in'],'old web session cannot evade version guard');
    $r=$login($handles['fresh'],'customer');accountCheck(str_contains($r['location'],'auth=login')&&!$who($handles['fresh'])['logged_in'],'disabled customer password cannot create a new session');
    accountCheck($api('auth.login',['email'=>$users['customer']['email'],'password'=>$password])['http']===403,'disabled customer mobile login returns 403');
    accountCheck($api('auth.me',null,$ta)['http']===401&&$api('auth.me',null,$tb)['http']===200,'revoked bearer denied while other customer bearer remains valid');
    accountCheck(requestAccount($handles['api'],$base.'/delegated-check',['token'=>$delegated])['http']===401,'signed delegated bearer is denied after account lock');
    foreach(['google'=>'oauthG','facebook'=>'oauthF'] as $provider=>$handle){$r=$oauth($handles[$handle],$provider,'customer');accountCheck(str_contains($r['location'],'auth=login')&&!$who($handles[$handle])['logged_in'],'disabled account denied by actual '.$provider.' callback');}
    accountCheck($who($handles['b'])['logged_in']&&$who($handles['staff'])['role']==='nhanvien'&&$who($handles['admin'])['role']==='admin','normal customer staff and admin sessions unaffected');
    $unlock=$access->changeStatus('nguoidung',$users['customer']['_id'],'active',$tag);accountCheck($unlock['auth_version']===2,'unlock advances version');
    $afterUnlock = requestAccount($pendingBrowser, $base.'/index.php?r=auth_social', $pending);
    accountCheck($afterUnlock['http'] === 302 && !$who($pendingBrowser)['logged_in']
        && !$db->customer_social_identities->findOne(['_id'=>hash('sha256','facebook:pending-fixture')]), 'pre-lock OAuth email code cannot link or log in after unlock');
    accountCheck(!$who($handles['a'])['logged_in']&&$api('auth.me',null,$ta)['http']===401,'unlock never restores old browser session or bearer');
    requestAccount($handles['legacy'],$base.'/legacy?kind=customer');accountCheck(!$who($handles['legacy'])['logged_in'],'session without version cannot adopt current version after unlock');
    $login($handles['fresh'],'customer');accountCheck($who($handles['fresh'])['auth_context']['auth_version']===2,'fresh password authentication gets unlocked version');
    foreach(['google'=>'oauthG','facebook'=>'oauthF'] as $provider=>$handle){$oauth($handles[$handle],$provider,'customer');accountCheck($who($handles[$handle])['auth_context']['auth_version']===2,'fresh '.$provider.' login works after unlock');}
    foreach(['locked','inactive'] as $state){$access->changeStatus('nguoidung',$users['customer']['_id'],$state,$tag);accountCheck($api('auth.login',['email'=>$users['customer']['email'],'password'=>$password])['http']===403,$state.' customer blocked by mobile password flow');$access->changeStatus('nguoidung',$users['customer']['_id'],'active',$tag);}
    foreach(['google'=>'localG','facebook'=>'localF'] as $provider=>$handle){
        requestAccount($handles[$handle],$base.'/oauth/begin?provider='.$provider.'&target='.$provider.'-local');
        accountCheck($who($handles[$handle])['logged_in'],'local '.$provider.' fallback uses guarded login');
        $access->changeStatus('nguoidung',$users[$provider.'-local']['_id'],'disabled',$tag);
        $r=requestAccount($handles[$handle],$base.'/oauth/begin?provider='.$provider.'&target='.$provider.'-local');
        accountCheck(str_contains($r['location'],'auth=login')&&!$who($handles[$handle])['logged_in'],'local '.$provider.' fallback cannot bypass deactivation');
    }
    foreach(['google','facebook'] as $provider){
        $begin=requestAccount($handles['midflight'],$base.'/oauth/begin?provider='.$provider.'&target=customer&oauth_mode=real');parse_str((string)parse_url($begin['location'],PHP_URL_QUERY),$q);
        $r=requestAccount($handles['midflight'],$base.'/oauth/callback?provider='.$provider.'&state='.rawurlencode($q['state']??'').'&code=fixture-code&lock_during_exchange=1');
        accountCheck(str_contains($r['location'],'auth=login')&&!$who($handles['midflight'])['logged_in'],'actual '.$provider.' callback rechecks lock during provider exchange');
        $access->changeStatus('nguoidung',$users['customer']['_id'],'active',$tag);
    }
    $login($handles['link'],'customer');$identitiesBefore=serialize(iterator_to_array($db->customer_social_identities->find([])));
    $begin=requestAccount($handles['link'],$base.'/oauth/begin?provider=google&target=customer&oauth_mode=real&intent=link');parse_str((string)parse_url($begin['location'],PHP_URL_QUERY),$q);
    $r=requestAccount($handles['link'],$base.'/oauth/callback?provider=google&state='.rawurlencode($q['state']??'').'&code=fixture-code&lock_during_exchange=1');
    accountCheck(str_contains($r['location'],'auth=login')&&!$who($handles['link'])['logged_in']&&$identitiesBefore===serialize(iterator_to_array($db->customer_social_identities->find([]))),'authenticated OAuth linking revalidates session after provider exchange without changing identities');
    $adminModel=new QuanTri($db);$staffSession=$who($handles['staff'])['auth_context'];
    accountCheck($adminModel->deleteStaff($users['staff']['ma_nv'])&&!$who($handles['staff'])['logged_in'],'existing admin staff toggle immediately invalidates old session');
    accountCheck($adminModel->deleteStaff($users['staff']['ma_nv'])&&!$access->validContext($staffSession),'staff toggle unlock does not revive old context');
    $login($handles['staff'],'staff');accountCheck($who($handles['staff'])['logged_in'],'staff can authenticate freshly after safe unlock');
    $savedStaffContext=$who($handles['staff'])['auth_context'];
    $staffPayload=['ho_ten'=>'Fixture staff','email'=>$users['staff']['email'],'ma_vai_tro'=>2,'trang_thai'=>'locked'];
    $nameEdit = ['ho_ten'=>'Updated name','email'=>$users['staff']['email'],'ma_vai_tro'=>2];
    accountCheck($adminModel->saveStaff($nameEdit,$users['staff']['ma_nv']) && $who($handles['staff'])['logged_in'], 'staff name edit keeps active session');
    accountCheck($adminModel->saveStaff($staffPayload,$users['staff']['ma_nv'])&&!$who($handles['staff'])['logged_in'],'admin staff edit cannot bypass versioned lock');
    accountCheck($adminModel->saveStaff($nameEdit,$users['staff']['ma_nv']) && !$adminModel->isStaffAccountActive($users['staff']['ma_nv']), 'omitted staff status preserves lock');
    $r=$login($handles['staff'],'staff');accountCheck(str_contains($r['location'],'auth=login'),'existing staff lock guard still denies new login');
    accountCheck($adminModel->saveStaff(array_replace($staffPayload,['trang_thai'=>'active']),$users['staff']['ma_nv'])&&!$access->validContext($savedStaffContext),'admin staff edit unlock advances version');
    accountCheck($who($handles['admin'])['logged_in'],'staff lock does not invalidate admin');
    foreach(['khach_hang','hoa_don','danh_gia'] as $c)accountCheck(serialize($baseline[$c])===serialize(iterator_to_array($db->{$c}->find($c==='khach_hang'?['ma_kh'=>['$in'=>[101,102]]]:[]))),'unchanged target/other '.$c.' data');
    $xuAfter=[];foreach($db->khach_hang->find([]) as $profile)$xuAfter[$profile['ma_kh']]=$profile['xu'];accountCheck($xuBefore===$xuAfter,'all customer Xu balances unchanged');
    accountCheck(serialize($otherBefore)===serialize($db->nguoidung->findOne(['_id'=>$otherBefore['_id']])),'other login account unchanged');
    foreach ([dirname($root).'/frontend/public/index.php', $root.'/public/index.php'] as $file) {
        $src = file_get_contents($file);
        $guard = strpos($src, 'AccountAccess::enforceWebRequest($pdo)');
        $route = strpos($src, "\$r = \$_GET['r']");
        accountCheck($guard !== false && $route !== false && $guard < $route, 'request guard precedes routing in '.$file);
    }
    $status=0;echo 'AccountDeactivationHttpTest: PASS ('.$count.' assertions, PHP '.PHP_VERSION.')'.PHP_EOL;
    }
} catch(Throwable $e){fwrite(STDERR,'AccountDeactivationHttpTest: FAIL: '.$e->getMessage().PHP_EOL);if(isset($r['body'])&&strlen($r['body'])<300)fwrite(STDERR,'Fixture short error: '.strip_tags($r['body']).PHP_EOL);if(is_file($dir.'/server.log')){foreach(file($dir.'/server.log',FILE_IGNORE_NEW_LINES) as $line)if(str_contains($line,'Fatal error:')||str_contains($line,'Parse error:'))fwrite(STDERR,substr($line,0,320).PHP_EOL);}}
finally {
    foreach($handles as $h)curl_close($h);
    if(is_resource($server)){proc_terminate($server);proc_close($server);}
    // Delete only this random fixture DB and this test's exact temporary files.
    if(preg_match('/^skinsyntax_account_access_fixture_[a-f0-9]+$/D',$name))$client->dropDatabase($name);
    foreach(glob($dir.'/*') as $file)if(is_file($file))unlink($file);
    rmdir($dir);
}
exit($status);
