<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Security\CurrentUser;

/**
 * Docker 用户管理（R7：原 admin/api/docker.php 的 docker_user_*）
 *
 * 阶段 1 保留旧响应形状：列表为 {code:0,msg,count,data}，增删改走 json_exit。
 * 账号与节点侧容器命名强绑定，故编辑接口不接受 username。
 */
final class DockerUserController
{
	/** GET /v1/admin/docker/users 用户列表（JOIN 节点名 + 套餐名） */
	public function index(array $params, array $ctx): bool
	{
		$rows = Db::all(
			'SELECT u.*, p.name AS plan_name, n.name AS node_name FROM MN_docker_user u'
			. ' LEFT JOIN MN_docker_plan p ON u.plan_id=p.id'
			. ' LEFT JOIN MN_docker_node n ON u.ssbt=n.id ORDER BY u.id DESC'
		);
		$list = [];
		foreach ($rows as $row) {
			$row['password_hash'] = null;
			$list[] = $row;
		}
		$this->json(['code' => 0, 'msg' => '', 'count' => count($list), 'data' => $list]);
		return true;
	}

	/** POST /v1/admin/docker/users 添加用户 */
	public function store(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$username = trim((string)$request->input('username', ''));
		$password = (string)$request->input('password', '');
		$email = trim((string)$request->input('email', ''));
		$ssbt = (int)$request->input('ssbt', 0);
		$planId = (int)$request->input('plan_id', 0);
		$datae = (string)$request->input('datae', '0000-00-00');
		if ($username === '' || $password === '') {
			json_exit('账号和密码不能为空');
		}
		if ($ssbt <= 0) {
			json_exit('请选择 Docker 节点');
		}
		$node = Db::row('SELECT id,qk FROM MN_docker_node WHERE id=? limit 1', [$ssbt]);
		if (!is_array($node) || ($node['qk'] ?? '') !== 'true') {
			json_exit('所选节点不存在或已停用');
		}
		if (Db::row('SELECT id FROM MN_docker_user WHERE username=? limit 1', [$username])) {
			json_exit('账号已存在');
		}
		require_once SYSTEM_ROOT . 'docker.member.php';
		$now = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$ok = Db::execute(
			'INSERT INTO MN_docker_user (username,password_hash,email,ssbt,data,datae,qk,plan_id,container_status,created_at)'
			. " VALUES (?,?,?,?,?,?, 'active',?, 'none',?)",
			[$username, docker_auth_password_hash($password), $email, $ssbt, $now, $datae, $planId > 0 ? $planId : null, $now]
		);
		if (!$ok) {
			json_exit('添加失败');
		}
		mnbt_log($this->adminName(), 'Docker用户', '添加 Docker 用户 ' . $username, '添加成功', Db::instance());
		json_exit('添加成功');
		return true;
	}

	/** PUT /v1/admin/docker/users/{id} 编辑用户（样式、节点归属、套餐、到期、状态） */
	public function update(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			json_exit('参数错误');
		}
		$ssbt = (int)$request->input('ssbt', 0);
		if ($ssbt <= 0) {
			json_exit('请选择 Docker 节点');
		}
		// qk 枚举白名单（install.sql MN_docker_user.qk：active/expired/paused/pruned）
		$qk = (string)$request->input('qk', 'active');
		if (!in_array($qk, ['active', 'paused', 'expired', 'pruned'], true)) {
			json_exit('状态值非法');
		}
		$planId = (int)$request->input('plan_id', 0);
		$ok = Db::execute(
			'UPDATE MN_docker_user SET email=?,ssbt=?,plan_id=?,datae=?,qk=? WHERE id=?',
			[
				trim((string)$request->input('email', '')),
				$ssbt,
				$planId > 0 ? $planId : null,
				(string)$request->input('datae', '0000-00-00'),
				$qk,
				$id,
			]
		);
		if (!$ok) {
			json_exit('编辑失败');
		}
		mnbt_log($this->adminName(), 'Docker用户', '编辑 Docker 用户 ID' . $id, '编辑成功', Db::instance());
		json_exit('编辑成功');
		return true;
	}

	/** DELETE /v1/admin/docker/users/{id} 删除用户 */
	public function destroy(array $params, array $ctx): bool
	{
		$id = (int)($params['id'] ?? 0);
		$row = Db::row('SELECT * FROM MN_docker_user WHERE id=? limit 1', [$id]);
		if (!is_array($row)) {
			json_exit('用户不存在');
		}
		if (!Db::execute('DELETE FROM MN_docker_user WHERE id=? limit 1', [$id])) {
			json_exit('删除失败');
		}
		mnbt_log($this->adminName(), 'Docker用户', '删除 Docker 用户 ' . ($row['username'] ?? $id), '删除成功', Db::instance());
		json_exit('删除成功');
		return true;
	}

	/** POST /v1/admin/docker/users/{id}/password 重置密码 */
	public function resetPassword(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		$password = (string)$request->input('password', '');
		if ($id <= 0 || $password === '') {
			json_exit('参数错误');
		}
		require_once SYSTEM_ROOT . 'docker.member.php';
		if (!Db::execute('UPDATE MN_docker_user SET password_hash=? WHERE id=?', [docker_auth_password_hash($password), $id])) {
			json_exit('重置失败');
		}
		mnbt_log($this->adminName(), 'Docker用户', '重置 Docker 用户 ID' . $id . ' 密码', '重置成功', Db::instance());
		json_exit('重置成功');
		return true;
	}

	/** POST /v1/admin/docker/users/{id}/pause 暂停 */
	public function pause(array $params, array $ctx): bool
	{
		return $this->setStatus((int)($params['id'] ?? 0), 'paused');
	}

	/** POST /v1/admin/docker/users/{id}/resume 恢复 */
	public function resume(array $params, array $ctx): bool
	{
		return $this->setStatus((int)($params['id'] ?? 0), 'active');
	}

	private function setStatus(int $id, string $status): bool
	{
		if (!Db::execute('UPDATE MN_docker_user SET qk=? WHERE id=?', [$status, $id])) {
			json_exit('操作失败');
		}
		mnbt_log(
			$this->adminName(),
			'Docker用户',
			($status === 'paused' ? '暂停' : '恢复') . ' Docker 用户 ID' . $id,
			'成功',
			Db::instance()
		);
		json_exit('操作成功');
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
