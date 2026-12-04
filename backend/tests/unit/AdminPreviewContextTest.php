<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/services/AdminPreviewContext.php';
function current_role(): string {return $GLOBALS['fixtureRole'];}
session_id('admin-preview-local-fixture');session_start();
$GLOBALS['fixtureRole']='admin';$_SESSION=['user'=>['id'=>'fixture-admin','auth_version'=>1]];
$a=AdminPreviewContext::context();
if (!preg_match('/^[a-f0-9]{64}$/D',$a) || $a!==AdminPreviewContext::context()) throw new RuntimeException('Opaque stable partition failed.');
$_SESSION['user']['auth_version']=2;
if ($a===AdminPreviewContext::context()) throw new RuntimeException('Version not isolated.');
$_SESSION['user']['auth_version']=1;$GLOBALS['fixtureRole']='nhanvien';
if ($a===AdminPreviewContext::context()) throw new RuntimeException('Role not isolated.');
$GLOBALS['fixtureRole']='admin';$_SESSION['user']['id']='fixture-other';
if ($a===AdminPreviewContext::context()) throw new RuntimeException('Account not isolated.');
$GLOBALS['fixtureRole']='khach_hang';if(AdminPreviewContext::context()!=='')throw new RuntimeException('Customer partition allowed.');
unset($_SESSION['user']);$GLOBALS['fixtureRole']='admin';if(AdminPreviewContext::context()!=='')throw new RuntimeException('Guest partition allowed.');
session_write_close();
echo "PASS opaque stable partition, account/role/version isolation, customer and guest denial\n";
