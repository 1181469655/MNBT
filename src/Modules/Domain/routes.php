<?php
/**
 * 域名模块路由（原 domain_shop 插件的后台菜单/用户菜单与 AJAX）
 *
 * 后台：域名商品、DNS 服务商、DNS 记录；用户端：域名绑定、我的 DNS 记录。
 * 二级域名免费，开通通道由域名商品的 channel 决定（cname 泛解析 / dnspod API）。
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtDomainProduct = new \MNBT\Modules\Domain\Http\AdminProductController();
$mnbtDomainProvider = new \MNBT\Modules\Domain\Http\AdminProviderController();
$mnbtDomainRecord = new \MNBT\Modules\Domain\Http\AdminDnsRecordController();
$mnbtUserDomain = new \MNBT\Modules\Domain\Http\UserDomainController();

// 后台：域名商品
\MNBT\Http\Router::add('GET', '/v1/admin/domain/products', [$mnbtDomainProduct, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '域名商品列表', 'tags' => ['admin', 'domain'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/domain/products', [$mnbtDomainProduct, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '添加域名商品', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/domain/products/{id}', [$mnbtDomainProduct, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '编辑域名商品', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/domain/products/{id}', [$mnbtDomainProduct, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除域名商品', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/admin/domain/options', [$mnbtDomainProduct, 'options'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '域名商品下拉数据（宝塔节点/服务商）', 'tags' => ['admin', 'domain'], 'errors' => [1000]]);

// 后台：DNS 服务商
\MNBT\Http\Router::add('GET', '/v1/admin/domain/providers', [$mnbtDomainProvider, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => 'DNS 服务商列表', 'tags' => ['admin', 'domain'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/admin/domain/providers', [$mnbtDomainProvider, 'store'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '添加 DNS 服务商', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/admin/domain/providers/{id}', [$mnbtDomainProvider, 'update'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '编辑 DNS 服务商', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 3000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/domain/providers/{id}', [$mnbtDomainProvider, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除 DNS 服务商', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/admin/domain/providers/{id}/test', [$mnbtDomainProvider, 'test'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '测试 DNS 服务商连接', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 3000, 4000], 'idempotent' => true]);

// 后台：DNS 记录总览
\MNBT\Http\Router::add('GET', '/v1/admin/domain/dns-records', [$mnbtDomainRecord, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => 'DNS 记录列表（全局）', 'tags' => ['admin', 'domain'], 'errors' => [1000]]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/domain/dns-records/{id}', [$mnbtDomainRecord, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除 DNS 记录', 'tags' => ['admin', 'domain'], 'errors' => [1000, 1100, 2000, 4000, 5000], 'idempotent' => true]);

// 用户端：域名绑定
\MNBT\Http\Router::add('GET', '/v1/user/domains/bindings', [$mnbtUserDomain, 'bindings'], ['scope' => 'user', 'auth' => 'user', 'summary' => '已绑定域名与子目录下拉', 'tags' => ['user', 'domains'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/domains/available', [$mnbtUserDomain, 'available'], ['scope' => 'user', 'auth' => 'user', 'summary' => '本节点可用的免费基础域名', 'tags' => ['user', 'domains'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/user/domains', [$mnbtUserDomain, 'store'], ['scope' => 'user', 'auth' => 'user', 'summary' => '添加域名绑定', 'tags' => ['user', 'domains'], 'errors' => [1000, 1100, 2000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/domains/rename', [$mnbtUserDomain, 'rename'], ['scope' => 'user', 'auth' => 'user', 'summary' => '修改域名前缀', 'tags' => ['user', 'domains'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/domains', [$mnbtUserDomain, 'destroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除域名绑定', 'tags' => ['user', 'domains'], 'errors' => [1000, 1100, 2000, 4000, 5000], 'idempotent' => true]);

// 用户端：我的 DNS 记录
\MNBT\Http\Router::add('GET', '/v1/user/dns/records', [$mnbtUserDomain, 'dnsIndex'], ['scope' => 'user', 'auth' => 'user', 'summary' => '我的 DNS 记录', 'tags' => ['user', 'dns'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/user/dns/records', [$mnbtUserDomain, 'dnsStore'], ['scope' => 'user', 'auth' => 'user', 'summary' => '新增 DNS 记录', 'tags' => ['user', 'dns'], 'errors' => [1000, 1100, 2000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/dns/records/{id}', [$mnbtUserDomain, 'dnsDestroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除 DNS 记录', 'tags' => ['user', 'dns'], 'errors' => [1000, 1100, 2000, 4000, 5000], 'idempotent' => true]);

// 核心动作：主机开通后为 DNSPod 通道的基础域名自动建 A 记录（主机名取用户名）
if (function_exists('mnbt_add_action')) {
	mnbt_add_action('host.created', function ($host, $ctx = []) {
		if (!is_array($host)) {
			return;
		}
		$r = \MNBT\Modules\Domain\DnsService::autoCreateForHost($host);
		if (!empty($r['ok']) && function_exists('mnbt_log')) {
			mnbt_log('系统', '域名服务', '主机开通自动建 DNS：' . $r['msg'], '成功', $GLOBALS['DB'] ?? null);
		}
	}, 20);
}
