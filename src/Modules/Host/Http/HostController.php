<?php

namespace MNBT\Modules\Host\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\Host\NodeApi;
use MNBT\Security\CurrentUser;

/**
 * 主机列表与删除（R7：原 admin/api/zj.php 的 listzj / zjsc / zjscxz）
 *
 * 阶段 1 保留旧响应形状：列表为裸 {total, rows}，删除走 json_exit。
 * 添加与修改见 HostProvisionController / HostConfigController。
 */
final class HostController
{
	/** GET /v1/admin/hosts 主机列表（分页、排序、按字段搜索） */
	public function index(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$sorting = strtoupper((string)$request->input('sortOrder', '')) === 'DESC' ? 'DESC' : 'ASC';
		$paixu = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$request->input('sort', 'id'));
		if ($paixu === '') {
			$paixu = 'id';
		}
		$pagesize = (int)$request->input('limit', 20);
		if ($pagesize <= 0) {
			$pagesize = 20;
		}
		$pageu = max(0, ((int)$request->input('page', 1) - 1) * $pagesize);

		$whereRaw = $request->input('where', '');
		$where = is_string($whereRaw) ? json_decode($whereRaw, true) : $whereRaw;
		$whereSql = '';
		$bindings = [];
		if (is_array($where)
			&& ($where['name'] ?? false) != false
			&& ($where['type'] ?? false) != false
			&& ($where['value'] ?? false) != false
		) {
			$type = (string)$where['type'];
			if ($type !== '1' && $type !== '2') {
				$this->json(['code' => 4, 'msg' => '搜索方式错误！只能为模糊或者精确搜索！']);
				return true;
			}
			$field = (string)$where['name'];
			if (!in_array($field, ['ssbt', 'sqldz', 'user'], true)) {
				$this->json(['code' => 4, 'msg' => '错误！不存在的搜索字段！']);
				return true;
			}
			$whereSql = 'AND ' . $field . ($type === '1' ? '=?' : ' LIKE ?');
			$bindings[] = $type === '1' ? (string)$where['value'] : '%' . $where['value'] . '%';
		}

		$total = (int)Db::column('SELECT count(*) from MN_zj WHERE 1 ' . $whereSql, $bindings);
		$rows = Db::all(
			'SELECT * FROM MN_zj WHERE 1 ' . $whereSql
				. ' ORDER BY ' . $paixu . ' ' . $sorting . ' LIMIT ' . $pageu . ',' . $pagesize,
			$bindings
		);
		// pass/sqlpass 库内为 enc1: 密文，列表供管理端查看与编辑回填，输出前解密
		foreach ($rows as &$row) {
			// 先判定是否解不开（密钥丢失或密文被截断），再解密，避免空串被当成"没设置密码"
			$row['pass_unreadable'] = mnbt_secret_is_unreadable((string)($row['pass'] ?? ''));
			$row['sqlpass_unreadable'] = mnbt_secret_is_unreadable((string)($row['sqlpass'] ?? ''));
			$row['pass'] = mnbt_secret_decrypt((string)($row['pass'] ?? ''));
			$row['sqlpass'] = mnbt_secret_decrypt((string)($row['sqlpass'] ?? ''));
		}
		unset($row);

		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** DELETE /v1/admin/hosts/{id} 删除主机（先删宝塔站点，成功后再删本地记录） */
	public function destroy(array $params, array $ctx): bool
	{
		$id = (string)($params['id'] ?? '');
		$host = Db::row('SELECT * FROM MN_zj WHERE id=? limit 1', [$id]);
		if (!is_array($host)) {
			json_exit('删除失败');
		}
		$cert = Db::row('SELECT * FROM MN_bt WHERE btdh=? limit 1', [(string)($host['ssbt'] ?? '')]);
		$api = NodeApi::fromRow(is_array($cert) ? $cert : null);
		$result = $api->delsite($host['btid'] ?? 0, $host['sqldz'] ?? '');
		$status = (string)($result['status'] ?? '');
		$msg = (string)($result['msg'] ?? '');

		if ($status === '1' || $status === 'true' || $msg === '指定站点不存在!') {
			mnbt_log($this->adminName(), '删除主机', '删除ID' . $id . '宝塔成功', '删除成功', Db::instance());
			if (!Db::execute('DELETE FROM MN_zj WHERE id=? limit 1', [$id])) {
				mnbt_log($this->adminName(), '删除主机', '删除ID' . $id . '数据库失败', '删除失败', Db::instance());
				json_exit('删除失败');
			}
			if (function_exists('mnbt_do_action')) {
				mnbt_do_action('host.deleted', $host, ['source' => 'admin']);
			}
			json_exit('删除成功');
		}

		mnbt_log($this->adminName(), '删除主机', '删除ID' . $id . '宝塔失败', '删除失败：' . ($msg !== '' ? $msg : '未知错误'), Db::instance());
		$this->json(['code' => '删除失败！宝塔返回信息：' . $msg]);
		return true;
	}

	/** DELETE /v1/admin/hosts?idsz[]=1&idsz[]=2 批量删除 */
	public function destroyBatch(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$ids = $request->input('idsz', []);
		if (is_string($ids)) {
			$ids = explode(',', $ids);
		}

		$deleted = 0;
		$failed = 0;
		foreach ((array)$ids as $id) {
			$id = trim((string)$id);
			if ($id === '') {
				$failed++;
				continue;
			}
			$host = Db::row('SELECT * FROM MN_zj WHERE id=? limit 1', [$id]);
			if (!is_array($host)) {
				$failed++;
				continue;
			}
			$cert = Db::row('SELECT * FROM MN_bt WHERE btdh=? limit 1', [(string)($host['ssbt'] ?? '')]);
			$api = NodeApi::fromRow(is_array($cert) ? $cert : null);
			$result = $api->delsite($host['btid'] ?? 0, $host['sqldz'] ?? '');
			$status = (string)($result['status'] ?? '');
			if ($status !== '1' && $status !== 'true') {
				$failed++;
				continue;
			}
			mnbt_log($this->adminName(), '删除主机', '删除ID' . $id . '宝塔成功', '删除成功', Db::instance());
			if (Db::execute('DELETE FROM MN_zj WHERE id=? limit 1', [$id])) {
				$deleted++;
			} else {
				$failed++;
			}
		}
		mnbt_log($this->adminName(), '删除主机', '批量删除成功' . $deleted . '失败' . $failed, '删除完成', Db::instance());
		json_exit($deleted, ['codr' => $failed]);
		return true;
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
