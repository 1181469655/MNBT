<?php
$root = realpath(__DIR__ . '/..'); // 仓库根目录（本文件位于 tools/），并消除符号链接影响
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// 1. 安全过滤：去除路径中的 ../ 和 ./，防止路径遍历
$safePath = str_replace(['../', './', '..\\', '.\\'], '', $path);
// 确保路径以 / 开头
if (substr($safePath, 0, 1) !== '/') {
    $safePath = '/' . $safePath;
}

$phpFile = $root . $safePath;

// 2. 核心防御：使用 realpath 解析真实路径，并检查是否在允许的 $root 目录下
$realFile = realpath($phpFile);

// P4-2：旧静态资源目录 imsetes/ 已并入 assets/，开发服务器保持永久重定向
if (preg_match('#^/imsetes/(.*)$#', $safePath, $m)) {
    $target = '/assets/' . $m[1];
    $qs = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
    if (is_string($qs) && $qs !== '') {
        $target .= '?' . $qs;
    }
    header('Location: ' . $target, true, 301);
    return true;
}

// S14/R22：敏感目录直连一律 403（与 .htaccess / nginx_deny.conf 同源）
if (preg_match('#^/(src|database|runtime)(/|$)#', $safePath)) {
    http_response_code(403);
    exit('Forbidden');
}

if ($realFile !== false && strpos($realFile, $root) === 0) {

    // 处理 PHP 文件
    if (is_file($realFile) && substr($realFile, -4) === '.php') {
        chdir(dirname($realFile));
        require $realFile;
        return true;
    }

    // 处理静态资源
    if (is_file($realFile)) {
        $ext = pathinfo($realFile, PATHINFO_EXTENSION);
        $mime = [
            'css'=>'text/css',
            'js'=>'application/javascript',
            'mjs'=>'application/javascript',
            'json'=>'application/json',
            'map'=>'application/json',
            'vue'=>'text/plain; charset=utf-8',
            'svg'=>'image/svg+xml',
            'webp'=>'image/webp',
            'woff'=>'font/woff',
            'woff2'=>'font/woff2',
            'png'=>'image/png',
            'jpg'=>'image/jpeg',
            'gif'=>'image/gif',
            'ico'=>'image/x-icon'
        ];
        if (isset($mime[$ext])) {
            header('Content-Type: ' . $mime[$ext]);
        }
        readfile($realFile);
        return true;
    }
}

// 文件未找到或路径非法：交给插件通用路由
$commonFile = $root . '/src/Kernel/Common.php';
if (is_file($commonFile)) {
    require $commonFile;
    if (function_exists('mnbt_plugin_dispatch_route') && mnbt_plugin_dispatch_route()) {
        return true;
    }
}

return false;