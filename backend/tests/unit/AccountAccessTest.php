<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/services/AccountAccess.php';
require_once __DIR__ . '/../../app/services/MobileSessionStore.php';
require_once __DIR__ . '/support/AccountAccessFake.php';

$count = 0;
function expectAccess(bool $ok, string $label): void { global $count; if (!$ok) throw new RuntimeException($label); $count++; echo 'PASS ' . $label . PHP_EOL; }
function accessThrows(callable $f): bool { try { $f(); return false; } catch (AccountAccessDenied $e) { return true; } }
$db = new AccountAccessFakeDb();
$a = ['_id' => 'account-a', 'email' => 'a@example.test', 'is_test_account' => true, 'acceptance_run' => 'fixture-run', 'ho_ten' => 'A'];
$b = ['_id' => 'account-b', 'email' => 'b@example.test'];
$a['id'] = 51;
$db->nguoidung->rows = [$a, $b];
$db->nhan_vien->rows = [['_id' => 'staff-a', 'ma_nv' => 9, 'email' => 'staff@example.test', 'trang_thai' => 'active'], ['_id' => 'admin-a', 'ma_nv' => 1, 'email' => 'admin@example.test']];
$db->khach_hang->rows = [['ma_kh' => 51, 'email' => $a['email']], ['ma_kh' => 52, 'email' => $b['email']]];
$access = new AccountAccess($db); $mobile = new MobileSessionStore($db);
$context = $access->contextForAccount('nguoidung', $a);
$staffContext = $access->contextForAccount('nhan_vien', $db->nhan_vien->rows[0]);
$adminContext = $access->contextForAccount('nhan_vien', $db->nhan_vien->rows[1]);
$old = ['user' => ['id' => 51, 'email' => $a['email'], 'role' => 'khach_hang'], 'auth_context' => $context];
$legacy = ['user' => ['id' => 51, 'email' => $a['email'], 'role' => 'khach_hang']];
expectAccess($access->validateWebSession($legacy) && $legacy['auth_context']['auth_version'] === 0, 'healthy legacy web session remains usable at version zero');
$legacySnapshot = ['user' => $legacy['user']];
$tokenA = $mobile->issue(51); $tokenB = $mobile->issue(52);
$legacyToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$db->mobile_sessions->insertOne(['customer_id' => 51, 'token_hash' => hash('sha256', $legacyToken), 'expires_at' => new \MongoDB\BSON\UTCDateTime((time() + 60) * 1000)]);
expectAccess($mobile->customerIdForToken($legacyToken) === 51, 'normal legacy mobile bearer works at version zero');
$other = serialize($db->nguoidung->rows[1]);
expectAccess(accessThrows(fn() => $mobile->issue(52, $context)), 'mobile issuance cannot switch to another profile after authentication');
expectAccess(accessThrows(fn() => $access->changeStatus('nguoidung', 'account-a', 'disabled')), 'marked acceptance identity requires an explicit matching run');
expectAccess(accessThrows(fn() => $access->changeStatus('nguoidung', 'account-a', 'disabled', 'wrong-run')), 'mismatched acceptance_run rejects account mutation');
expectAccess(accessThrows(fn() => $access->changeStatus('nguoidung', 'account-b', 'disabled', 'fixture-run')), 'non-test identity cannot pass test account guard');
$locked = $access->changeStatus('nguoidung', 'account-a', 'disabled', 'fixture-run');
expectAccess($locked['auth_version'] === 1 && $locked['revocation_complete'] && $locked['revoked_count'] === 2, 'lock increments version and soft revokes own canonical and legacy mobile sessions');
expectAccess(serialize($db->nguoidung->rows[1]) === $other, 'other account is byte-for-byte unchanged');
expectAccess($mobile->customerIdForToken($tokenA['token']) === null && $mobile->customerIdForToken($legacyToken) === null, 'locked account cannot authenticate with old mobile tokens');
expectAccess($mobile->customerIdForToken($tokenB['token']) === 52, 'other customer bearer stays valid');
expectAccess(accessThrows(fn() => $mobile->issue(51)), 'direct token issuer rejects locked account');
expectAccess(accessThrows(fn() => $access->contextForAccount('nguoidung', $a)), 'fresh login reloads status rather than trusting an old account object');
$copy = $old; expectAccess(!$access->validateWebSession($copy) && empty($copy['user']), 'old authenticated request loses all session identity after lock');
expectAccess(accessThrows(fn() => $access->assertDelegatedClaims(['em' => $a['email'], 'auth_context' => $context])), 'old delegated token is denied after lock');
$unlock = $access->changeStatus('nguoidung', 'account-a', 'active', 'fixture-run');
expectAccess($unlock['auth_version'] === 2, 'unlock advances version instead of restoring old auth version');
$copy = $old; expectAccess(!$access->validateWebSession($copy), 'previously versioned web session cannot revive on unlock');
expectAccess(!$access->validateWebSession($legacySnapshot), 'old session without auth metadata cannot adopt unlocked account version');
expectAccess($mobile->customerIdForToken($tokenA['token']) === null, 'unlock does not restore revoked mobile bearer');
expectAccess(accessThrows(fn() => $access->contextForAccount('nguoidung', $a)), 'stale credential check cannot stamp new version after unlock');
$fresh = $access->contextForAccount('nguoidung', $access->accountById('nguoidung', 'account-a'));
$session = ['user' => ['id' => 51, 'email' => $a['email'], 'role' => 'khach_hang'], 'auth_context' => $fresh];
expectAccess($access->validateWebSession($session), 'fresh login after unlock gets the new version');
expectAccess(accessThrows(fn() => $access->assertDelegatedClaims(['em' => $a['email']])), 'legacy delegated token cannot survive lock followed by unlock');
$unlockedToken = $mobile->issue(51)['token'];
expectAccess($mobile->customerIdForToken($unlockedToken) === 51, 'new mobile bearer is issued safely after unlock');
$access->revokeMobileSessions($a, $locked['auth_version'], 'fixture-run');
expectAccess($mobile->customerIdForToken($unlockedToken) === 51, 'late lock cleanup preserves fresh bearer after unlock');
foreach (['disabled','locked','inactive','tam_khoa','deleted',' DISABLED '] as $status) expectAccess(!AccountAccess::allowed(['trang_thai' => $status]), 'deny status ' . trim($status));
expectAccess(!AccountAccess::allowed(['deleted_at' => 'yesterday']) && !AccountAccess::allowed(['auth_version' => null]), 'deleted identities and malformed versions fail closed');
expectAccess($access->validContext($staffContext) && $access->validContext($adminContext), 'normal staff/admin remain active and isolated');
$db->nguoidung->insertOne(['_id' => 'shadow-customer', 'email' => 'staff@example.test']);
expectAccess(accessThrows(fn() => $access->contextForAccount('nguoidung', ['_id'=>'shadow-customer'])), 'linked customer OAuth identity cannot bypass staff account precedence');
$collision = new \MongoDB\BSON\ObjectId();$id = (string)$collision;
$db->nguoidung->insertOne(['_id' => $collision, 'email' => 'object@example.test']);
$db->nguoidung->insertOne(['_id' => $id, 'email' => 'string@example.test']);
expectAccess(accessThrows(fn() => $access->accountById('nguoidung', $id)), 'ambiguous string/ObjectId input never selects an arbitrary account');
expectAccess($access->validContext($access->contextForAccount('nguoidung', ['_id' => $collision])), 'typed session reference resolves ObjectId without string collision');
$db->mobile_sessions->failUpdates = true;
$failure = $access->changeStatus('nguoidung', 'account-a', 'locked', 'fixture-run');
expectAccess(!$failure['revocation_complete'] && !$access->validContext($fresh), 'failed bearer cleanup is explicit and auth version already denies old credentials');
$cleanupFailureUnlock = $access->changeStatus('nguoidung', 'account-a', 'active', 'fixture-run');
expectAccess(!$cleanupFailureUnlock['revocation_complete'] && $mobile->customerIdForToken($unlockedToken) === null,
    'version mismatch denies an unrevoked bearer even after unlock and cleanup failure');
$db->mobile_sessions->failUpdates = false;
expectAccess(accessThrows(fn() => $mobile->revokeForAccountId('account-a', 'wrong-run')), 'standalone revocation checks acceptance run');
expectAccess($mobile->revokeForAccountId('account-a', 'fixture-run') >= 1, 'bearer cleanup can be retried by canonical account ID');
$access->changeStatus('nguoidung', 'account-a', 'locked', 'fixture-run');
$db->nguoidung->beforeUpdate = static function ($collection): void { $collection->rows[0]['auth_version']++; };
$race = false;try { $access->changeStatus('nguoidung', 'account-a', 'active', 'fixture-run'); } catch (RuntimeException $e) { $race = true; }
expectAccess($race && $db->nguoidung->rows[0]['trang_thai'] === 'locked', 'CAS refuses concurrent status/version mutation');
$ids = new AccountAccessFakeDb();
$oid = new \MongoDB\BSON\ObjectId();
$ids->nguoidung->rows = [
    ['_id'=>$oid, 'email'=>'object@example.test'],
    ['_id'=>'numeric', 'id'=>731, 'email'=>'business@example.test'],
    ['_id'=>'other', 'email'=>'other@example.test'],
];
$guard = new AccountAccess($ids);
$validate = static function (array $user, ?array $context = null) use ($guard): bool {
    $candidate = ['user'=>$user];
    if ($context !== null) $candidate['auth_context'] = $context;
    try { return $guard->validateWebSession($candidate); }
    catch (AccountAccessDenied $error) { return false; }
};
$objectUser = ['id'=>(string)$oid,'email'=>'object@example.test','role'=>'khach_hang'];
expectAccess($validate($objectUser), 'legacy ObjectId string and email resolve together');
expectAccess($validate(['id'=>731,'email'=>'business@example.test']), 'legacy numeric business ID resolves without treating it as Mongo ID');
expectAccess($validate(['id'=>'731','email'=>'business@example.test']), 'numeric string business ID matches existing numeric business field');
expectAccess(!$validate(array_replace($objectUser,['id'=>'other'])), 'other account ID with correct email is denied');
expectAccess(!$validate(array_replace($objectUser,['id'=>'missing'])), 'unknown ID cannot fall back to email');
$missing = $objectUser; unset($missing['id']);
expectAccess(!$validate($missing), 'missing legacy ID is denied');
expectAccess(!$validate(array_replace($objectUser,['id'=>$oid])), 'raw BSON ObjectId is denied because issuer stores its string');
expectAccess(!$validate(array_replace($objectUser,['id'=>['$ne'=>null]])), 'non scalar ID is denied');
expectAccess(!$validate(array_replace($objectUser,['id'=>'731x'])), 'malformed business ID is denied');
expectAccess(!$validate(array_replace($objectUser,['email'=>'other@example.test'])), 'ID and different account email are denied');
$objectContext = $guard->contextForAccount('nguoidung', $ids->nguoidung->rows[0]);
expectAccess($validate($objectUser,$objectContext), 'versioned session validates ID email and typed context');
expectAccess(!$validate(array_replace($objectUser,['id'=>'other']),$objectContext), 'versioned context cannot hide mismatched user ID');
expectAccess(!$validate($objectUser,array_replace($objectContext,['account_id_type'=>'string'])), 'wrong BSON type in new context is denied');
$ids->nguoidung->rows[0]['email']='changed@example.test';
expectAccess(!$validate($objectUser,$objectContext), 'old session email cannot follow renamed account');
$ids->nguoidung->rows[0]['email']='object@example.test';
$ids->nguoidung->rows[]=['_id'=>'collision','id'=>(string)$oid,'email'=>'collision@example.test'];
expectAccess(!$validate($objectUser), 'multiple ID representations never select arbitrary account');
array_pop($ids->nguoidung->rows);
$ids->nguoidung->rows[]=['_id'=>'duplicate','email'=>'object@example.test'];
expectAccess(!$validate($objectUser), 'duplicate email identities fail closed after ID lookup');
array_pop($ids->nguoidung->rows);
$guard->changeStatus('nguoidung',$oid,'disabled');
$guard->changeStatus('nguoidung',$oid,'active');
expectAccess(!$validate($objectUser) && !$validate($objectUser,$objectContext), 'unlock restores neither legacy nor versioned old identity');
$db->nguoidung->failReads = true;
$snapshot = $session;$outage = false;try { $access->validateWebSession($session); } catch (RuntimeException $e) { $outage = true; }
expectAccess($outage && $snapshot === $session, 'DB outage preserves session state and never authenticates an unverified request');
echo 'AccountAccessTest: PASS (' . $count . ' assertions)' . PHP_EOL;
