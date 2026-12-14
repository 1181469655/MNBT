<?php
/**
 * 文件管理兼容层（R7/P1-6 后仅保留路径规范化函数）
 *
 * 业务动作已迁到 src/Modules/User/Http/File*Controller.php；本文件保留 mnbt_file_* 函数，
 * 供 app_plugins/mobile_bridge 以 __bridge_defs__ 方式只取函数定义（file.read / file.copy /
 * file.delete_batch / file.upload* 与 SQL 导入都用这套规范化再自己调宝塔接口）。
 * 这些函数依赖入口预置的 $os_xt / $yhc，请在 user 作用域下使用。
 */
if (!defined('IN_CRONLITE')) exit('Access Denied');

if (!function_exists('mnbt_file_norm_path')) {
    /**
     * 规范化站点相对路径：返回以 / 开头、无冗余分隔符、不含 . / .. 穿越段的路径。
     * 非法输入返回 null。根目录返回 '/'。
     */
    function mnbt_file_norm_path($path)
    {
        if (!is_string($path) || $path === '') return null;
        if (strpos($path, "\0") !== false) return null;
        if (strpos($path, '\\') !== false) return null;
        if (substr($path, 0, 1) !== '/') return null;
        $path = preg_replace('#/+#', '/', $path);
        $segments = explode('/', substr($path, 1));
        $out = [];
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') return null;
            $out[] = $seg;
        }
        return '/' . implode('/', $out);
    }
}

if (!function_exists('mnbt_file_check_name')) {
    /** 校验单级文件/目录名：禁止空名、路径分隔符、穿越段与控制字符 */
    function mnbt_file_check_name($name)
    {
        if (!is_string($name) || $name === '' || $name === '.' || $name === '..') return false;
        if (strpos($name, '/') !== false || strpos($name, '\\') !== false) return false;
        if (strpos($name, "\0") !== false) return false;
        if (preg_match('/[\x00-\x1f\x7f]/', $name)) return false;
        return true;
    }
}

if (!function_exists('mnbt_file_base')) {
    /** 站点在节点上的绝对根目录（不含尾部斜杠） */
    function mnbt_file_base()
    {
        global $os_xt, $yhc;
        return rtrim($os_xt . $yhc['sqldz'], '/');
    }
}

if (!function_exists('mnbt_file_abs')) {
    /** 站点相对路径 → 节点绝对路径（mnbt_file_norm_path 校验通过后调用） */
    function mnbt_file_abs($rel)
    {
        return mnbt_file_base() . ($rel === '/' ? '' : $rel);
    }
}

if (!function_exists('mnbt_file_rel_child')) {
    /** 目录相对路径 + 单级文件名 → 相对路径 */
    function mnbt_file_rel_child($dir, $name)
    {
        return ($dir === '/' ? '' : $dir) . '/' . $name;
    }
}

if (!function_exists('mnbt_file_is_ok')) {
    /** 判断宝塔接口返回是否成功（兼容 status 布尔/字符串 与 msg='success' 两种风格） */
    function mnbt_file_is_ok($r)
    {
        if (!is_array($r)) return false;
        if (isset($r['status'])) {
            return $r['status'] === true || $r['status'] === 'true' || $r['status'] === 1 || $r['status'] === '1';
        }
        return (($r['msg'] ?? '') === 'success');
    }
}

if (!function_exists('mnbt_file_names_from_post')) {
    /** 读取文件名数组参数：支持数组与 JSON 字符串两种提交形式 */
    function mnbt_file_names_from_post($key = 'names')
    {
        $raw = $_POST[$key] ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) return null;
        $names = [];
        foreach ($raw as $v) {
            if (!is_string($v)) return null;
            $v = trim($v);
            if ($v !== '') $names[] = $v;
        }
        return array_values(array_unique($names));
    }
}
