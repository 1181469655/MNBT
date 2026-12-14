<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点 SSL / 强制 HTTPS（R7：原 user/api/ssl.php）
 *
 * 阶段 1 保留旧响应形状：{qk:1|4, code}，前端按 qk 判定成功/失败。
 */
final class SslController
{
	/** GET /v1/user/site/ssl 证书配置回显 */
	public function show(array $params, array $ctx): bool
	{
		$data = NodeContext::api()->getsslpem(NodeContext::site()) ?: [];
		$this->raw([
			'key' => $data['key'] ?? '',
			'csr' => $data['csr'] ?? '',
			'httpTohttps' => $data['httpTohttps'] ?? '',
			'status' => $data['status'] ?? '',
			'cert_data' => $data['cert_data'] ?? '',
			'type' => $data['type'] ?? '',
		]);
		return true;
	}

	/** PUT /v1/user/site/ssl 手动上传 key/pem */
	public function save(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$key = (string)$request->input('key', '');
		$pem = (string)$request->input('pem', '');
		if ($key === '' || $pem === '') {
			$this->qk(4, '错误！禁止留空！');
			return true;
		}
		$host = NodeContext::host();
		$data = NodeContext::api()->setsslpem(NodeContext::site(), $key, $pem) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$this->log((string)($host['user'] ?? ''), 'SSL证书', '手动设置了SSL证书', $ok ? '设置成功' : '设置失败');
		$this->qk($ok ? 1 : 4, (string)($data['msg'] ?? ''));
		return true;
	}

	/** POST /v1/user/site/ssl/apply 申请或续签 Let's Encrypt 证书 */
	public function apply(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$domains = $request->input('list', []);
		$renew = (string)$request->input('type', 'false') === 'true';
		if (empty($domains)) {
			$this->qk(4, '未选择域名！');
			return true;
		}
		$host = NodeContext::host();
		$site = NodeContext::site();
		$api = NodeContext::api();
		if (!$renew) {
			// 申请前确认 SSL 未开启，否则新证书会直接覆盖现有密钥
			$current = $api->getsslpem($site) ?: [];
			if ($current['status'] ?? false) {
				$this->qk(4, '错误！SSL已开启！如需继续申请请先关闭SSL(申请成功后将覆盖现有密钥和证书)！');
				return true;
			}
		}
		$data = $api->sslsq((string)json_encode($domains), (string)($host['btid'] ?? ''), $site, $renew) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$this->log((string)($host['user'] ?? ''), 'SSL证书', ($renew ? '续签' : '申请') . '了SSL证书', $ok ? '操作成功' : '操作失败');
		$this->qk($ok ? 1 : 4, (string)($data['msg'][0] ?? ''));
		return true;
	}

	/** DELETE /v1/user/site/ssl 关闭 SSL */
	public function destroy(array $params, array $ctx): bool
	{
		$host = NodeContext::host();
		$data = NodeContext::api()->closessl(NodeContext::site()) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$this->log((string)($host['user'] ?? ''), 'SSL证书', '关闭了SSL证书', $ok ? '关闭成功' : '关闭失败');
		$this->qk($ok ? 1 : 4, (string)($data['msg'] ?? ''));
		return true;
	}

	/** PUT /v1/user/site/force-https 开启/关闭强制 HTTPS */
	public function forceHttps(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$enabled = (string)$request->input('qk', '');
		$host = NodeContext::host();
		$data = NodeContext::api()->httpsqzf(NodeContext::site(), $enabled) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$this->log(
			(string)($host['user'] ?? ''),
			'HTTPS',
			($enabled === 'true' ? '开启' : '关闭') . '了强制HTTPS',
			$ok ? '操作成功' : '操作失败'
		);
		$this->qk($ok ? 1 : 4, (string)($data['msg'] ?? ''));
		return true;
	}

	private function log(string $user, string $type, string $content, string $status): void
	{
		logjl($user, $type, $content, $status, Db::instance());
	}

	private function qk(int $qk, string $code): void
	{
		$this->raw(['qk' => $qk, 'code' => $code]);
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
