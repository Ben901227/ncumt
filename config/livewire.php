<?php

// 只列出與套件預設不同的項目，其餘沿用 vendor/livewire/livewire/config/livewire.php
return [

    // 元件留在 Livewire 2 的位置，Livewire 3 預設是 App\Livewire
    'class_namespace' => 'App\\Http\\Livewire',

    'view_path' => resource_path('views/livewire'),

    'pagination_theme' => 'bootstrap',

];
