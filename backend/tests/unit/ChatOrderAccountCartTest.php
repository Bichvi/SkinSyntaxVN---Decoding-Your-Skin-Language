<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/services/AccountCartBridge.php';
require_once __DIR__.'/../fixtures/ChatOrderMemoryDb.php';
function is_logged_in():bool{return true;}
function current_role():string{return 'khach_hang';}
function current_user():array{return ['email'=>'cart@example.test'];}
$db=new ChatOrderMemoryDb();
$db->khach_hang->docs=[['email'=>'cart@example.test','ma_kh'=>7]];
$db->customer_carts->docs=[['_id'=>'customer-cart:7','customer_id'=>7,'revision'=>1,'items'=>[['product_id'=>'101','quantity'=>2],['product_id'=>'102','quantity'=>3]]]];
$db->san_pham->docs=[['ma_san_pham'=>101,'ten_san_pham'=>'Fixture 101','trang_thai'=>'active','so_luong_ton_kho'=>20],['ma_san_pham'=>102,'ten_san_pham'=>'Fixture 102','trang_thai'=>'active','so_luong_ton_kho'=>20]];
$_SESSION=['gio_hang'=>['101'=>2,'102'=>3],'_ss_account_cart_owner'=>7];
$context=AccountCartBridge::begin($db,false);
if($context===null)throw new RuntimeException('Bridge unavailable');
// Another device adds an item while this order is being confirmed.
$db->customer_carts->docs[0]['items'][]=['product_id'=>'103','quantity'=>1];
$db->customer_carts->docs[0]['revision']++;
unset($_SESSION['gio_hang']['101']);$_SESSION['gio_hang']['102']=2;
AccountCartBridge::finish($db,$context);
$cart=(new CustomerCartStore($db))->get(7)['items'];
if($cart!==['102'=>2,'103'=>1] || $_SESSION['gio_hang']!==$cart)throw new RuntimeException('Ordered quantities must persist without losing concurrent additions');
$after=AccountCartBridge::begin($db,false);
if(isset($_SESSION['gio_hang']['101']) || $_SESSION['gio_hang']!==$cart)throw new RuntimeException('Account reload resurrected ordered products');
echo "PASS account cart removal, partial quantities, concurrent additions and reload\n";
