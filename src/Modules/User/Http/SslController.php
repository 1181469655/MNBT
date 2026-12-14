<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点 SSL / 强制 HTTPS（R7：原 user/api/ssl.php）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class SslController
{
	/** GET /v1/user/site/ssl 证书配置回显 */
	public function show(array $params, array $ctx): Response
	{
		$data = NodeContext::api()->getsslpem(NodeContext::site()) ?: [];
		return Response::ok([
			'key' => $data['key'] ?? '',
			'csr' => $data['csr'] ?? '',
			'httpTohttps' => $data['httpTohttps'] ?? '',
			'status' => $data['status'] ?? '',
			'cert_data' => $data['cert_data'] ?? '',
			'type' => $data['type'] ?? '',
		]);
	}

	/** PUT /v1/user/site/ssl 手动上传 key/pem */
	public function save(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$key = (string)$request->input('key', '');
		$pem = (string)$request->input('pem', '');
		if ($key === '' || $pem === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '错误！禁止留空！');
		}
		$host = NodeContext::host();
		$data = NodeContext::api()->setsslpem(NodeContext::site(), $key, $pem) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$msg = (string)($data['msg'] ?? '');
		$this->log((string)($host['user'] ?? ''), 'SSL证书', '手动设置了SSL证书', $ok ? '设置成功' : '设置失败');
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '设置失败');
	}

	/** POST /v1/user/site/ssl/apply 申请或续签 Let's Encrypt 证书 */
	public function apply(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$domains = $request->input('list', []);
		$renew = (string)$request->input('type', 'false') === 'true';
		if (empty($domains)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '未选择域名！');
		}
		$host = NodeContext::host();
		$site = NodeContext::site();
		$api = NodeContext::api();
		if (!$renew) {
			// 申请前确认 SSL 未开启，否则新证书会直接覆盖现有密钥
			$current = $api->getsslpem($site) ?: [];
			if ($current['status'] ?? false) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, '错误！SSL已开启！如需继续申请请先关闭SSL(申请成功后将覆盖现有密钥和证书)！');
			}
		}
		$data = $api->sslsq((string)json_encode($domains), (string)($host['btid'] ?? ''), $site, $renew) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$msg = (string)($data['msg'][0] ?? '');
		$this->log((string)($host['user'] ?? ''), 'SSL证书', ($renew ? '续签' : '申请') . '了SSL证书', $ok ? '操作成功' : '操作失败');
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '操作失败');
	}

	/** DELETE /v1/user/site/ssl 关闭 SSL */
	public function destroy(array $params, array $ctx): Response
	{
		$host = NodeContext::host();
		$data = NodeContext::api()->closessl(NodeContext::site()) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$msg = (string)($data['msg'] ?? '');
		$this->log((string)($host['user'] ?? ''), 'SSL证书', '关闭了SSL证书', $ok ? '关闭成功' : '关闭失败');
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '关闭失败');
	}

	/** PUT /v1/user/site/force-https 开启/关闭强制 HTTPS */
	public function forceHttps(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$enabled = (string)$request->input('qk', '');
		$host = NodeContext::host();
		$data = NodeContext::api()->httpsqzf(NodeContext::site(), $enabled) ?: [];
		$ok = (bool)($data['status'] ?? false);
		$msg = (string)($data['msg'] ?? '');
		$this->log(
			(string)($host['user'] ?? ''),
			'HTTPS',
			($enabled === 'true' ? '开启' : '关闭') . '了强制HTTPS',
			$ok ? '操作成功' : '操作失败'
		);
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '操作失败');
	}

	private function log(string $user, string $type, string $content, string $status): void
	{
		logjl($user, $type, $content, $status, Db::instance());
	}
}
