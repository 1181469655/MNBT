<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;

/**
 * Docker 外部 API：账户生命周期（R7：原 api/docker.php 的 cfif / kt / zt / jc / tj / xf / bg / czmm）
 *
 * 状态机约束保持原样：暂停失败不置 paused、恢复仅允许 paused、删除先删容器再删行、
 * 续费按原状态决定是否恢复 active / pruned。
 */
final class AccountActions
{
	public function __construct(private readonly OpenContext $ctx)
	{
	}

	/** gn=cfif 连接验证 */
	public function connection(): void
	{
		$this->ctx->respond(200, '连接验证成功！');
	}

	/** gn=kt 开通 Docker 账户（仅建账号，容器由用户自行创建） */
	public function provision(): void
	{
		$username = $this->ctx->username;
		$password = (string)$this->ctx->field('password', '');
		$dueDate = (string)$this->ctx->field('dqtime', '0');
		$dueDate = $dueDate === '0' ? '0000-00-00' : $dueDate;
		$planId = (int)$this->ctx->field('plan_id', 0);
		$email = (string)$this->ctx->field('email', '');

		if (mb_strlen($username) < 4 || mb_strlen($password) < 6) {
			$this->ctx->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：账号(≥4)或密码(≥6)过短', '开通失败');
			$this->ctx->respond(100, '错误！账号不少于4位，密码不少于6位');
		}
		if (Db::row('SELECT id FROM MN_docker_user WHERE username=? limit 1', [$username])) {
			$this->ctx->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：账号已存在', '开通失败');
			$this->ctx->respond(100, '错误！该 Docker 账号已存在');
		}
		if ($planId > 0) {
			$plan = Db::row('SELECT * FROM MN_docker_plan WHERE id=? limit 1', [$planId]);
			if (!is_array($plan) || ($plan['qk'] ?? '') !== 'true') {
				$this->ctx->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：套餐不可用', '开通失败');
				$this->ctx->respond(100, '错误！指定的套餐不存在或已下架');
			}
		} else {
			$planId = 0;
		}

		$now = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$ok = Db::execute(
			'INSERT INTO MN_docker_user (username,password_hash,email,ssbt,data,datae,qk,plan_id,container_status,created_at)'
				. " VALUES (?,?,?,?,?,?,'active',?, 'none',?)",
			[
				$username,
				docker_auth_password_hash($password),
				$email,
				$this->ctx->nodeId,
				$now,
				$dueDate,
				$planId > 0 ? $planId : null,
				$now,
			]
		);
		if (!$ok) {
			$this->ctx->lifecycle('API开通Docker', '开通 ' . $username . ' 失败：数据库错误', '开通失败');
			$this->ctx->respond(100, '错误！开通失败，请查看后台日志');
		}
		$this->ctx->lifecycle('API开通Docker', '开通 ' . $username . ' 成功（节点 ' . $this->ctx->nodeId . '）', '开通成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.created', [
				'username' => $username,
				'ssbt' => $this->ctx->nodeId,
				'plan_id' => $planId,
			], ['source' => 'api']);
		}
		$this->ctx->respond(200, 'Docker 账户开通成功！');
	}

	/** gn=zt 暂停账户（有容器先停容器，停失败不改状态） */
	public function pause(): void
	{
		$username = $this->ctx->username;
		$user = $this->findUser($username, 'API暂停Docker', '暂停');
		if ($user === null) {
			return;
		}
		if (in_array($user['qk'], ['paused', 'expired'], true)) {
			$this->ctx->respond(200, 'Docker 账户已处于暂停/到期状态，无需重复操作');
		}
		if (!empty($user['container_id']) && !empty($user['service_name'])) {
			$result = $this->ctx->api()->container_stop($user['container_id'], $user['service_name']);
			if (!($result['status'] ?? false)) {
				$msg = (string)($result['msg'] ?? '未知');
				mnbt_log('外部API', 'DockerAPI暂停', 'DockerAPI-' . $this->ctx->nodeId . ' ' . $username . ' 停容器失败：' . $msg, '警告', Db::instance());
				$this->ctx->lifecycle('API暂停Docker', '暂停 ' . $username . ' 失败：停容器失败 ' . $msg, '暂停失败');
				$this->ctx->respond(100, '错误！停止容器失败：' . $msg . '，账户状态未变更');
			}
			Db::execute("UPDATE MN_docker_user SET container_status='stopped' WHERE id=?", [$user['id']]);
		}
		Db::execute("UPDATE MN_docker_user SET qk='paused' WHERE id=?", [$user['id']]);
		$this->ctx->lifecycle('API暂停Docker', '暂停 ' . $username . ' 成功', '暂停成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.paused', $user, ['source' => 'api']);
		}
		$this->ctx->respond(200, 'Docker 账户已暂停');
	}

	/** gn=jc 恢复账户（仅 paused 可恢复；容器停止则自动启动） */
	public function resume(): void
	{
		$username = $this->ctx->username;
		$user = $this->findUser($username, 'API恢复Docker', '恢复');
		if ($user === null) {
			return;
		}
		if ($user['qk'] !== 'paused') {
			$this->ctx->respond(100, '错误！该账户当前状态为 ' . $user['qk'] . '，无法恢复（仅 paused 状态可恢复；expired 请走续费）');
		}
		if ($user['container_status'] === 'stopped' && !empty($user['container_id']) && !empty($user['service_name'])) {
			$result = $this->ctx->api()->container_start($user['container_id'], $user['service_name']);
			if (!($result['status'] ?? false)) {
				$msg = (string)($result['msg'] ?? '未知');
				$this->ctx->lifecycle('API恢复Docker', '恢复 ' . $username . ' 失败：启动容器失败 ' . $msg, '恢复失败');
				$this->ctx->respond(100, '错误！启动容器失败：' . $msg . '，账户未恢复');
			}
			Db::execute("UPDATE MN_docker_user SET qk='active', container_status='running' WHERE id=?", [$user['id']]);
		} else {
			Db::execute("UPDATE MN_docker_user SET qk='active' WHERE id=?", [$user['id']]);
		}
		$this->ctx->lifecycle('API恢复Docker', '恢复 ' . $username . ' 成功', '恢复成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.unpaused', $user, ['source' => 'api']);
		}
		$this->ctx->respond(200, 'Docker 账户已恢复');
	}

	/** gn=tj 删除账户（有容器先删容器，失败不删用户行） */
	public function remove(): void
	{
		$username = $this->ctx->username;
		$user = $this->findUser($username, 'API删除Docker', '删除');
		if ($user === null) {
			return;
		}
		if (!empty($user['service_name'])) {
			$result = $this->ctx->api()->container_del((string)($user['container_id'] ?? ''), $user['service_name']);
			if (!($result['status'] ?? false)) {
				$msg = (string)($result['msg'] ?? '未知');
				$this->ctx->lifecycle('API删除Docker', '删除 ' . $username . ' 失败：删容器失败 ' . $msg, '删除失败');
				$this->ctx->respond(100, '错误！删除容器失败：' . $msg);
			}
		}
		Db::execute('DELETE FROM MN_docker_user WHERE id=? LIMIT 1', [$user['id']]);
		$this->ctx->lifecycle('API删除Docker', '删除 ' . $username . ' 成功', '删除成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.deleted', $user, ['source' => 'api']);
		}
		$this->ctx->respond(200, 'Docker 账户已删除');
	}

	/** gn=xf 续费（按原状态决定是否恢复 active / pruned） */
	public function renew(): void
	{
		$username = $this->ctx->username;
		$setDate = (string)$this->ctx->field('setdate', '');
		if ($setDate === '') {
			$this->ctx->respond(100, '错误！缺少续费日期参数 setdate');
		}
		$newDate = $setDate === '0' ? '0000-00-00' : $setDate;
		$user = $this->findUser($username, 'API续费Docker', '续费');
		if ($user === null) {
			return;
		}

		$oldDate = (string)$user['datae'];
		$sets = ['datae=?'];
		$bindings = [$newDate];
		$message = 'Docker 账户续费成功';
		$notExpired = $newDate === '0000-00-00'
			|| strtotime((string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'))) - strtotime($newDate) < 0;

		if ($user['qk'] === 'expired') {
			if ($notExpired) {
				$sets[] = "qk='active'";
				$sets[] = 'expired_at=NULL';
				$sets[] = 'prune_due=NULL';
				if (!empty($user['container_id']) && !empty($user['service_name'])) {
					$result = $this->ctx->api()->container_start($user['container_id'], $user['service_name']);
					if ($result['status'] ?? false) {
						Db::execute("UPDATE MN_docker_user SET container_status='running' WHERE id=?", [$user['id']]);
					}
				}
			}
		} elseif ($user['qk'] === 'pruned') {
			if ($notExpired) {
				$sets[] = "qk='active'";
				$sets[] = "container_status='none'";
				$sets[] = 'prune_due=NULL';
				$sets[] = 'expired_at=NULL';
				$message = '续费成功，原容器已被清理，请重新创建容器';
			}
		} elseif ($user['qk'] === 'paused') {
			$message = '已续费，账户处于暂停状态，请联系管理员解停';
		}

		$bindings[] = $user['id'];
		Db::execute(
			'UPDATE MN_docker_user SET ' . implode(',', $sets) . ' WHERE id=?',
			$bindings
		);
		$this->ctx->lifecycle('API续费Docker', '续费 ' . $username . ' ' . $oldDate . '=>' . $newDate, '续费成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.renewed', array_merge($user, ['datae' => $newDate]), [
				'source' => 'api',
				'old_date' => $oldDate,
				'new_date' => $newDate,
			]);
		}
		$this->ctx->respond(200, $message);
	}

	/** gn=bg 变更套餐 */
	public function changePlan(): void
	{
		$username = $this->ctx->username;
		$planId = (int)$this->ctx->field('plan_id', 0);
		if ($planId <= 0) {
			$this->ctx->respond(100, '错误！缺少套餐 ID 参数 plan_id');
		}
		$user = $this->findUser($username, 'API变更套餐Docker', '套餐变更', false);
		if ($user === null) {
			return;
		}
		$plan = Db::row('SELECT * FROM MN_docker_plan WHERE id=? LIMIT 1', [$planId]);
		if (!is_array($plan) || ($plan['qk'] ?? '') !== 'true') {
			$this->ctx->lifecycle('API变更套餐Docker', $username . ' 套餐变更失败：套餐不存在或已下架', '变更失败');
			$this->ctx->respond(100, '错误！指定的套餐不存在或已下架');
		}
		$oldPlanId = (int)($user['plan_id'] ?? 0);
		Db::execute('UPDATE MN_docker_user SET plan_id=? WHERE id=?', [$planId, $user['id']]);
		$this->ctx->lifecycle('API变更套餐Docker', $username . ' 套餐变更 ' . ($oldPlanId > 0 ? $oldPlanId : '无') . '=>' . $planId, '变更成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.package_changed', array_merge($user, ['plan_id' => $planId]), [
				'source' => 'api',
				'old_plan_id' => $oldPlanId,
			]);
		}
		$this->ctx->respond(200, '套餐变更成功');
	}

	/** gn=czmm 重置密码 */
	public function resetPassword(): void
	{
		$username = $this->ctx->username;
		$newPassword = (string)$this->ctx->field('password', '');
		if (mb_strlen($newPassword) < 6) {
			$this->ctx->respond(100, '错误！密码不少于6位');
		}
		$user = $this->findUser($username, 'API重置密码Docker', '重置密码', false);
		if ($user === null) {
			return;
		}
		Db::execute('UPDATE MN_docker_user SET password_hash=? WHERE id=?', [docker_auth_password_hash($newPassword), $user['id']]);
		$this->ctx->lifecycle('API重置密码Docker', $username . ' 密码已重置（旧 session 自动失效）', '操作成功');
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('docker.user.password_reset', $user, ['source' => 'api']);
		}
		$this->ctx->respond(200, '密码重置成功');
	}

	/**
	 * 取待操作账户；不存在时按旧文案输出并返回 null。
	 * $lifecycle=false 时使用原实现的"无前缀"日志格式（变更套餐/重置密码）。
	 */
	private function findUser(string $username, string $type, string $action, bool $lifecycle = true): ?array
	{
		$user = Db::row('SELECT * FROM MN_docker_user WHERE username=? LIMIT 1', [$username]);
		if (is_array($user)) {
			return $user;
		}
		if ($lifecycle) {
			$this->ctx->lifecycle($type, $action . ' ' . $username . ' 失败：账号不存在', $action . '失败');
		} else {
			$this->ctx->lifecycle($type, $username . ' ' . $action . '失败：账号不存在', $action . '失败');
		}
		$this->ctx->respond(100, '错误！该 Docker 账号不存在');
		return null;
	}
}
