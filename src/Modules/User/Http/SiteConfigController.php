<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点增强配置（R7：原 user/api/other.php）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class SiteConfigController
{
	/** GET /v1/user/overview 首页概况（空间、PHP 版本、FTP/SQL 连接信息） */
	public function overview(array $params, array $ctx): Response
	{
		$host = (array)(NodeContext::host() ?? []);
		$node = (array)(NodeContext::node() ?? []);
		$conf = (array)($GLOBALS['conf'] ?? []);

		require_once dirname(__DIR__, 4) . '/src/Support/BtApi.php';
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		$api = new \bt_api_set(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			(string)($node['btmy'] ?? '')
		);

		$phpList = $api->btapi_listphp();
		if (is_array($phpList)) {
			unset($phpList[0], $phpList[1]);
		} else {
			$phpList = [];
		}
		$phpNow = $api->btapi_phpnowz((string)($host['sqldz'] ?? ''));
		$siteMsg = $api->sitemsg((string)($host['sqldz'] ?? ''));
		$site = $siteMsg['msg'] ?? [];
		$ftpHost = $node['ftpdz'] ?? false;

		return Response::ok([
			'qk' => is_array($site) ? ($site['status'] ?? null) : null,
			'gg' => $conf['gg'] ?? '',
			'type' => '2',
			'web' => json_decode((string)($host['hxa'] ?? ''), true) ?: [],
			'sql' => json_decode((string)($host['hxb'] ?? ''), true) ?: [],
			'lls' => json_decode((string)($host['llmax'] ?? ''), true) ?: [],
			'config' => [
				'url' => $host['ymbds'] ?? '',
				'ftp' => [
					'host' => $ftpHost == false ? ($node['btip'] ?? '') : $ftpHost,
					'user' => $host['user'] ?? '',
					'pass' => mnbt_secret_decrypt((string)($host['pass'] ?? '')),
				],
				'sql' => [
					'user' => $host['sqluser'] ?? '',
					'pass' => mnbt_secret_decrypt((string)($host['sqlpass'] ?? '')),
				],
			],
			'php' => ['dq' => $phpNow['phpversion'] ?? '', 'list' => $phpList],
		], '获取成功！');
	}

	/** GET /v1/user/site/anti-leech 防盗链配置回显 */
	public function hotlink(array $params, array $ctx): Response
	{
		$data = NodeContext::api()->getfdlkg((string)NodeContext::host()['btid'], NodeContext::site()) ?: [];
		return Response::ok($data);
	}

	/** PUT /v1/user/site/anti-leech 保存防盗链配置 */
	public function saveHotlink(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$data = NodeContext::api()->Setfdlkg(
			(string)NodeContext::host()['btid'],
			NodeContext::site(),
			(string)$request->input('fix', ''),
			(string)$request->input('domains', ''),
			(string)$request->input('status', ''),
			(string)$request->input('return_rule', ''),
			(string)$request->input('http_status', '')
		) ?: [];
		return $this->nodeResult($data);
	}

	/** POST /v1/user/site/access-log 生成/刷新站点访问日志文件 */
	public function accessLog(array $params, array $ctx): Response
	{
		$data = NodeContext::api()->Getnginx(NodeContext::site()) ?: [];
		return $this->nodeResult($data);
	}

	/** PUT /v1/user/profile/mail 绑定通知邮箱 */
	public function bindMail(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$user = (string)(NodeContext::host()['user'] ?? '');
		$ok = Db::execute('UPDATE `MN_zj` SET `mailuser` = ? WHERE `user` = ?', [(string)$request->input('mail', ''), $user]);
		if ($ok) {
			return Response::ok(null, '绑定成功');
		}
		return Response::fail(ErrorCode::SERVER_ERROR, '绑定失败,请联系开发者查询失败原因');
	}

	/**
	 * 宝塔返回统一转为包络：缺 status 视为成功，status 非真视为上游失败。
	 *
	 * @param array<string,mixed> $data
	 */
	private function nodeResult(array $data): Response
	{
		$msg = (string)($data['msg'] ?? '');
		$ok = !array_key_exists('status', $data)
			|| in_array($data['status'], [true, 'true', 1, '1'], true);
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '操作失败');
	}
}
