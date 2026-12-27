<?php
/**
 * 主机安全模块路由（域名维度违禁词检查）
 *
 * 固定段一律 priority=5，避免被 {id} / {level} 通配吞掉。
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtHostSec = new \MNBT\Modules\HostSecurity\Http\HostSecController();
$mnbtHostSecWord = new \MNBT\Modules\HostSecurity\Http\WordController();
$mnbtHostSecPolicy = new \MNBT\Modules\HostSecurity\Http\PolicyController();

// 检查
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/domains', [$mnbtHostSec, 'domains'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '可检查域名列表', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/stats', [$mnbtHostSec, 'stats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '主机安全总览', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/host-security/checks', [$mnbtHostSec, 'check'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '下发域名违禁词检查', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/checks', [$mnbtHostSec, 'checks'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '检查记录', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/host-security/checks', [$mnbtHostSec, 'clearOld'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '清理旧检查记录', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/matches', [$mnbtHostSec, 'matches'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '命中明细', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);

// 词库
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/words/stats', [$mnbtHostSecWord, 'stats'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '词库统计与来源', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/host-security/words/import', [$mnbtHostSecWord, 'import'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '导入开源词库快照', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/words', [$mnbtHostSecWord, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '词库列表', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/host-security/words', [$mnbtHostSecWord, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '添加自定义词', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000, 3100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/host-security/words/{id}', [$mnbtHostSecWord, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '修改词条等级/状态', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/host-security/words/{id}', [$mnbtHostSecWord, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除词条', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);

// 分级处置策略、白名单与审计
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/policies', [$mnbtHostSecPolicy, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '分级处置策略', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('PUT', '/v1/admin/host-security/policies/{level}', [$mnbtHostSecPolicy, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '保存分级处置策略', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/whitelist', [$mnbtHostSecPolicy, 'whitelist'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '白名单列表', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/host-security/whitelist', [$mnbtHostSecPolicy, 'whitelistStore'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '添加白名单', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000, 3100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/host-security/whitelist/{id}', [$mnbtHostSecPolicy, 'whitelistDestroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除白名单', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/host-security/action-logs', [$mnbtHostSecPolicy, 'logs'], ['scope' => 'admin', 'auth' => 'admin', 'priority' => 5, 'summary' => '处置审计日志', 'tags' => ['admin', 'host-security'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/host-security/action-logs/{id}/rollback', [$mnbtHostSecPolicy, 'rollback'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '回滚处置', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 4000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/host-security/matches/{id}/review', [$mnbtHostSecPolicy, 'review'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '复核命中记录', 'tags' => ['admin', 'host-security'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
