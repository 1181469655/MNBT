<?php

namespace MNBT\Modules\Host\Open;

use MNBT\Database\Db;
use MNBT\Modules\Host\NodeApi;

/**
 * 虚拟主机生命周期业务实现（A1 1.81 契约与后续 /v1/open 共用）。
 * 返回 code/msg 由调用方按各自协议输出。
 */
final class HostProvisionService
{
	private array $node;
	private array $conf;
	private string $date;
	private string $bh;
	private string $source;

	public function __construct(array $node, array $conf, string $date, string $source = 'api')
	{
		$this->node = $node;
		$this->conf = $conf;
		$this->date = $date;
		$this->bh = (string)($node['btdh'] ?? '');
		$this->source = $source === '' ? 'api' : $source;
	}

	/** @return array{code:int,msg:string} */
	public function provision(string $user, array $input, ?array $existing): array
	{
		$pass = (string)($input['password'] ?? '');
		$flowmax = json_encode(['max' => (int)($input['sizemax'] ?? 0), 'dq' => 0, 'statistics' => false]);
		$rawDq = $input['dqtime'] ?? '0';
		$datae = ((string)$rawDq == '0') ? '0000-00-00' : (string)$rawDq;
		$webdx = json_encode(['max' => (int)($input['webdx'] ?? 0), 'dq' => 0]);
		$sqldx = json_encode(['max' => (int)($input['sqldx'] ?? 0), 'dq' => 0]);
		$ymbds = (int)($input['ymbds'] ?? 0);

		if ($existing !== null) {
			$this->log($user, 'API开通主机', '开通' . $user . '失败：主机已存在', '开通失败');
			return $this->result(100, '错误！该主机已经存在，请重新开通！');
		}

		$api = NodeApi::fromRow($this->node);
		$phpVersion = (string)($this->node['mrbts_php'] ?? '');
		if ($phpVersion === '' || $phpVersion === '00') {
			$phpList = $api->btapi_listphp();
			if (is_array($phpList)) {
				$versions = [];
				foreach ($phpList as $v) {
					if (($v['status'] ?? false) && ($v['version'] ?? '') !== '00') {
						$versions[] = (string)$v['version'];
					}
				}
				if ($versions) {
					usort($versions, static fn ($a, $b) => strcmp($b, $a));
					$phpVersion = $versions[0];
					Db::execute('UPDATE MN_bt SET mrbts_php=? WHERE btdh=? LIMIT 1', [$phpVersion, $this->bh]);
				}
			}
		}
		if ($phpVersion === '' || $phpVersion === '00') {
			$this->log($user, 'API开通主机', '开通' . $user . '失败：无法获取节点PHP版本', '开通失败');
			return $this->result(100, '错误！无法获取该节点的 PHP 版本，请先在宝塔面板安装 PHP 或联系管理员设置节点默认 PHP 版本');
		}
		if (mb_strlen($user) < 6 || mb_strlen($pass) < 6) {
			$this->log($user, 'API开通主机', '开通' . $user . '失败：账号或密码过短', '开通失败');
			return $this->result(100, '错误！账号和密码位数均不能小于6位！');
		}
		if (Db::row('SELECT id FROM MN_zj WHERE user=? limit 1', [$user])) {
			$this->log($user, 'API开通主机', '开通' . $user . '失败：账号重复', '开通失败');
			return $this->result(100, '错误！该账号已存在！请更换账号！');
		}

		$last = Db::row('SELECT id FROM MN_zj WHERE 1 order by id desc limit 1');
		$id = (int)(is_array($last) ? ($last['id'] ?? 0) : 0) + 1;
		$suffix = substr(md5($this->date . $user), mt_rand(4, 10), 3);
		$site = 'mnbt.' . $id . mt_rand(1, 999) . $suffix;
		$root = mnbt_node_site_dir($this->node, $this->conf) . '/' . $site;

		$rData = $api->webkt($user, $pass, $site, '主机', 'true', 'true', $phpVersion, $root);
		$cjqk = $rData['siteStatus'] ?? false;
		$siteId = $rData['siteId'] ?? 0;
		if (!($cjqk == '1' || $cjqk == 'true' || $cjqk === true)) {
			$msg = (string)($rData['msg'] ?? '未知错误');
			$this->log($user, 'API开通主机', '开通' . $user . '失败：' . ($rData['msg'] ?? '宝塔创建失败'), '开通失败');
			return $this->result(100, '错误！网站创建失败！宝塔返回信息：' . $msg);
		}
		if (($input['dqtime'] ?? '0') != '0') {
			$rDate = $api->setdqsj($siteId, $datae);
			$de = $rDate['status'] ?? false;
			if (!($de == '1' || $de == 'true' || $de === true)) {
				$this->log($user, 'API开通主机', '开通' . $user . '失败：到期时间设置失败', '开通失败');
				return $this->result(100, '错误！网站创建成功但到期时间设置失败！');
			}
		}

		$ftpId = $api->sjid('ftps', $user);
		$sqlId = $api->sjid('databases', $user);
		$encPass = mnbt_secret_encrypt($pass);
		$sql = 'INSERT INTO `MN_zj` (`id`, `ssbt`, `user`, `pass`, `sqluser`, `sqlpass`, `data`, `datae`, `qk`, `btid`, `sqldz`, `ftpid`, `ymbds`, `hxa`, `hxb`, `hxc`, `hxd`, `llmax`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
		$ok = Db::execute($sql, [$id, $this->bh, $user, $encPass, $user, $encPass, $this->date, $datae, 'true', $siteId, $site, $ftpId, $ymbds, $webdx, $sqldx, '2', $sqlId, $flowmax]);
		if (!$ok) {
			$api->delsite($siteId, $site);
			$this->log($user, 'API开通主机', '开通' . $user . '失败：数据库写入失败', '开通失败');
			return $this->result(100, '错误！网站添加失败(数据写入数据库失败)！请尝试重试或加官Q群询问！');
		}

		$this->log($user, 'API开通主机', '开通' . $user . '成功，站点' . $site, '开通成功');
		$row = Db::row('SELECT * FROM MN_zj WHERE id=? limit 1', [$id]);
		$this->action('host.created', is_array($row) ? $row : ['id' => $id, 'user' => $user, 'ssbt' => $this->bh, 'btid' => $siteId, 'sqldz' => $site], ['source' => $this->source]);
		return $this->result(200, '主机开通成功！');
	}

	public function pause(string $user, array $host): array
	{
		$api = NodeApi::fromRow($this->node);
		$api->siteqt($host['btid'], $host['sqldz'], false);
		$api->setftpzt($host['ftpid'], $host['user'], '0');
		Db::execute('update `MN_zj` set `qk` =? where `user`=?', ['false', $user]);
		$this->action('host.paused', $host, ['source' => $this->source]);
		return $this->result(200, '主机暂停成功！');
	}

	public function renew(string $user, array $input, array $host): array
	{
		$raw = (string)($input['setdate'] ?? '0');
		$newDate = ($raw == '0') ? '0000-00-00' : (string)($input['setdate'] ?? '');
		$oldDate = (string)($host['datae'] ?? '');
		$api = NodeApi::fromRow($this->node);
		$api->setdqsj($host['btid'], $newDate);
		if (strtotime($this->date) - strtotime($newDate) < 0 && $newDate !== '0000-00-00' && !empty($host['qk'])) {
			$api->siteqt($host['btid'], $host['sqldz'], true);
			$api->setftpzt($host['ftpid'], $host['user'], '1');
		}
		if (Db::execute('update `MN_zj` set `datae` =? where `user`=?', [$newDate, $user])) {
			$this->log($user, 'API续费主机', '续费' . $user . ' ' . $oldDate . '=>' . $newDate, '续费成功');
			$row = Db::row('SELECT * FROM MN_zj WHERE user=? limit 1', [$user]);
			$this->action('host.renewed', is_array($row) ? $row : array_merge($host, ['datae' => $newDate]), ['source' => $this->source, 'old_date' => $oldDate, 'new_date' => $newDate]);
			return $this->result(200, '主机续费成功！');
		}
		$this->log($user, 'API续费主机', '续费' . $user . '数据库写入失败', '续费失败');
		return $this->result(100, '主机续费失败，数据库写入失败！');
	}

	public function unpause(string $user, array $host): array
	{
		$api = NodeApi::fromRow($this->node);
		$api->siteqt($host['btid'], $host['sqldz'], true);
		$api->setftpzt($host['ftpid'], $host['user'], '1');
		if (Db::execute('update `MN_zj` set `qk` =? where `user`=?', ['true', $user])) {
			$this->action('host.unpaused', $host, ['source' => $this->source]);
			return $this->result(200, '主机暂停解除成功！');
		}
		return $this->result(100, '主机暂停解除成功！但是写入数据库时出现错误！请站长排查！');
	}

	public function terminate(string $user, array $host): array
	{
		$api = NodeApi::fromRow($this->node);
		$rData = $api->delsite($host['btid'], $host['sqldz']);
		$ok = (bool)($rData['status'] ?? false);
		if (!$ok) {
			$msg = (string)($rData['msg'] ?? '未知错误');
			$this->log($user, 'API删除主机', '删除' . $user . '失败：' . $msg, '删除失败');
			return $this->result(100, '主机删除失败！因为' . $msg);
		}
		if (Db::execute('DELETE FROM MN_zj WHERE user=? limit 1', [$user])) {
			$this->log($user, 'API删除主机', '删除' . $user . '成功', '删除成功');
			Db::execute('DELETE FROM MN_plugin_hosting_asset WHERE host_id=?', [$host['id'] ?? 0]);
			$this->action('host.deleted', $host, ['source' => $this->source]);
			return $this->result(200, '主机删除成功！');
		}
		$this->log($user, 'API删除主机', '删除' . $user . '数据库写入失败', '删除失败');
		return $this->result(100, '主机删除成功，但是写入数据库失败，请站长排查！');
	}

	public function resetPassword(string $user, array $input, array $host): array
	{
		if (!isset($input['password']) || $input['password'] === '') {
			return $this->result(100, '错误！缺少新密码参数 password！');
		}
		$pass = (string)$input['password'];
		$api = NodeApi::fromRow($this->node);
		$api->setftppass($host['ftpid'], $user, $pass);
		if (Db::execute('update `MN_zj` set `pass` =? where `user`=?', [mnbt_secret_encrypt($pass), $user])) {
			return $this->result(200, '主机FTP及控制面板登陆密码重置成功！');
		}
		return $this->result(100, '主机FTP密码重置成功！但是控制面板登陆密码重置失败，因为数据写入数据库失败！请站长排查');
	}

	public function changeQuota(string $user, array $input, array $host): array
	{
		$hxa = json_decode((string)$host['hxa'], true) ?: [];
		$hxb = json_decode((string)$host['hxb'], true) ?: [];
		$llmax = json_decode((string)$host['llmax'], true) ?: [];
		$hxa['max'] = $input['websize'] ?? null;
		$hxb['max'] = $input['sqlsize'] ?? null;
		$llmax['max'] = $input['ll'] ?? null;
		$ok = Db::execute(
			'UPDATE `MN_zj` SET `hxa` = ?, `hxb` = ?, `llmax` = ? WHERE `user` = ?',
			[json_encode($hxa), json_encode($hxb), json_encode($llmax), $user]
		);
		return $ok ? $this->result(200, '主机修改成功') : $this->result(100, '主机修改失败我也不知道什么问题，请联系开发者');
	}

	/** 绑定节点对外的非敏感信息 */
	public function nodeInfo(): array
	{
		return [
			'node' => $this->bh,
			'btip' => (string)($this->node['btip'] ?? ''),
			'ptl' => (string)($this->node['ptl'] ?? 'false'),
			'os' => (int)($this->node['btos'] ?? 1),
		];
	}

	/** 主机状态与配额（H3，只读，不返回密码等敏感字段） */
	public function status(array $host): array
	{
		$web = json_decode((string)($host['hxa'] ?? ''), true);
		$web = is_array($web) ? $web : [];
		$sql = json_decode((string)($host['hxb'] ?? ''), true);
		$sql = is_array($sql) ? $sql : [];
		$flow = json_decode((string)($host['llmax'] ?? ''), true);
		$flow = is_array($flow) ? $flow : [];
		$flowMax = (int)($flow['max'] ?? 0);
		return [
			'user' => [
				'id' => (int)($host['id'] ?? 0),
				'username' => (string)($host['user'] ?? ''),
				'status' => ((string)($host['qk'] ?? '') === 'true') ? 'active' : 'suspended',
				'site_name' => (string)($host['sqldz'] ?? ''),
				'site_id' => (string)($host['btid'] ?? ''),
				'created_at' => (string)($host['data'] ?? ''),
				'expires_at' => (string)($host['datae'] ?? ''),
			],
			'quota' => [
				'websize' => (int)($web['max'] ?? 0),
				'websize_used' => (int)($web['dq'] ?? 0),
				'sqlsize' => (int)($sql['max'] ?? 0),
				'sqlsize_used' => (int)($sql['dq'] ?? 0),
				'll' => $flowMax,
				'll_used' => (int)($flow['dq'] ?? 0),
				'sizemax' => $flowMax,
				'ymbds' => (int)($host['ymbds'] ?? 0),
			],
			'node' => $this->nodeInfo(),
		];
	}

	/** H10 启动站点（仅启停站点进程，不改变 qk 账户状态） */
	public function siteStart(string $user, array $host): array
	{
		return $this->siteToggle($user, $host, true);
	}

	/** H11 停止站点 */
	public function siteStop(string $user, array $host): array
	{
		return $this->siteToggle($user, $host, false);
	}

	/** 脱敏上游/日志文本，避免密钥与敏感键值回显 */
	public function redact(string $text): string
	{
		$text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';
		$secrets = [];
		foreach (['btmy', 'ktmy', 'qmk'] as $field) {
			$raw = (string)($this->node[$field] ?? '');
			if ($raw === '') {
				continue;
			}
			$secrets[] = $raw;
			if (function_exists('mnbt_secret_decrypt')) {
				$plain = mnbt_secret_decrypt($raw);
				if (is_string($plain) && $plain !== '') {
					$secrets[] = $plain;
				}
			}
		}
		foreach (['api', 'mnbt_secret_key'] as $key) {
			$val = $this->conf[$key] ?? null;
			if (is_string($val) && $val !== '') {
				$secrets[] = $val;
			}
		}
		foreach (array_unique($secrets) as $secret) {
			if (strlen($secret) >= 4) {
				$text = str_replace($secret, '***', $text);
			}
		}
		$text = preg_replace('/((?:password|passwd|pwd|secret|token|api[_-]?key|authorization|request_token)["\']?\s*[:=]\s*["\']?)[^\s,;"\'}]+/i', '$1***', $text) ?? $text;
		$text = preg_replace('/\b[0-9a-fA-F]{32,}\b/', '***', $text) ?? $text;
		$text = trim($text);
		if (mb_strlen($text) > 300) {
			$text = mb_substr($text, 0, 300) . '...';
		}
		return $text;
	}

	private function siteToggle(string $user, array $host, bool $start): array
	{
		$api = NodeApi::fromRow($this->node);
		$result = $api->siteqt($host['btid'] ?? 0, $host['sqldz'] ?? '', $start);
		$label = $start ? '启动' : '停止';
		if (!$this->upstreamOk($result)) {
			$msg = $this->redact((string)(is_array($result) ? ($result['msg'] ?? $result['message'] ?? '未知错误') : '未知错误'));
			$this->log($user, 'API站点操作', $label . $user . '失败：' . $msg, '操作失败');
			return $this->result(100, '站点' . $label . '失败：' . $msg);
		}
		$this->log($user, 'API站点操作', $label . $user . '成功', '操作成功');
		$this->action($start ? 'host.started' : 'host.stopped', $host, ['source' => $this->source]);
		return $this->result(200, '站点' . $label . '成功！');
	}

	private function upstreamOk($result): bool
	{
		if (!is_array($result)) {
			return false;
		}
		if (array_key_exists('status', $result)) {
			$status = $result['status'];
			return $status === true || $status === 1 || $status === '1' || $status === 'true';
		}
		if (array_key_exists('code', $result)) {
			return (int)$result['code'] === 0;
		}
		return false;
	}

	/** @return array{code:int,msg:string} */
	private function result(int $code, string $msg): array
	{
		return ['code' => $code, 'msg' => $msg];
	}

	private function log(string $user, string $type, string $content, string $status): void
	{
		mnbt_log($user ?: '外部API', $type, 'API-' . $this->bh . ' ' . $content, $status, Db::instance());
	}

	private function action(string $hook, array $payload, array $context): void
	{
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action($hook, $payload, $context);
		}
	}
}
