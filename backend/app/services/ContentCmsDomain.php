<?php
declare(strict_types=1);
final class ContentCmsDomain {
 public const STATUSES=['draft','pending_review','published','archived'];
 public const CATEGORIES=['skin-knowledge','ingredients','skin-care','routine','product-selection'];
 public const ROLES=['writer','editor','admin'];
 public static function slug(string $v): string { $v=trim($v); $map=['à'=>'a','á'=>'a','ả'=>'a','ã'=>'a','ạ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ẳ'=>'a','ẵ'=>'a','ặ'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ẩ'=>'a','ẫ'=>'a','ậ'=>'a','è'=>'e','é'=>'e','ẻ'=>'e','ẽ'=>'e','ẹ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ể'=>'e','ễ'=>'e','ệ'=>'e','ì'=>'i','í'=>'i','ỉ'=>'i','ĩ'=>'i','ị'=>'i','ò'=>'o','ó'=>'o','ỏ'=>'o','õ'=>'o','ọ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ổ'=>'o','ỗ'=>'o','ộ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ở'=>'o','ỡ'=>'o','ợ'=>'o','ù'=>'u','ú'=>'u','ủ'=>'u','ũ'=>'u','ụ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ử'=>'u','ữ'=>'u','ự'=>'u','ỳ'=>'y','ý'=>'y','ỷ'=>'y','ỹ'=>'y','ỵ'=>'y','đ'=>'d'];$v=strtr(mb_strtolower($v,'UTF-8'),$map);$v=preg_replace('/[^a-z0-9]+/','-',$v)??''; return trim($v,'-'); }
 public static function validateArticle(array $a,array $slugs=[],array $products=[],?array $categories=null): array { $e=[];$t=trim((string)($a['title']??''));$x=trim((string)($a['excerpt']??''));$c=trim((string)($a['category_slug']??''));$s=self::slug((string)($a['slug']??$t));$st=trim((string)($a['status']??'draft'));$categories=$categories??self::CATEGORIES;if($t==='')$e['title']='required';if(mb_strlen($t)>180)$e['title']='too_long';if(mb_strlen($x)>500)$e['excerpt']='too_long';if(!in_array($c,$categories,true))$e['category_slug']='invalid';if($s==='')$e['slug']='empty';if(in_array($s,$slugs,true))$e['slug']='duplicate';if(!in_array($st,self::STATUSES,true))$e['status']='invalid';foreach((array)($a['related_product_ids']??[])as$id)if(!in_array((string)$id,array_map('strval',$products),true))$e['related_product_ids']='unknown_product';if(mb_strlen((string)($a['seo']['title']??''))>180)$e['seo.title']='too_long';if(mb_strlen((string)($a['seo']['description']??''))>320)$e['seo.description']='too_long';return['ok'=>$e===[],'errors'=>$e,'slug'=>$s];}
 public static function canTransition(string $f,string $t,string $r): bool {if(!in_array($r,self::ROLES,true)||!in_array($f,self::STATUSES,true)||!in_array($t,self::STATUSES,true))return false;if($r==='writer')return$f==='draft'&&$t==='pending_review';if($r==='editor')return in_array([$f,$t],[['pending_review','published'],['pending_review','draft'],['published','archived']],true);return in_array([$f,$t],[['draft','pending_review'],['pending_review','published'],['pending_review','draft'],['published','archived'],['archived','draft']],true);}
 public static function canEdit(string $o,string $a,string $r,string $s): bool{return$r==='admin'||($r==='writer'&&$o===$a&&$s==='draft')||($r==='editor'&&in_array($s,['draft','pending_review'],true));}
 public static function sanitizeHtml(string $html): string {
  $html=preg_replace('/<!--.*?-->/s','',$html)??'';
  $html=preg_replace('/<\s*(script|iframe|form|object|embed|style|link)\b[^>]*>.*?(?:<\s*\/\s*\1\s*>|$)/is','',$html)??'';
  $allowed=['p'=>true,'br'=>true,'strong'=>true,'em'=>true,'ul'=>true,'ol'=>true,'li'=>true,'h2'=>true,'h3'=>true,'a'=>true,'blockquote'=>true];
  return preg_replace_callback('/<\s*(\/?)\s*([a-z0-9]+)([^>]*)>/i',static function(array $m)use($allowed):string{
   $tag=strtolower($m[2]);if(!isset($allowed[$tag]))return '';
   if($m[1]==='/'||$tag==='br')return $m[1]==='/'&&$tag!=='br' ? '</'.$tag.'>' : ($tag==='br'?'<br>':'');
   if($tag!=='a')return '<'.$tag.'>';
   if(!preg_match('/\b(?:href|src)\s*=\s*(["\'])(.*?)\1/is',$m[3],$attr))return '<a>';
   $url=trim(html_entity_decode($attr[2],ENT_QUOTES,'UTF-8'));
   if(!preg_match('/^(?:https?:\/\/|\/|#)/i',$url))return '<a>';
   return '<a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">';
  },$html)??'';
 }
 public static function isPublic(array $a,?int $now=null): bool{$p=strtotime((string)($a['published_at']??''));return($a['status']??'')==='published'&&$p!==false&&$p<=($now??time());}
 public static function validateUpload(array $f,?array $i=null): array{$e=[];$z=(int)($f['size']??0);$m=(string)($f['mime']??'');if($z<=0||$z>5*1024*1024)$e['size']='invalid';if(!in_array($m,['image/jpeg','image/png','image/webp'],true))$e['mime']='invalid';if(!is_array($i)||(int)($i[0]??0)<=0||(int)($i[1]??0)<=0)$e['decode']='invalid';if(is_array($i)&&((int)$i[0]>4000||(int)($i[1]??0)>4000))$e['dimensions']='too_large';return['ok'=>$e===[],'errors'=>$e];}
}
