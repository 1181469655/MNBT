<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点基础操作（R7：原 user/api/site.php 的 phpxg / tjmmfw / scmmfw / xgmrwd /
 * hqjt / setwjt / setyxml / xgpass）
 *
 * 阶段 1 保留旧响应形状：{"code":"..."} / 文本 / json_exit。
 */
final class SiteController
{
	/** PUT /v1/user/site/php 切换 PHP 版本 */
	public function php(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$version = (string)$request->input('php', '');
		require_once SYSTEM_ROOT . 'bt_api.php';
		$data = $this->apiSet()->btapi_setphp(NodeContext::site(), $version) ?: [];
		$ok = isset($data['status']) && ($data['status'] === true || $data['status'] === 'true');
		logjl(
			$this->user(),
			'PHP版本',
			'修改PHP版本为' . $version,
			$ok ? '修改成功' : '修改失败：' . ($data['msg'] ?? '未知错误'),
			Db::instance()
		);
		if ($ok) {
			$this->raw(['code' => '修改成功', 'phpversion' => $version]);
		} else {
			$this->raw(['code' => '修改失败：' . ($data['msg'] ?? '未知错误')]);
		}
		return true;
	}

	/** POST /v1/user/site/password-protection 添加密码访问目录 */
	public function addPasswordDir(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = (string)$request->input('mbml', '');
		if (substr($dir, 0, 1) !== '/') {
			NodeContext::message('目录格式错误！');
		}
		$data = NodeContext::api()->GetLogst(
			$this->btid(),
			(string)$request->input('name', ''),
			$dir,
			(string)$request->input('user', ''),
			(string)$request->input('pass', '')
		) ?: [];
		logjl($this->user(), '密码访问', '添加了密码访问目录' . $dir, '添加成功', Db::instance());
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** DELETE /v1/user/site/password-protection 删除密码访问目录 */
	public function deletePasswordDir(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$name = (string)$request->input('mb', '');
		$data = NodeContext::api()->GetLogsr($this->btid(), $name) ?: [];
		logjl($this->user(), '密码访问', '删除了密码访问目录' . $name, '删除成功', Db::instance());
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** PUT /v1/user/site/default-doc 修改默认文档 */
	public function defaultDoc(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$index = (string)$request->input('ml', '');
		$data = NodeContext::api()->GetLogsea($this->btid(), $index) ?: [];
		logjl($this->user(), '默认文档', '修改默认文档为' . $index, '修改成功', Db::instance());
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** GET /v1/user/site/rewrite?xz=规则名 读取伪静态规则内容（xz=0.当前 读本站点） */
	public function rewrite(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$name = (string)$request->input('xz', '0.当前');
		$relative = $name !== '0.当前' ? 'rewrite/nginx/' . $name : 'vhost/rewrite/' . NodeContext::site();
		$node = (array)(NodeContext::node() ?? []);
		$base = (string)($node['btos'] ?? '') === '1' ? '/www/server/panel/' : 'D:/BtSoft/panel/';
		$data = NodeContext::api()->GetLogswt($base . $relative . '.conf') ?: [];
		$this->rawText((string)($data['data'] ?? ''));
		return true;
	}

	/** PUT /v1/user/site/rewrite 写入伪静态规则 */
	public function saveRewrite(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$content = (string)$request->input('wb', '');
		require_once SYSTEM_ROOT . 'bt_api.php';
		if ($this->isWindowsNode()) {
			$data = $this->winApi()->setwjt([NodeContext::site(), $content]) ?: [];
		} else {
			$data = NodeContext::api()->setwjt(['', '/www/server/panel/vhost/rewrite/' . NodeContext::site() . '.conf']) ?: [];
		}
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** PUT /v1/user/site/run-path 设置运行目录 */
	public function runPath(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = (string)$request->input('wb', '');
		if (substr($dir, 0, 1) !== '/') {
			NodeContext::message('目录格式错误！');
		}
		$data = NodeContext::api()->setyxml([$this->btid(), $dir, NodeContext::osPrefix() . NodeContext::site()]) ?: [];
		logjl($this->user(), '运行目录', '设置运行目录为' . $dir, '设置成功', Db::instance());
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** PUT /v1/user/profile/passwords 修改 FTP / 数据库密码（都为空或过短直接拒绝） */
	public function passwords(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$ftpPass = (string)$request->input('ftp', '');
		$sqlPass = (string)$request->input('sql', '');
		if ((mb_strlen($ftpPass) < 6 && mb_strlen($ftpPass) != 0) || (mb_strlen($sqlPass) < 6 && mb_strlen($sqlPass) != 0)) {
			NodeContext::message('错误！FTP密码和数据库密码都不能小于6位！');
		}
		if ($ftpPass === '' && $sqlPass === '') {
			NodeContext::message('错误！FTP密码和SQL密码不能全为空！');
		}
		$host = (array)(NodeContext::host() ?? []);
		$api = NodeContext::api();
		if ($ftpPass === '') {
			$ftpPass = (string)($host['pass'] ?? '');
		} else {
			$api->GetLogsftp((string)($host['ftpid'] ?? ''), (string)($host['user'] ?? ''), $ftpPass);
		}
		if ($sqlPass === '') {
			$sqlPass = (string)($host['sqlpass'] ?? '');
		} else {
			$api->GetLogsworld((string)($host['hxd'] ?? ''), (string)($host['sqluser'] ?? ''), $sqlPass);
		}
		logjl($this->user(), '密码修改', '修改了FTP和数据库密码', '修改成功', Db::instance());
		$ok = Db::execute(
			'update `MN_zj` set `sqlpass` =?, `pass` =? where `user`=?',
			[mnbt_secret_encrypt($sqlPass), mnbt_secret_encrypt($ftpPass), $this->user()]
		);
		json_exit($ok ? '修改成功' : '修改失败');
		return true;
	}

	/** 宝塔内站点 id（MN_zj.btid） */
	private function btid(): string
	{
		return (string)(NodeContext::host()['btid'] ?? '');
	}

	private function user(): string
	{
		return (string)(NodeContext::host()['user'] ?? '');
	}

	private function isWindowsNode(): bool
	{
		return (string)(NodeContext::node()['btos'] ?? '') === '1';
	}

	private function apiSet(): object
	{
		require_once SYSTEM_ROOT . 'bt_api.php';
		return new \bt_api_set($this->panelUrl(), (string)(NodeContext::node()['btmy'] ?? ''));
	}

	private function winApi(): object
	{
		require_once SYSTEM_ROOT . 'bt_api.php';
		return new \win_bt_api($this->panelUrl(), (string)(NodeContext::node()['btmy'] ?? ''));
	}

	private function panelUrl(): string
	{
		$node = (array)(NodeContext::node() ?? []);
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return $protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? '');
	}

	private function raw(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}

	private function rawText(string $text): void
	{
		if (!headers_sent()) {
			header('Content-Type: text/html; charset=UTF-8');
		}
		echo $text;
	}
}
