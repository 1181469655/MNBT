<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端虚拟主机计划任务（R7：原 user/api/crontab.php）
 *
 * 租户隔离保持不变：只列/改 MN_cron_task 中登记为当前主机的任务，目标与类型由服务端从主机数据派生（不接受用户输入），URL 任务仅允许本站点已绑定域名。
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class CrontabController
{
	private const LIMIT = 10; // 每台主机最多任务数

	/** GET /v1/user/site/crontabs 任务列表 */
	public function index(array $params, array $ctx): Response
	{
		$this->boot();
		$rows = crontab_load_owned(Db::instance(), NodeContext::api(), $this->zjId());
		return Response::ok(['rows' => $rows], '获取成功');
	}

	/** POST /v1/user/site/crontabs 新建任务 */
	public function store(array $params, array $ctx): Response
	{
		$this->boot();
		$request = $ctx['request'] ?? Request::current();
		$host = (array)(NodeContext::host() ?? []);
		$api = NodeContext::api();
		$siteName = (string)($host['sqldz'] ?? '');
		$stype = trim((string)$request->input('stype', ''));
		$name = trim((string)$request->input('name', ''));
		if (!in_array($stype, crontab_allowed_stypes(), true)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '不支持的任务类型');
		}
		if ($name === '' || mb_strlen($name) > 50) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '任务名称需为 1~50 个字符');
		}
		$cycle = crontab_normalize_cycle(
			trim((string)$request->input('cycle_type', 'day')),
			(string)$request->input('cycle_value', ''),
			(int)$request->input('cycle_hour', 0),
			(int)$request->input('cycle_minute', 0)
		);
		if (!$cycle) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '执行周期不合法');
		}

		// 目标派生：sName/sBody 只来自用户自己的主机数据，不采信用户输入
		$sname = '';
		$sbody = '';
		if ($stype === 'site' || $stype === 'logs') {
			$sname = $siteName;
			$sbody = $siteName;
		} elseif ($stype === 'database') {
			// 库名以宝塔侧登记为准（MN_zj.hxd=SQLID），取不到时回退数据库账号名
			$list = $api->cronDataList('databases');
			foreach ((array)($list['data'] ?? []) as $db) {
				if (isset($db['id']) && (string)$db['id'] === (string)($host['hxd'] ?? '')) {
					$sname = (string)$db['name'];
					break;
				}
			}
			if ($sname === '') {
				$sname = (string)($host['sqluser'] ?? '');
			}
			$sbody = $sname;
		} else {
			// url：仅允许本站点已绑定域名（防内网 SSRF）
			$url = trim((string)$request->input('sbody', ''));
			if ($url === '' || mb_strlen($url) > 500) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, '请填写要访问的 URL');
			}
			$domainData = $api->get_site_domains((string)($host['btid'] ?? ''));
			$domains = [];
			foreach (($domainData['domains'] ?? []) as $item) {
				$domains[] = $item['name'] ?? '';
			}
			$domains[] = $siteName;
			if (!crontab_validate_own_url($url, $domains)) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, '仅允许访问本站点已绑定的域名（http/https）');
			}
			$sbody = $url;
			$sname = $name;
		}

		// 备份保留份数（仅备份类任务）
		$saveCount = 0;
		if ($stype === 'site' || $stype === 'database') {
			$saveCount = max(1, min(30, (int)$request->input('save_count', 3)));
		}

		$zjId = $this->zjId();
		if ((int)Db::column('SELECT count(*) FROM MN_cron_task WHERE zj_id=?', [$zjId]) >= self::LIMIT) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '每台主机最多 ' . self::LIMIT . ' 个计划任务');
		}

		[$type, $where1, $hour, $minute] = $cycle;
		$payload = [
			'name' => $name,
			'type' => $type,
			'where1' => $where1 !== '' ? $where1 : '0',
			'where_hour' => $hour >= 0 ? strval($hour) : '0',
			'where_minute' => $minute >= 0 ? strval($minute) : '0',
			'sType' => $stype,
			'sName' => $sname,
			'sBody' => $sbody,
		];
		if ($saveCount > 0) {
			$payload['save'] = strval($saveCount);
		}
		$result = $api->cronAdd($payload);
		if (empty($result['status'])) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '添加失败：' . crontab_bt_msg($result));
		}

		// 宝塔任务 id：优先取响应，取不到时按 目标+名称 特征回查
		$btCronId = '';
		if (!empty($result['id'])) {
			$btCronId = strval($result['id']);
		} elseif (!empty($result['data']['id'])) {
			$btCronId = strval($result['data']['id']);
		} else {
			foreach ((array)($api->cronList() ?: []) as $task) {
				if (isset($task['id'], $task['sType'], $task['sBody'], $task['name'])
					&& strval($task['sType']) === $stype
					&& strval($task['sBody']) === $sbody
					&& strval($task['name']) === $name
				) {
					$btCronId = strval($task['id']);
				}
			}
		}
		if ($btCronId === '') {
			return Response::fail(ErrorCode::SERVER_ERROR, '任务已创建但未能登记归属，请在列表刷新后重试或联系管理员');
		}

		Db::execute(
			'INSERT INTO MN_cron_task (zj_id,bt_cron_id,name,stype,sname,sbody,cycle_type,cycle_value,save_count,created_at)'
				. ' VALUES (?,?,?,?,?,?,?,?,?,?)',
			[
				$zjId, $btCronId, $name, $stype, $sname, $sbody, $type,
				crontab_build_cycle_value($type, $where1, $hour, $minute), $saveCount, date('Y-m-d H:i:s'),
			]
		);
		logjl((string)($host['user'] ?? ''), '计划任务', '添加了' . crontab_stype_text($stype) . '计划任务「' . $name . '」', '添加成功', Db::instance());
		return Response::ok(null, '添加成功');
	}

	/** PUT /v1/user/site/crontabs/{id} 编辑任务（仅名称与周期；类型与目标锁定） */
	public function update(array $params, array $ctx): Response
	{
		$this->boot();
		$request = $ctx['request'] ?? Request::current();
		$host = (array)(NodeContext::host() ?? []);
		$row = crontab_find_owned(Db::instance(), $this->zjId(), (int)($params['id'] ?? 0));
		if (!$row) {
			return Response::fail(ErrorCode::NOT_FOUND, '任务不存在');
		}
		$name = trim((string)$request->input('name', ''));
		if ($name === '' || mb_strlen($name) > 50) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '任务名称需为 1~50 个字符');
		}
		$cycle = crontab_normalize_cycle(
			trim((string)$request->input('cycle_type', (string)$row['cycle_type'])),
			(string)$request->input('cycle_value', ''),
			(int)$request->input('cycle_hour', 0),
			(int)$request->input('cycle_minute', 0)
		);
		if (!$cycle) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '执行周期不合法');
		}
		[$type, $where1, $hour, $minute] = $cycle;

		$payload = array_merge(crontab_locked_target($row), [
			'id' => (int)$row['bt_cron_id'],
			'name' => $name,
			'type' => $type,
			'where1' => $where1 !== '' ? $where1 : '0',
			'where_hour' => $hour >= 0 ? strval($hour) : '0',
			'where_minute' => $minute >= 0 ? strval($minute) : '0',
		]);
		$result = NodeContext::api()->cronModify($payload);
		if (empty($result['status'])) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '保存失败：' . crontab_bt_msg($result));
		}
		Db::execute(
			'UPDATE MN_cron_task SET name=?,cycle_type=?,cycle_value=? WHERE id=? AND zj_id=?',
			[$name, $type, crontab_build_cycle_value($type, $where1, $hour, $minute), $row['id'], $this->zjId()]
		);
		logjl((string)($host['user'] ?? ''), '计划任务', '修改了计划任务「' . $name . '」', '修改成功', Db::instance());
		return Response::ok(null, '保存成功');
	}

	/** DELETE /v1/user/site/crontabs/{id} 删除任务 */
	public function destroy(array $params, array $ctx): Response
	{
		$this->boot();
		$host = (array)(NodeContext::host() ?? []);
		$row = crontab_find_owned(Db::instance(), $this->zjId(), (int)($params['id'] ?? 0));
		if (!$row) {
			return Response::fail(ErrorCode::NOT_FOUND, '任务不存在');
		}
		$result = NodeContext::api()->cronDelete($row['bt_cron_id']);
		if (empty($result['status'])) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '删除失败：' . crontab_bt_msg($result));
		}
		Db::execute('DELETE FROM MN_cron_task WHERE id=? AND zj_id=?', [$row['id'], $this->zjId()]);
		logjl((string)($host['user'] ?? ''), '计划任务', '删除了计划任务「' . $row['name'] . '」', '删除成功', Db::instance());
		return Response::ok(null, '删除成功');
	}

	/** POST /v1/user/site/crontabs/{id}/toggle 启用 / 暂停 */
	public function toggle(array $params, array $ctx): Response
	{
		$this->boot();
		$request = $ctx['request'] ?? Request::current();
		$row = crontab_find_owned(Db::instance(), $this->zjId(), (int)($params['id'] ?? 0));
		if (!$row) {
			return Response::fail(ErrorCode::NOT_FOUND, '任务不存在');
		}
		$status = (string)$request->input('status', '') === '1' ? '1' : '0';
		$result = NodeContext::api()->cronStatus($row['bt_cron_id'], $status);
		if (empty($result['status'])) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '操作失败：' . crontab_bt_msg($result));
		}
		return Response::ok(null, '操作成功');
	}

	/** POST /v1/user/site/crontabs/{id}/run 立即执行一次 */
	public function execute(array $params, array $ctx): Response
	{
		$this->boot();
		$host = (array)(NodeContext::host() ?? []);
		$row = crontab_find_owned(Db::instance(), $this->zjId(), (int)($params['id'] ?? 0));
		if (!$row) {
			return Response::fail(ErrorCode::NOT_FOUND, '任务不存在');
		}
		$result = NodeContext::api()->cronExecute($row['bt_cron_id']);
		if (empty($result['status'])) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '执行失败：' . crontab_bt_msg($result));
		}
		logjl((string)($host['user'] ?? ''), '计划任务', '手动执行了计划任务「' . $row['name'] . '」', '执行成功', Db::instance());
		return Response::ok(null, '操作成功');
	}

	/** GET /v1/user/site/crontabs/{id}/logs 执行日志（最多 64KB 尾部） */
	public function logs(array $params, array $ctx): Response
	{
		$this->boot();
		$row = crontab_find_owned(Db::instance(), $this->zjId(), (int)($params['id'] ?? 0));
		if (!$row) {
			return Response::fail(ErrorCode::NOT_FOUND, '任务不存在');
		}
		$result = NodeContext::api()->cronLogs($row['bt_cron_id']);
		if (isset($result['status']) && !$result['status']) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '读取失败：' . crontab_bt_msg($result));
		}
		$log = (string)($result['msg'] ?? '');
		if (mb_strlen($log) > 65536) {
			$log = mb_substr($log, -65536);
		}
		return Response::ok(['name' => $row['name'], 'log' => $log], '获取成功');
	}

	/** 当前主机归属 id（MN_zj.id）；任务过滤与写入都以此为唯一依据 */
	private function zjId(): int
	{
		return (int)(NodeContext::host()['id'] ?? 0);
	}

	/** 加载计划任务能力函数并确保登记表存在（命中动作时才建表） */
	private function boot(): void
	{
		static $done = false;
		if ($done) {
			return;
		}
		require_once dirname(__DIR__, 4) . '/src/Support/Crontab.php';
		crontab_ensure_tables(Db::instance());
		$done = true;
	}
}
