<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;

/**
 * Docker open 业务服务：状态查询、磁盘用量与容器启停（D3/D10-D13）。
 */
final class DockerQueryService
{
	private DockerOpenContext $context;

	public function __construct(DockerOpenContext $context)
	{
		$this->context = $context;
	}

	/** D3 账户与容器状态（顺带同步容器状态到库） */
	public function status(string $username): array
	{
		[$user, $error] = $this->scopedUser($username, 'API查询Docker', '查询');
		if ($error !== null) {
			return $error;
		}
		$container = null;
		if (!empty($user['service_name'])) {
			[$apps, $upstreamError] = $this->installedApps();
			if ($upstreamError !== null) {
				$this->context->lifecycle('API查询Docker', '查询 ' . $username . ' 失败：' . $upstreamError, '查询失败');
				return $this->context->fail(ErrorCode::UPSTREAM_ERROR, '查询容器状态失败：' . $upstreamError);
			}
			$service = (string)$user['service_name'];
			foreach ($apps as $app) {
				if (!is_array($app)) {
					continue;
				}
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
					'container_id' => substr((string)($app['container_id'] ?? ''), 0, 64),
					'server_ip' => $app['server_ip'] ?? ($this->context->node()['btip'] ?? ''),
					'host_ip' => $app['host_ip'] ?? '',
					'm_version' => $app['m_version'] ?? '',
					's_version' => $app['s_version'] ?? '',
					'version' => $app['version'] ?? '',
					'appinfo' => $app['appinfo'] ?? [],
				];
				$status = (string)($app['status'] ?? '');
				if (in_array($status, ['running', 'stopped', 'creating'], true) && (string)$user['container_status'] !== $status) {
					Db::execute(
						'UPDATE MN_docker_user SET container_status=?, container_id=? WHERE id=?',
						[$status, $container['container_id'], $user['id']]
					);
					$user['container_status'] = $status;
					$user['container_id'] = $container['container_id'];
				}
				break;
			}
		}

		return $this->context->ok('ok', [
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
			'node' => [
				'btip' => $this->context->node()['btip'] ?? '',
				'ptl' => $this->context->node()['ptl'] ?? '',
			],
		]);
	}

	/** D10 磁盘用量（运行中的容器会实时刷新） */
	public function usage(string $username): array
	{
		[$user, $error] = $this->scopedUser($username, 'API查询Docker用量', '用量查询');
		if ($error !== null) {
			return $error;
		}
		$diskMax = 0;
		if (!empty($user['plan_id'])) {
			$plan = Db::row('SELECT disk_max FROM MN_docker_plan WHERE id=? LIMIT 1', [(int)$user['plan_id']]);
			$diskMax = is_array($plan) ? (int)$plan['disk_max'] : 0;
		}
		$diskUsage = (int)$user['disk_usage'];

		if (($user['container_status'] ?? '') === 'running' && !empty($user['service_name'])) {
			[$apps, $upstreamError] = $this->installedApps();
			if ($upstreamError !== null) {
				return $this->context->fail(ErrorCode::UPSTREAM_ERROR, '查询磁盘用量失败：' . $upstreamError);
			}
			$service = (string)$user['service_name'];
			foreach ($apps as $app) {
				if (!is_array($app)) {
					continue;
				}
				$name = (string)($app['service_name'] ?? '');
				if (($name !== $service && strpos($name, $service) !== 0) || empty($app['path'])) {
					continue;
				}
				$size = $this->context->api()->get_path_size($app['path']);
				if (is_array($size) && isset($size['status']) && !$this->context->upstreamOk($size)) {
					return $this->context->fail(
						ErrorCode::UPSTREAM_ERROR,
						'查询磁盘用量失败：' . $this->context->upstreamMessage($size, '未知错误')
					);
				}
				if (is_array($size) && isset($size['size'])) {
					$diskUsage = (int)$size['size'];
					Db::execute(
						'UPDATE MN_docker_user SET disk_usage=?, disk_usage_at=? WHERE id=?',
						[$diskUsage, $this->context->now(), $user['id']]
					);
				}
				break;
			}
		}

		return $this->context->ok('ok', [
			'disk_usage' => $diskUsage,
			'disk_max' => $diskMax * 1048576,
			'disk_max_mb' => $diskMax,
			'unit' => 'bytes',
			'quota_reached' => ($diskMax > 0 && $diskUsage >= $diskMax * 1048576),
		]);
	}

	/** D11 启动容器 */
	public function containerStart(string $username): array
	{
		return $this->container($username, 'start');
	}

	/** D12 停止容器 */
	public function containerStop(string $username): array
	{
		return $this->container($username, 'stop');
	}

	/** D13 重启容器 */
	public function containerRestart(string $username): array
	{
		return $this->container($username, 'restart');
	}

	/** 容器启停公共流程（状态映射与旧实现一致） */
	private function container(string $username, string $operation): array
	{
		[$user, $error] = $this->scopedUser($username, 'API容器操作Docker', '容器操作');
		if ($error !== null) {
			return $error;
		}
		if (($user['qk'] ?? '') !== 'active') {
			return $this->context->fail(
				ErrorCode::BUSINESS_REJECTED,
				'错误！账户状态为 ' . (string)$user['qk'] . '，无法操作容器'
			);
		}
		if (empty($user['container_id']) || empty($user['service_name'])) {
			return $this->context->fail(ErrorCode::BUSINESS_REJECTED, '错误！该账户尚未创建容器');
		}

		$api = $this->context->api();
		$labels = ['start' => '启动', 'stop' => '停止', 'restart' => '重启'];
		$statusMap = ['start' => 'running', 'stop' => 'stopped', 'restart' => 'running'];
		if ($operation === 'start') {
			$result = $api->container_start($user['container_id'], $user['service_name']);
		} elseif ($operation === 'stop') {
			$result = $api->container_stop($user['container_id'], $user['service_name']);
		} else {
			$result = $api->container_restart($user['container_id'], $user['service_name']);
		}

		if ($this->context->upstreamOk($result)) {
			$status = $statusMap[$operation];
			if (!Db::execute('UPDATE MN_docker_user SET container_status=? WHERE id=?', [$status, $user['id']])) {
				return $this->context->fail(ErrorCode::SERVER_ERROR, '更新容器状态失败');
			}
			$this->context->lifecycle('DockerAPI容器操作', $labels[$operation] . '容器 ' . $username, '操作成功');
			return $this->context->ok('容器已' . $labels[$operation], ['container_status' => $status]);
		}
		$msg = $this->context->upstreamMessage($result, '未知错误');
		$this->context->lifecycle('DockerAPI容器操作', $labels[$operation] . '容器 ' . $username . ' 失败：' . $msg, '操作失败');
		return $this->context->fail(ErrorCode::UPSTREAM_ERROR, '容器' . $labels[$operation] . '失败：' . $msg);
	}

	/**
	 * 拉取节点已安装应用列表；失败返回 [null, 脱敏错误信息]。
	 *
	 * @return array{0:?array,1:?string}
	 */
	private function installedApps(): array
	{
		$apps = $this->context->api()->installed_apps();
		if (!is_array($apps)) {
			return [null, $this->context->sanitize('响应解析失败', '节点返回异常')];
		}
		if (array_key_exists('status', $apps) && !$this->context->upstreamOk($apps)) {
			return [null, $this->context->upstreamMessage($apps, '未知错误')];
		}
		if (array_key_exists('code', $apps) && !$this->context->upstreamOk($apps)) {
			return [null, $this->context->upstreamMessage($apps, '未知错误')];
		}
		if (isset($apps['data']) && is_array($apps['data'])) {
			return [$apps['data'], null];
		}
		return [$apps, null];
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
