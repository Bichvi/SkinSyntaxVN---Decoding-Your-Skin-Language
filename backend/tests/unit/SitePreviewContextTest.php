<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/services/StorefrontLoadingShell.php';
require_once __DIR__ . '/../../app/services/SitePreviewContext.php';
session_id('site-preview-fixture');session_start();$_SESSION=[];
$guest=SitePreviewContext::context();
if(!preg_match('/^[a-f0-9]{64}$/D',$guest) || $guest!==SitePreviewContext::context())throw new RuntimeException('Guest partition failed');
$_SESSION=['user'=>['id'=>1,'role'=>'khach_hang','auth_version'=>1]];$customer=SitePreviewContext::context();
if($customer===$guest)throw new RuntimeException('Login not isolated');
$_SESSION['user']['auth_version']=2;if($customer===SitePreviewContext::context())throw new RuntimeException('Version not isolated');
$_SESSION['user']['auth_version']=1;$_SESSION['user']['role']='admin';if($customer===SitePreviewContext::context())throw new RuntimeException('Role not isolated');
$_SESSION['user']['role']='khach_hang';$_SESSION['user']['id']=2;if($customer===SitePreviewContext::context())throw new RuntimeException('Account not isolated');
session_write_close();session_id('site-preview-fixture-other');session_start();$_SESSION=[];
if($guest===SitePreviewContext::context())throw new RuntimeException('Guest sessions not isolated');
session_write_close();echo "PASS guest/session/account/role/auth-version isolation\n";
