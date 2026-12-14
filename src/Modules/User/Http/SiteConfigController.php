<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点增强配置（R7：原 user/api/other.php）
 *
 * 阶段 1 保留旧响应形状：indexconf 为 {qk:1,code,msg}，防盗链/访问日志走 json_exit。
 */
final class SiteConfigController
{
	/** GET /v1/user/overview 首页概况（空间、PHP 版本、FTP/SQL 连接信息） */
	public function overview(array $params, array $ctx): bool
	{
		$host = (array)(NodeContext::host() ?? []);
		$node = (array)(NodeContext::node() ?? []);
		$conf = (array)($GLOBALS['conf'] ?? []);

		require_once SYSTEM_ROOT . 'bt_api.php';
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

		$this->raw([
			'qk' => 1,
			'code' => '获取成功！',
			'msg' => [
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
			],
		]);
		return true;
	}

	/** GET /v1/user/site/anti-leech 防盗链配置回显 */
	public function hotlink(array $params, array $ctx): bool
	{
		$data = NodeContext::api()->getfdlkg((string)NodeContext::host()['btid'], NodeContext::site()) ?: [];
		$this->raw($data);
		return true;
	}

	/** PUT /v1/user/site/anti-leech 保存防盗链配置 */
	public function saveHotlink(array $params, array $ctx): bool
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
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** POST /v1/user/site/access-log 生成/刷新站点访问日志文件 */
	public function accessLog(array $params, array $ctx): bool
	{
		$data = NodeContext::api()->Getnginx(NodeContext::site()) ?: [];
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** PUT /v1/user/profile/mail 绑定通知邮箱 */
	public function bindMail(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$user = (string)(NodeContext::host()['user'] ?? '');
		$ok = Db::execute('UPDATE `MN_zj` SET `mailuser` = ? WHERE `user` = ?', [(string)$request->input('mail', ''), $user]);
		json_exit($ok ? '绑定成功' : '绑定失败,请联系开发者查询失败原因');
		return true;
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
