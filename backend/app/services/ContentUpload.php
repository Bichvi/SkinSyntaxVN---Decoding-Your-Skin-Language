<?php
declare(strict_types=1);
require_once __DIR__.'/ContentCmsDomain.php';
final class ContentUpload {
 public static function store(array $file,string $root):array {
  if((int)($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($file['tmp_name']??''))) return ['ok'=>false,'error'=>'upload'];
  $tmp=(string)$file['tmp_name'];$info=@getimagesize($tmp);$mime=$info['mime']??(function_exists('finfo_open')?(new finfo(FILEINFO_MIME_TYPE))->file($tmp):'');$check=ContentCmsDomain::validateUpload(['size'=>(int)($file['size']??0),'mime'=>(string)$mime],is_array($info)?[$info[0],$info[1]]:null);if(!$check['ok'])return['ok'=>false,'errors'=>$check['errors']];
  if(!is_dir($root)&&!mkdir($root,0775,true)&&!is_dir($root))return['ok'=>false,'error'=>'storage'];$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime];$name=bin2hex(random_bytes(16)).'.'.$ext;$target=rtrim($root,'/\\').DIRECTORY_SEPARATOR.$name;if(!move_uploaded_file($tmp,$target))return['ok'=>false,'error'=>'storage'];return['ok'=>true,'name'=>$name,'mime'=>$mime,'width'=>$info[0],'height'=>$info[1],'bytes'=>(int)$file['size']];
 }
 public static function remove(string $root,string $name): void {
  if(!preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D',$name))return;
  $path=rtrim($root,'/\\').DIRECTORY_SEPARATOR.$name;
  if(is_file($path))@unlink($path);
 }
}
