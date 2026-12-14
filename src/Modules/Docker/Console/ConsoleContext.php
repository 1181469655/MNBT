<?php

namespace MNBT\Modules\Docker\Console;

use MNBT\Database\Db;

/**
 * Docker 控制台上下文（R7：原 docker/head.php 的辅助函数 + docker/ajax.php 的响应出口）
 *
 * docker scope 只有一份实现：页面（console.php / proxy.php）与 /v1/docker 路由
 * 都从这里取当前用户、所属节点、套餐与反向代理实例，并共用 {success,code,msg} 响应形状。
 */
final class ConsoleContext
{
	/** 当前 docker_token 用户；未登录返回 null */
	public function user(): ?array
	{
		$this->loadMember();
		$row = docker_auth_current();
		return is_array($row) ? $row : null;
	}

	/** 已登录且账号状态可用；否则直接输出失败响应并终止 */
	public function requireUser(): array
	{
		$user = $this->user();
		if ($user === null) {
			$this->json(401, '请先登录');
			exit;
		}
		$status = (string)($user['qk'] ?? 'active');
		if ($status === 'paused') {
			$this->json(100, '该账户已被暂停，请联系管理员');
			exit;
		}
		if ($status === 'expired' || $status === 'pruned') {
			$this->json(100, '该账户已到期，请联系管理员续费');
			exit;
		}
		if (($user['datae'] ?? '0000-00-00') !== '0000-00-00' && strtotime($this->now()) - strtotime((string)$user['datae']) > 0) {
			$this->json(100, '该账户已到期，请联系管理员续费');
			exit;
		}
		return $user;
	}

	/** 用户所属节点（未启用/不存在返回 null） */
	public function node(array $user): ?array
	{
		$node = Db::row('SELECT * FROM MN_docker_node WHERE id=? limit 1', [(int)($user['ssbt'] ?? 0)]);
		if (!is_array($node) || ($node['qk'] ?? '') !== 'true') {
			return null;
		}
		return $node;
	}

	/** 用户套餐（未绑定套餐返回 null） */
	public function plan(array $user): ?array
	{
		if (empty($user['plan_id'])) {
			return null;
		}
		$plan = Db::row('SELECT * FROM MN_docker_plan WHERE id=? limit 1', [(int)$user['plan_id']]);
		return is_array($plan) ? $plan : null;
	}

	/**
	 * 用户所属节点的 Docker API 实例
	 * @return array{0:object|null,1:array|null} [bt_docker, 节点行]
	 */
	public function userNode(array $user): array
	{
		$node = $this->node($user);
		if ($node === null) {
			return [null, null];
		}
		require_once dirname(__DIR__, 4) . '/MPHX/bt_docker.php';
		return [new \bt_docker($this->nodeUrl($node), $node['btmy']), $node];
	}

	/** 用户所属节点的反向代理 API 实例 */
	public function proxy(array $user): ?object
	{
		$node = $this->node($user);
		if ($node === null) {
			return null;
		}
		require_once dirname(__DIR__, 4) . '/MPHX/bt_proxy.php';
		return new \bt_proxy($this->nodeUrl($node), $node['btmy']);
	}

	/**
	 * 在容器列表中找到属于该用户的那一个
	 * @return array|null
	 */
	public function findContainer(array $user, $containers): ?array
	{
		if (!is_array($containers)) {
			return null;
		}
		// 宝塔 get_list 返回 {container_list: [...], online_cpus, mem_total, gpu}
		// 兼容 data / 直接数组 两种历史结构
		$list = $containers['container_list'] ?? $containers['data'] ?? $containers;
		if (!is_array($list)) {
			return null;
		}
		$sn = (string)($user['service_name'] ?? '');
		$stored = (string)($user['container_id'] ?? '');
		foreach ($list as $c) {
			$name = ltrim((string)($c['name'] ?? ($c['Names'][0] ?? '')), '/');
			// 宝塔字段为 container_id，兼容 id/Id
			$cid = (string)($c['container_id'] ?? $c['id'] ?? $c['Id'] ?? '');
			if ($sn !== '' && $name === $sn) {
				return $c;
			}
			if ($stored !== '' && $cid !== '' && $cid === $stored) {
				return $c;
			}
			// compose 命名匹配：<service_name>-<app>-N 或 <service_name>_<app>_N
			if ($sn !== '' && $name !== '' && strpos($name, $sn) === 0) {
				$next = strlen($name) > strlen($sn) ? $name[strlen($sn)] : '';
				if ($next === '' || $next === '-' || $next === '_') {
					return $c;
				}
			}
		}
		return null;
	}

	/**
	 * 在已安装应用列表中找到属于该用户的那一个
	 * @return array|null|false 应用行；节点成功但无匹配为 null；节点请求失败为 false（调用方不得据此清零数据）
	 */
	public function findInstalledApp(array $user, $apps)
	{
		if (!is_array($apps)) {
			return null;
		}
		// 节点请求失败时 bt_docker::request 返回 ['status'=>false,'msg'=>...]（无 data），
		// 必须与"查询成功但无该应用"区分开，否则会误清零用户容器数据
		if (isset($apps['status']) && $apps['status'] === false) {
			return false;
		}
		$list = $apps['data'] ?? $apps;
		if (!is_array($list)) {
			return null;
		}
		$sn = (string)($user['service_name'] ?? '');
		$stored = (string)($user['container_id'] ?? '');
		foreach ($list as $a) {
			if ($sn !== '' && (string)($a['service_name'] ?? '') === $sn) {
				return $a;
			}
			$cid = (string)($a['container_id'] ?? '');
			if ($stored !== '' && $cid !== '' && $cid === $stored) {
				return $a;
			}
		}
		return null;
	}

	/** 统一 JSON 出口（形状沿用旧 docker/ajax.php：{success,code,msg,...extra}） */
	public function json($code, string $msg = '', array $extra = []): bool
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode(array_merge([
			'success' => ((int)$code === 200),
			'code' => $code,
			'msg' => $msg,
		], $extra), JSON_UNESCAPED_UNICODE);
		return true;
	}

	/** 当前时间（沿用 MPHX/common.php 的 $date，避免同一请求内时间漂移） */
	public function now(): string
	{
		$now = $GLOBALS['date'] ?? null;
		return is_string($now) && $now !== '' ? $now : date('Y-m-d H:i:s');
	}

	/** 节点面板地址（含协议与端口，无尾斜杠） */
	private function nodeUrl(array $node): string
	{
		return (($node['ptl'] ?? 'false') === 'true' ? 'https' : 'http') . '://' . $node['btip'] . ':' . $node['btdk'];
	}

	public function loadMember(): void
	{
		if (!function_exists('docker_auth_current')) {
			require_once dirname(__DIR__, 4) . '/MPHX/docker.member.php';
		}
	}
}
