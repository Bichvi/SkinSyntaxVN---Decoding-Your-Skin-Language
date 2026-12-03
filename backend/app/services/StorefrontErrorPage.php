<?php
/** Shared, database-free 404 document. Offline/error variants use the same template in the worker. */
final class StorefrontErrorPage
{
    public static function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        $base=defined('BASE_URL')?rtrim((string)BASE_URL,'/'):rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php')),'/');
        $assets=is_callable(['StorefrontLoadingShell','assetBase'])?StorefrontLoadingShell::assetBase():$base.'/assets';
        $home=$base.'/index.php';$catalog=$home.'?r=tatca';
        $values=[
            '__SS_ASSETS__'=>$assets,'__SS_HOME__'=>$home,'__SS_CATALOG__'=>$catalog,
            '__SS_PAGE_TITLE__'=>'Không tìm thấy trang','__SS_KIND__'=>'notfound','__SS_STATE__'=>'notfound','__SS_CODE__'=>'404',
            '__SS_HEADING__'=>'Hình như mình đi lạc rồi.',
            '__SS_COPY__'=>'Trang bạn tìm có thể đã được chuyển đi hoặc không còn tồn tại. Cùng SYNA tìm lại điều bạn cần nhé.',
            '__SS_PRIMARY_HREF__'=>$home,'__SS_PRIMARY_TEXT__'=>'Về trang chủ',
            '__SS_SECONDARY_HREF__'=>$catalog,'__SS_SECONDARY_TEXT__'=>'Xem sản phẩm',
            '__SS_HINT__'=>'Bạn cũng có thể kiểm tra lại đường dẫn vừa mở.',
        ];
        $values=array_map(static fn($value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),$values);
        $values['__SS_SAVED_HIDDEN__']='hidden';$values['__SS_SNAPSHOT__']='';
        $template=dirname(__DIR__,3).'/frontend/public/assets/loading/error.html';
        if(!is_file($template)){echo '<h1>Không tìm thấy trang</h1>';return;}
        echo strtr((string)file_get_contents($template),$values);
    }
}
