<?php

namespace App\Utils;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * 過濾使用者輸入的 HTML，只保留 CKEditor 會產生的格式。
 * 在輸出時使用，既有資料才會一併受保護：{!! HtmlSanitizer::clean($html) !!}
 */
class HtmlSanitizer
{
    // 只允許編輯器的 class，避免內容借用 Bootstrap 等樣式蓋住頁面
    private const ALLOWED_CLASSES = [
        'image',
        'image_resized',
        'image-inline',
        'image-style-side',
        'image-style-align-left',
        'image-style-align-center',
        'image-style-align-right',
        'image-style-block-align-left',
        'image-style-block-align-right',
        'table',
        'media',
    ];

    private const ALLOWED_CSS = [
        'width',
        'text-align',
        'text-decoration',
        'font-weight',
        'font-style',
        'color',
        'background-color',
    ];

    private static ?HTMLPurifier $purifier = null;

    public static function clean(?string $html): string
    {
        self::$purifier ??= new HTMLPurifier(self::config());

        return self::$purifier->purify((string) $html);
    }

    /** 連結只允許 http/https，其他協定（例如 javascript:）一律換成 # */
    public static function url(?string $url): string
    {
        $url = asset((string) $url);

        return preg_match('#^https?://#i', $url) ? $url : '#';
    }

    private static function config(): HTMLPurifier_Config
    {
        $config = HTMLPurifier_Config::createDefault();
        // 不寫快取檔，免去正式機的目錄權限設定
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('Attr.AllowedClasses', self::ALLOWED_CLASSES);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.AllowedRel', ['noopener', 'noreferrer', 'nofollow']);
        $config->set('CSS.AllowedProperties', self::ALLOWED_CSS);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp', '#^https://www\.youtube(-nocookie)?\.com/embed/#');

        // HTMLPurifier 只內建 HTML 4 的元素
        $config->set('HTML.DefinitionID', 'ckeditor');
        $definition = $config->maybeGetRawHTMLDefinition();
        $definition->addElement('figure', 'Block', 'Flow', 'Common');
        $definition->addElement('figcaption', 'Block', 'Flow', 'Common');
        $definition->addElement('oembed', 'Block', 'Inline', 'Common', ['url*' => 'URI']);
        $definition->addAttribute('iframe', 'allowfullscreen', 'Bool');

        return $config;
    }
}
