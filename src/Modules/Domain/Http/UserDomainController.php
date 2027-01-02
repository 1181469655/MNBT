<?php

namespace MNBT\Modules\Domain\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Domain\DnsService;
use MNBT\Modules\Domain\DomainBinder;
use MNBT\Modules\Domain\DomainService;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端域名服务（原 domain_shop 插件的 urllist/erurl/tjurl/scurl/seturl 与 DNS 记录 AJAX）
 *
 * 二级域名免费：CNAME 泛解析通道由管理员预配，DNSPod 通道在绑定时自动建 A 记录。
 */
final class UserDomainController
{
	/** GET /v1/user/domains/bindings 已绑定域名 + 子目录下拉 */
	public function bindings(array $params, array $ctx): Response
	{
		return Response::ok([
			'urls' => DomainBinder::rows(),
			'dirs' => DomainBinder::dirs(),
			'main' => (string)(NodeContext::host()['sqldz'] ?? ''),
			'als' => (string)(NodeContext::node()['als'] ?? ''),
			'limit' => (int)(NodeContext::host()['ymbds'] ?? 0),
		]);
	}

	/** GET /v1/user/domains/available 本节点可用的免费基础域名 */
	public function available(array $params, array $ctx): Response
	{
		$btdh = (string)(NodeContext::host()['ssbt'] ?? '');
		$out = [];
		foreach (DomainService::products($btdh, true) as $product) {
			$out[] = [
				'url' => (string)$product['url'],
				'js' => (string)($product['js'] ?? ''),
				'channel' => (string)($product['channel'] ?? DomainService::CHANNEL_CNAME),
			];
		}
		return Response::ok($out);
	}

	/** POST /v1/user/domains 添加域名（整站或子目录绑定） */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$domain = $this->normalizeDomain((string)$request->input('domain', ''));
		$path = (string)$request->input('path', DomainBinder::MAIN_PATH);

		if ($domain === '' || strlen($domain) > 128 || !preg_match('/^[a-z0-9]([a-z0-9\-.]*[a-z0-9])?$/', $domain) || strpos($domain, '..') !== false) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '域名格式错误');
		}
		$ip = DomainBinder::nodeIp();
		if ($ip !== '' && str_contains($domain, $ip)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '禁止添加本站IP！');
		}

		// 基础域名必须属于当前节点，避免跨节点绑定别人的售卖域名
		$anyProduct = DomainService::matchByDomain($domain);
		if ($anyProduct !== null) {
			$ownProduct = DomainBinder::productOf($domain);
			if ($ownProduct === null) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, '该域名不属于当前节点');
			}
		}

		foreach (DomainBinder::rows() as $row) {
			if ($row['name'] === $domain) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, '该域名已绑定');
			}
		}
		if (DomainBinder::limitReached()) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '添加失败！域名已达到最大绑定数！');
		}

		$result = DomainBinder::add($domain, $path);
		if (!$result['ok']) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, $result['msg']);
		}
		mnbt_log($this->user(), '域名添加', '添加了域名' . $domain, '添加成功', Db::instance());

		$msg = $result['msg'];
		$dns = $result['dns'];
		if (!$dns['ok'] && $dns['msg'] !== '') {
			$msg .= '，但 DNS 解析记录创建失败：' . $dns['msg'];
		}
		return Response::ok([
			'domain' => $domain,
			'path' => $path,
			'channel' => $dns['channel'],
			'dns_ok' => $dns['ok'],
		], $msg);
	}

	/** POST /v1/user/domains/rename 修改域名前缀 */
	public function rename(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$old = $this->normalizeDomain((string)$request->input('domain', ''));
		$prefix = trim((string)$request->input('prefix', ''));
		$path = (string)$request->input('path', DomainBinder::MAIN_PATH);
		$port = (string)$request->input('port', '80');

		if ($old === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '缺少原域名');
		}
		if ($old === (string)(NodeContext::host()['sqldz'] ?? '')) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '禁止删除主机名称');
		}
		if (!preg_match('/^[0-9a-zA-Z]{1,24}$/', $prefix)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '域名前缀不合法！');
		}

		$dot = strpos($old, '.');
		$zone = $dot === false ? '' : substr($old, $dot + 1);
		$new = strtolower($prefix) . '.' . $zone;
		if ($zone === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '域名格式错误');
		}
		if ($new === $old) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '新前缀与原名相同');
		}

		$target = null;
		foreach (DomainBinder::rows() as $row) {
			if ($row['name'] === $old) {
				$target = $row;
			}
			if ($row['name'] === $new) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, '新域名已存在');
			}
		}
		if ($target === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '未找到该域名');
		}
		if (DomainBinder::limitReached()) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '添加失败！域名已达到最大绑定数！如想继续添加则请删除多余闲置域名！');
		}
		if ($port === '') {
			$port = (string)($target['port'] !== '' ? $target['port'] : '80');
		}
		if ($path === '') {
			$path = (string)($target['path'] !== '' ? $target['path'] : DomainBinder::MAIN_PATH);
		}

		$result = DomainBinder::rename($old, strtolower($prefix), $path, $port);
		if (!$result['ok']) {
			mnbt_log($this->user(), '域名修改', '将域名' . $old . '修改为' . $new, '修改失败', Db::instance());
			return Response::fail(ErrorCode::BUSINESS_REJECTED, $result['msg']);
		}
		mnbt_log($this->user(), '域名修改', '将域名' . $old . '修改为' . $result['new_domain'], '修改成功', Db::instance());
		return Response::ok(['domain' => $result['new_domain'], 'old_domain' => $old], $result['msg']);
	}

	/** DELETE /v1/user/domains 删除域名 */
	public function destroy(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$domain = $this->normalizeDomain((string)$request->input('domain', ''));
		$path = (string)$request->input('path', DomainBinder::MAIN_PATH);
		$port = (string)$request->input('port', '80');

		if ($domain === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '缺少域名');
		}
		if ($domain === (string)(NodeContext::host()['sqldz'] ?? '')) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '禁止删除主机名称');
		}

		$result = DomainBinder::remove($domain, $path, $port);
		$ok = $result['ok'];
		mnbt_log($this->user(), '域名删除', '删除了域名' . $domain, $ok ? '删除成功' : '删除失败', Db::instance());
		return $ok
			? Response::ok(null, $result['msg'])
			: Response::fail(ErrorCode::BUSINESS_REJECTED, $result['msg']);
	}

	/** GET /v1/user/dns/records 我的 DNS 记录 */
	public function dnsIndex(array $params, array $ctx): Response
	{
		$rows = DnsService::recordsByUser($this->user());
		return Response::ok(['count' => count($rows), 'data' => $rows]);
	}

	/** POST /v1/user/dns/records 新增 DNS 记录（仅 DNSPod 通道域名） */
	public function dnsStore(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$domain = strtolower(trim((string)$request->input('domain', '')));
		$name = trim((string)$request->input('name', '@'));
		$type = strtoupper(trim((string)$request->input('type', 'A')));
		$value = trim((string)$request->input('value', ''));
		$ttl = (int)$request->input('ttl', 600);

		if ($domain === '' || $value === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '域名与记录值不能为空');
		}
		if (!in_array($type, ['A', 'AAAA', 'CNAME', 'TXT', 'MX'], true)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '不支持的记录类型');
		}
		if ($name === '') {
			$name = '@';
		}
		if ($name !== '@' && !preg_match('/^[A-Za-z0-9_\-]{1,64}(\.[A-Za-z0-9_\-]{1,64})*$/', $name)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '主机记录格式错误');
		}
		if (strlen($value) > 255) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '记录值过长');
		}
		$ttl = max(1, min(86400, $ttl));

		$product = DomainBinder::productOf($domain);
		if ($product === null || (string)($product['channel'] ?? '') !== DomainService::CHANNEL_DNSPOD) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该域名未启用 DNS API 通道，无法管理解析记录');
		}
		$providerId = (int)($product['provider_id'] ?? 0);
		if ($providerId <= 0) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该域名未关联 DNS 服务商，请联系管理员');
		}
		if (!DomainBinder::ownsUnder($domain)) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '请先绑定该域名下的子域名，再添加解析记录');
		}
		if (DnsService::recordExists($this->user(), $domain, $name, $type, $value)) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '相同记录已存在');
		}

		$r = DnsService::createRecord($this->user(), $providerId, $domain, $name, $type, $value, $ttl, 0);
		if (!$r['ok']) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, $r['msg']);
		}
		mnbt_log($this->user(), 'DNS记录', '添加了 ' . $name . '.' . $domain . ' ' . $type . ' 记录', '添加成功', Db::instance());
		return Response::ok(['id' => $r['id']], $r['msg']);
	}

	/** DELETE /v1/user/dns/records/{id} 删除自己的 DNS 记录 */
	public function dnsDestroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$r = DnsService::deleteRecord($id, $this->user());
		if (!$r['ok']) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, $r['msg']);
		}
		mnbt_log($this->user(), 'DNS记录', '删除了记录 ID' . $id, '删除成功', Db::instance());
		return Response::ok(null, $r['msg']);
	}

	private function normalizeDomain(string $domain): string
	{
		$domain = strtolower(trim($domain));
		$domain = (string)preg_replace('#^https?://#', '', $domain);
		return rtrim($domain, '/');
	}

	private function user(): string
	{
		return (string)(NodeContext::host()['user'] ?? '');
	}
}
