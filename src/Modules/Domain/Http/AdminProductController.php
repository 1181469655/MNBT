<?php

namespace MNBT\Modules\Domain\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Domain\DnsService;
use MNBT\Modules\Domain\DomainService;
use MNBT\Security\CurrentUser;

/**
 * 后台域名商品管理（原 domain_shop 插件的 admin/products.php）
 *
 * 商品只描述「哪个节点、哪个基础域名、走哪种开通通道」，不再包含价格与购买者。
 */
final class AdminProductController
{
	/** GET /v1/admin/domain/products 列表 */
	public function index(array $params, array $ctx): Response
	{
		$rows = Db::all(
			'SELECT p.*, pr.name AS provider_name, pr.slug AS provider_slug'
			. ' FROM MN_domain_product p LEFT JOIN MN_dns_provider pr ON pr.id=p.provider_id'
			. ' ORDER BY p.id ASC'
		);
		return Response::ok(['count' => count($rows), 'data' => $rows]);
	}

	/** POST /v1/admin/domain/products 添加 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$data = $this->payload($request);
		if (is_string($data)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, $data);
		}
		if (DomainService::productByUrl($data['url']) !== null) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该域名已存在');
		}
		$now = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$ok = Db::execute(
			'INSERT INTO MN_domain_product (url,btdh,js,qk,channel,provider_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
			[$data['url'], $data['btdh'], $data['js'], $data['qk'], $data['channel'], $data['provider_id'], $now, $now]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '添加失败');
		}
		mnbt_log($this->adminName(), '域名商品', '添加了域名商品 ' . $data['url'], '添加成功', Db::instance());
		return Response::ok(null, '添加成功');
	}

	/** PUT /v1/admin/domain/products/{id} 编辑 */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$current = DomainService::product($id);
		if ($current === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '域名商品不存在');
		}
		$data = $this->payload($request);
		if (is_string($data)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, $data);
		}
		$exists = DomainService::productByUrl($data['url']);
		if ($exists !== null && (int)$exists['id'] !== $id) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该域名已存在');
		}
		$ok = Db::execute(
			'UPDATE MN_domain_product SET url=?,btdh=?,js=?,qk=?,channel=?,provider_id=?,updated_at=? WHERE id=?',
			[
				$data['url'],
				$data['btdh'],
				$data['js'],
				$data['qk'],
				$data['channel'],
				$data['provider_id'],
				(string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')),
				$id,
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '编辑失败');
		}
		mnbt_log($this->adminName(), '域名商品', '编辑了域名商品 ' . $data['url'], '编辑成功', Db::instance());
		return Response::ok(null, '编辑成功');
	}

	/** DELETE /v1/admin/domain/products/{id} 删除 */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$current = DomainService::product($id);
		if ($current === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '域名商品不存在');
		}
		if (!Db::execute('DELETE FROM MN_domain_product WHERE id=? LIMIT 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		mnbt_log($this->adminName(), '域名商品', '删除了域名商品 ' . $current['url'], '删除成功', Db::instance());
		return Response::ok(null, '删除成功');
	}

	/** GET /v1/admin/domain/options 表单下拉（宝塔节点 / 已启用服务商） */
	public function options(array $params, array $ctx): Response
	{
		$providers = [];
		foreach (DnsService::providers(true) as $row) {
			$providers[] = ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'slug' => (string)$row['slug']];
		}
		return Response::ok([
			'nodes' => Db::all('SELECT id,btdh,btip FROM MN_bt ORDER BY id ASC'),
			'providers' => $providers,
		]);
	}

	/**
	 * 表单校验与归一；失败返回错误文案
	 *
	 * @return array<string,mixed>|string
	 */
	private function payload(Request $request)
	{
		$url = strtolower(trim((string)$request->input('url', '')));
		$btdh = trim((string)$request->input('btdh', ''));
		$js = trim((string)$request->input('js', ''));
		$qk = (string)$request->input('qk', 'true') === 'false' ? 'false' : 'true';
		$channel = (string)$request->input('channel', DomainService::CHANNEL_CNAME) === DomainService::CHANNEL_DNSPOD
			? DomainService::CHANNEL_DNSPOD
			: DomainService::CHANNEL_CNAME;
		$providerId = (int)$request->input('provider_id', 0);

		if ($url === '' || $btdh === '') {
			return '域名与宝塔节点不能为空';
		}
		if (strlen($url) > 128 || !preg_match('/^[a-z0-9]([a-z0-9\-.]*[a-z0-9])?$/', $url) || strpos($url, '..') !== false) {
			return '域名格式不合法';
		}
		if (!Db::row('SELECT id FROM MN_bt WHERE btdh=? LIMIT 1', [$btdh])) {
			return '宝塔节点不存在';
		}
		if ($channel === DomainService::CHANNEL_DNSPOD) {
			if ($providerId <= 0) {
				return 'DNSPod 通道必须选择 DNS 服务商';
			}
			$provider = DnsService::provider($providerId);
			if ($provider === null || (string)$provider['qk'] !== 'true') {
				return 'DNS 服务商不存在或未启用';
			}
		} else {
			$providerId = 0;
		}

		return [
			'url' => $url,
			'btdh' => $btdh,
			'js' => $js,
			'qk' => $qk,
			'channel' => $channel,
			'provider_id' => $providerId,
		];
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}
}
