<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;

/**
 * Docker open 业务服务：账户生命周期（D1/D2/D4-D9/D11-D13 共用账户状态机）。
 *
 * 保留旧实现约束：暂停失败不改 qk；恢复仅允许 paused；删除先删容器再删用户行；
 * 续费按 expired/pruned/paused 分支处理；跨节点操作一律 1100 拒绝。
 */
final class DockerAccountService
{
	private DockerOpenContext $context;

	public function __construct(DockerOpenContext $context)
	{
		$this->context = $context;
	}

	/** D1 连接验证 */
	public function verify(): array
	{
		return $this->context->ok('连接验证成功！', [
			'connected' => true,
			'node' => (string)$this->context->nodeId(),
		]);
	}

	/** D2 开通 Docker 账户（仅建账号，容器由用户自行创建） */
	public function provision(string $username, string $password, string $dueDate, int $planId, string $email): array
	{
		if (Db::row('SELECT id FROM MN_docker_user WHERE username=? limit 1', [$username])) {
			$this->context->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：账号已存在', '开通失败');
			return $this->context->fail(ErrorCode::CONFLICT, '该 Docker 账号已存在');
		}
		if ($planId > 0) {
			$plan = Db::row('SELECT * FROM MN_docker_plan WHERE id=? limit 1', [$planId]);
			if (!is_array($plan) || ($plan['qk'] ?? '') !== 'true') {
				$this->context->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：套餐不可用', '开通失败');
				return $this->context->fail(ErrorCode::NOT_FOUND, '指定的套餐不存在或已下架');
			}
		}

		require_once dirname(__DIR__, 4) . '/src/Security/DockerMember.php';
		$now = $this->context->now();
		$ok = Db::execute(
			'INSERT INTO MN_docker_user (username,password_hash,email,ssbt,data,datae,qk,plan_id,container_status,created_at)'
				. " VALUES (?,?,?,?,?,?,'active',?, 'none',?)",
			[
				$username,
				docker_auth_password_hash($password),
				$email,
				$this->context->nodeId(),
				$now,
				$dueDate,
				$planId > 0 ? $planId : null,
				$now,
			]
		);
		if (!$ok) {
			$this->context->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：数据库错误', '开通失败');
			return $this->context->fail(ErrorCode::SERVER_ERROR, '开通失败，请查看后台日志');
		}
		$this->context->lifecycle('API开通Docker', '开通 ' . $username . ' 成功（节点 ' . $this->context->nodeId() . '）', '开通成功');
		$this->context->action('docker.user.created', [
			'username' => $username,
			'ssbt' => $this->context->nodeId(),
			'plan_id' => $planId,
		], ['source' => 'api']);
		return $this->context->ok('Docker 账户开通成功！', ['username' => $username]);
	}

	/** D4 暂停账户（有容器先停容器，停失败不改状态） */
	public function suspend(string $username): array
	{
		[$user, $error] = $this->scopedUser($username, 'API暂停Docker', '暂停');
		if ($error !== null) {
			return $error;
		}
		if (in_array((string)($user['qk'] ?? ''), ['paused', 'expired'], true)) {
			return $this->context->ok('Docker 账户已处于暂停/到期状态，无需重复操作', ['status' => 'paused']);
		}
		if (!empty($user['container_id']) && !empty($user['service_name'])) {
			$result = $this->context->api()->container_stop($user['container_id'], $user['service_name']);
			if (!$this->context->upstreamOk($result)) {
				$msg = $this->context->upstreamMessage($result, '未知错误');
				$this->context->lifecycle('DockerAPI暂停', $username . ' 停容器失败：' . $msg, '警告');
				$this->context->lifecycle('API暂停Docker', '暂停 ' . $username . ' 失败：停容器失败 ' . $msg, '暂停失败');
				return $this->context->fail(ErrorCode::UPSTREAM_ERROR, '停止容器失败：' . $msg . '，账户状态未变更');
			}
			if (!Db::execute("UPDATE MN_docker_user SET container_status='stopped' WHERE id=?", [$user['id']])) {
				return $this->context->fail(ErrorCode::SERVER_ERROR, '更新容器状态失败');
			}
		}
		if (!Db::execute("UPDATE MN_docker_user SET qk='paused' WHERE id=?", [$user['id']])) {
			return $this->context->fail(ErrorCode::SERVER_ERROR, '更新账户状态失败');
		}
		$this->context->lifecycle('API暂停Docker', '暂停 ' . $username . ' 成功', '暂停成功');
		$this->context->action('docker.user.paused', $user, ['source' => 'api']);
		return $this->context->ok('Docker 账户已暂停', ['status' => 'paused']);
	}

	/** D5 恢复账户（仅 paused 可恢复；容器停止则自动启动） */
	public function unsuspend(string $username): array
	{
		[$user, $error] = $this->scopedUser($username, 'API恢复Docker', '恢复');
		if ($error !== null) {
			return $error;
		}
		if (($user['qk'] ?? '') !== 'paused') {
			return $this->context->fail(
				ErrorCode::BUSINESS_REJECTED,
				'该账户当前状态为 ' . (string)$user['qk'] . '，无法恢复（仅 paused 状态可恢复；expired 请走续费）'
			);
		}
		if (($user['container_status'] ?? '') === 'stopped' && !empty($user['container_id']) && !empty($user['service_name'])) {
			$result = $this->context->api()->container_start($user['container_id'], $user['service_name']);
			if (!$this->context->upstreamOk($result)) {
				$msg = $this->context->upstreamMessage($result, '未知错误');
				$this->context->lifecycle('API恢复Docker', '恢复 ' . $username . ' 失败：启动容器失败 ' . $msg, '恢复失败');
				return $this->context->fail(ErrorCode::UPSTREAM_ERROR, '启动容器失败：' . $msg . '，账户未恢复');
			}
			$ok = Db::execute("UPDATE MN_docker_user SET qk='active', container_status='running' WHERE id=?", [$user['id']]);
		} else {
			$ok = Db::execute("UPDATE MN_docker_user SET qk='active' WHERE id=?", [$user['id']]);
		}
		if (!$ok) {
			return $this->context->fail(ErrorCode::SERVER_ERROR, '更新账户状态失败');
		}
		$this->context->lifecycle('API恢复Docker', '恢复 ' . $username . ' 成功', '恢复成功');
		$this->context->action('docker.user.unpaused', $user, ['source' => 'api']);
		return $this->context->ok('Docker 账户已恢复', ['status' => 'active']);
	}

	/** D6 删除账户（有容器先删容器，失败不删用户行） */
	public function remove(string $username): array
	{
		[$user, $error] = $this->scopedUser($username, 'API删除Docker', '删除');
		if ($error !== null) {
			return $error;
		}
		if (!empty($user['service_name'])) {
			$result = $this->context->api()->container_del((string)($user['container_id'] ?? ''), $user['service_name']);
			if (!$this->context->upstreamOk($result)) {
				$msg = $this->context->upstreamMessage($result, '未知错误');
				$this->context->lifecycle('API删除Docker', '删除 ' . $username . ' 失败：删容器失败 ' . $msg, '删除失败');
				return $this->context->fail(ErrorCode::UPSTREAM_ERROR, '删除容器失败：' . $msg);
			}
		}
		if (!Db::execute('DELETE FROM MN_docker_user WHERE id=? LIMIT 1', [$user['id']])) {
			return $this->context->fail(ErrorCode::SERVER_ERROR, '删除账户失败');
		}
		$this->context->lifecycle('API删除Docker', '删除 ' . $username . ' 成功', '删除成功');
		$this->context->action('docker.user.deleted', $user, ['source' => 'api']);
		return $this->context->ok('Docker 账户已删除', ['deleted' => true]);
	}

	/** D7 续费（按原状态决定是否恢复 active / pruned） */
	public function renew(string $username, string $newDate): array
	{
		[$user, $error] = $this->scopedUser($username, 'API续费Docker', '续费');
		if ($error !== null) {
			return $error;
		}
		$oldDate = (string)($user['datae'] ?? '');
		$sets = ['datae=?'];
		$bindings = [$newDate];
		$message = 'Docker 账户续费成功';
		$status = (string)($user['qk'] ?? '');
		$notExpired = $newDate === '0000-00-00'
			|| strtotime($this->context->now()) - strtotime($newDate) < 0;

		if ($status === 'expired') {
			if ($notExpired) {
				$sets[] = "qk='active'";
				$sets[] = 'expired_at=NULL';
				$sets[] = 'prune_due=NULL';
				$status = 'active';
				if (!empty($user['container_id']) && !empty($user['service_name'])) {
					$result = $this->context->api()->container_start($user['container_id'], $user['service_name']);
					if ($this->context->upstreamOk($result)) {
						$sets[] = "container_status='running'";
					}
				}
			}
		} elseif ($status === 'pruned') {
			if ($notExpired) {
				$sets[] = "qk='active'";
				$sets[] = "container_status='none'";
				$sets[] = 'prune_due=NULL';
				$sets[] = 'expired_at=NULL';
				$status = 'active';
				$message = '续费成功，原容器已被清理，请重新创建容器';
			}
		} elseif ($status === 'paused') {
			$message = '已续费，账户处于暂停状态，请联系管理员解停';
		}

		$bindings[] = $user['id'];
		if (!Db::execute('UPDATE MN_docker_user SET ' . implode(',', $sets) . ' WHERE id=?', $bindings)) {
			return $this->context->fail(ErrorCode::SERVER_ERROR, '续费失败，数据库写入失败');
		}
		$this->context->lifecycle('API续费Docker', '续费 ' . $username . ' ' . $oldDate . '=>' . $newDate, '续费成功');
		$this->context->action('docker.user.renewed', array_merge($user, ['datae' => $newDate]), [
			'source' => 'api',
			'old_date' => $oldDate,
			'new_date' => $newDate,
		]);
		return $this->context->ok($message, ['datae' => $newDate, 'status' => $status]);
	}

	/** D8 变更套餐 */
	public function changePlan(string $username, int $planId): array
	{
		[$user, $error] = $this->scopedUser($username, 'API变更套餐Docker', '套餐变更');
		if ($error !== null) {
			return $error;
		}
		$plan = Db::row('SELECT * FROM MN_docker_plan WHERE id=? LIMIT 1', [$planId]);
		if (!is_array($plan) || ($plan['qk'] ?? '') !== 'true') {
			$this->context->lifecycle('API变更套餐Docker', $username . ' 套餐变更失败：套餐不存在或已下架', '变更失败');
			return $this->context->fail(ErrorCode::NOT_FOUND, '指定的套餐不存在或已下架');
		}
		$oldPlanId = (int)($user['plan_id'] ?? 0);
		if (!Db::execute('UPDATE MN_docker_user SET plan_id=? WHERE id=?', [$planId, $user['id']])) {
			return $this->context->fail(ErrorCode::SERVER_ERROR, '套餐变更失败');
		}
		$this->context->lifecycle('API变更套餐Docker', $username . ' 套餐变更 ' . ($oldPlanId > 0 ? $oldPlanId : '无') . '=>' . $planId, '变更成功');
		$this->context->action('docker.user.package_changed', array_merge($user, ['plan_id' => $planId]), [
			'source' => 'api',
			'old_plan_id' => $oldPlanId,
		]);
		return $this->context->ok('套餐变更成功', ['plan_id' => $planId]);
	}

	/** D9 重置密码 */
	public function resetPassword(string $username, string $newPassword): array
	{
		[$user, $error] = $this->scopedUser($username, 'API重置密码Docker', '重置密码');
		if ($error !== null) {
			return $error;
		}
		require_once dirname(__DIR__, 4) . '/src/Security/DockerMember.php';
		$hash = docker_auth_password_hash($newPassword);
		if (!Db::execute('UPDATE MN_docker_user SET password_hash=? WHERE id=?', [$hash, $user['id']])) {
			return $this->context->fail(ErrorCode::SERVER_ERROR, '密码重置失败');
		}
		$this->context->lifecycle('API重置密码Docker', $username . ' 密码已重置（旧 session 自动失效）', '操作成功');
		$this->context->action('docker.user.password_reset', $user, ['source' => 'api']);
		return $this->context->ok('密码重置成功', ['updated' => true]);
	}

	/**
	 * 取当前密钥绑定节点下的账户；不存在 3000，跨节点 1100。
	 *
	 * @return array{0:?array,1:?array}
	 */
	private function scopedUser(string $username, string $type, string $action): array
	{
		$user = Db::row('SELECT * FROM MN_docker_user WHERE username=? LIMIT 1', [$username]);
		if (!is_array($user)) {
			$this->context->lifecycle($type, $action . ' ' . $username . ' 失败：账号不存在', $action . '失败');
			return [null, $this->context->fail(ErrorCode::NOT_FOUND, '该 Docker 账号不存在')];
		}
		if ((int)($user['ssbt'] ?? 0) !== $this->context->nodeId()) {
			return [null, $this->context->fail(ErrorCode::FORBIDDEN, '无权操作其他节点的账号')];
		}
		return [$user, null];
	}
}
