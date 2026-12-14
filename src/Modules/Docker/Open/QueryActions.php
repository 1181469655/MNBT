<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;

/**
 * Docker 外部 API：状态查询与容器启停（R7：原 api/docker.php 的 ztcx / sy / start / stop / restart）
 */
final class QueryActions
{
	public function __construct(private readonly OpenContext $ctx)
	{
	}

	/** gn=ztcx 账户与容器状态（顺带同步容器状态到库） */
	public function status(): void
	{
		$username = $this->ctx->username;
		$user = $this->findUser($username);
		$container = null;
		if (!empty($user['service_name'])) {
			$apps = $this->ctx->api()->installed_apps();
			if (is_array($apps)) {
				$service = (string)$user['service_name'];
				foreach ($apps as $app) {
					$name = (string)($app['service_name'] ?? '');
					if ($name !== $service && strpos($name, $service) !== 0) {
						continue;
					}
					$container = [
						'service_name' => $name,
						'appname' => $app['appname'] ?? '',
						'apptitle' => $app['apptitle'] ?? '',
						'appdesc' => $app['appdesc'] ?? '',
						'status' => $app['status'] ?? 'unknown',
						'port' => $app['port'] ?? [],
						'container_id' => $app['container_id'] ?? '',
						'server_ip' => $app['server_ip'] ?? ($this->ctx->node['btip'] ?? ''),
						'host_ip' => $app['host_ip'] ?? '',
						'm_version' => $app['m_version'] ?? '',
						's_version' => $app['s_version'] ?? '',
						'version' => $app['version'] ?? '',
						'appinfo' => $app['appinfo'] ?? [],
					];
					$status = (string)($app['status'] ?? '');
					if (in_array($status, ['running', 'stopped', 'creating'], true) && $user['container_status'] !== $status) {
						Db::execute(
							'UPDATE MN_docker_user SET container_status=?, container_id=? WHERE id=?',
							[$status, $container['container_id'], $user['id']]
						);
					}
					break;
				}
			}
		}

		$this->ctx->respond(200, 'ok', ['data' => [
			'user' => [
				'username' => $user['username'],
				'qk' => $user['qk'],
				'datae' => $user['datae'],
				'plan_id' => $user['plan_id'] ? (int)$user['plan_id'] : null,
				'container_status' => $user['container_status'] ?: 'none',
				'service_name' => $user['service_name'],
				'app_name' => $user['app_name'],
				'disk_usage' => (int)$user['disk_usage'],
				'disk_usage_at' => $user['disk_usage_at'],
			],
			'container' => $container,
			'node' => ['btip' => $this->ctx->node['btip'] ?? '', 'ptl' => $this->ctx->node['ptl'] ?? ''],
		]]);
	}

	/** gn=sy 磁盘用量（运行中的容器会实时刷新） */
	public function usage(): void
	{
		$user = $this->findUser($this->ctx->username);
		$diskMax = 0;
		if (!empty($user['plan_id'])) {
			$plan = Db::row('SELECT disk_max FROM MN_docker_plan WHERE id=? LIMIT 1', [(int)$user['plan_id']]);
			$diskMax = is_array($plan) ? (int)$plan['disk_max'] : 0;
		}
		$diskUsage = (int)$user['disk_usage'];

		if ($user['container_status'] === 'running' && !empty($user['service_name'])) {
			$apps = $this->ctx->api()->installed_apps();
			if (is_array($apps)) {
				$service = (string)$user['service_name'];
				foreach ($apps as $app) {
					$name = (string)($app['service_name'] ?? '');
					if (($name !== $service && strpos($name, $service) !== 0) || empty($app['path'])) {
						continue;
					}
					$size = $this->ctx->api()->get_path_size($app['path']);
					if (isset($size['size'])) {
						$diskUsage = (int)$size['size'];
						Db::execute(
							'UPDATE MN_docker_user SET disk_usage=?, disk_usage_at=? WHERE id=?',
							[$diskUsage, (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')), $user['id']]
						);
					}
					break;
				}
			}
		}

		$this->ctx->respond(200, 'ok', ['data' => [
			'disk_usage' => $diskUsage,
			'disk_max' => $diskMax * 1048576,
			'disk_max_mb' => $diskMax,
			'unit' => 'bytes',
			'quota_reached' => ($diskMax > 0 && $diskUsage >= $diskMax * 1048576),
		]]);
	}

	/** gn=start 启动容器 */
	public function containerStart(): void
	{
		$this->container('start');
	}

	/** gn=stop 停止容器 */
	public function containerStop(): void
	{
		$this->container('stop');
	}

	/** gn=restart 重启容器 */
	public function containerRestart(): void
	{
		$this->container('restart');
	}

	/** 容器启停公共流程（状态映射与旧实现一致） */
	private function container(string $operation): void
	{
		$user = $this->findUser($this->ctx->username);
		if ($user['qk'] !== 'active') {
			$this->ctx->respond(100, '错误！账户状态为 ' . $user['qk'] . '，无法操作容器');
		}
		if (empty($user['container_id']) || empty($user['service_name'])) {
			$this->ctx->respond(100, '错误！该账户尚未创建容器');
		}

		$api = $this->ctx->api();
		$labels = ['start' => '启动', 'stop' => '停止', 'restart' => '重启'];
		$statusMap = ['start' => 'running', 'stop' => 'stopped', 'restart' => 'running'];
		if ($operation === 'start') {
			$result = $api->container_start($user['container_id'], $user['service_name']);
		} elseif ($operation === 'stop') {
			$result = $api->container_stop($user['container_id'], $user['service_name']);
		} else {
			$result = $api->container_restart($user['container_id'], $user['service_name']);
		}

		if ($result['status'] ?? false) {
			Db::execute('UPDATE MN_docker_user SET container_status=? WHERE id=?', [$statusMap[$operation], $user['id']]);
			$this->ctx->lifecycle('DockerAPI容器操作', $labels[$operation] . '容器 ' . $this->ctx->username, '操作成功');
			$this->ctx->respond(200, '容器已' . $labels[$operation]);
		}
		$msg = (string)($result['msg'] ?? '未知');
		$this->ctx->lifecycle('DockerAPI容器操作', $labels[$operation] . '容器 ' . $this->ctx->username . ' 失败：' . $msg, '操作失败');
		$this->ctx->respond(100, '容器' . $labels[$operation] . '失败：' . $msg);
	}

	/** 取待操作账户；不存在时按旧文案输出并终止 */
	private function findUser(string $username): array
	{
		$user = Db::row('SELECT * FROM MN_docker_user WHERE username=? LIMIT 1', [$username]);
		if (is_array($user)) {
			return $user;
		}
		$this->ctx->respond(100, '错误！该 Docker 账号不存在');
		return [];
	}
}
