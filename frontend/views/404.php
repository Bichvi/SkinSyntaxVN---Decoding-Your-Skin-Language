<?php
if(!class_exists('StorefrontErrorPage')) {
    foreach([dirname(__DIR__,2).'/backend/app/services/StorefrontErrorPage.php',dirname(__DIR__,2).'/html/app/services/StorefrontErrorPage.php'] as $file) {
        if(is_file($file)){require_once $file;break;}
    }
}
StorefrontErrorPage::notFound();
