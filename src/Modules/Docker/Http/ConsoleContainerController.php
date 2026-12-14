<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Response;
use MNBT\Modules\Docker\Console\ConsoleContext;

/**
 * Docker 控制台容器（R7：原 docker/ajax.php 的 my_container / container_* / container_ports）
 *
 * 单容器模型：一个账户仅允许一个容器，归属按 service_name / container_id 匹配。
 * 磁盘用量采集、超限自动停机、启动前配额复查的行为与旧接口一致。
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class ConsoleContainerController
{
	private ConsoleContext $context;

	public function __construct()
	{
		$this->context = new ConsoleContext();
	}

	/** GET /v1/docker/container 我的容器 + 用户 + 套餐 + 节点信息 */
	public function show(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		[$bt, $nodeInfo] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		// 宝塔 get_list 的 ports 字段恒为空数组，端口/IP/参数信息实际来自 get_installed_apps
		$res = $bt->installed_apps();
		$container = $this->context->findInstalledApp($me, $res);
		if ($container === false) {
			// 节点查询失败：不清零、不改库，保留用户原数据，直接返回错误
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '节点暂时不可用，请稍后刷新');
		}
		if ($container) {
			$status = strtolower((string)($container['status'] ?? ''));
			$mapped = 'running';
			if (strpos($status, 'exit') !== false || strpos($status, 'stop') !== false) {
				$mapped = 'stopped';
			} elseif (strpos($status, 'creat') !== false) {
				$mapped = 'creating';
			} elseif (strpos($status, 'run') !== false) {
				$mapped = 'running';
			}
			$cid = substr((string)($container['container_id'] ?? ''), 0, 64);
			if ((string)$me['container_id'] !== $cid || (string)$me['container_status'] !== $mapped) {
				Db::execute('UPDATE MN_docker_user SET container_id=?, container_status=? WHERE id=?', [$cid, $mapped, (int)$me['id']]);
				// 同步到 $me，确保返回给前端的是最新状态（否则前端会一直看到 creating）
				$me['container_id'] = $cid;
				$me['container_status'] = $mapped;
			}
			// 磁盘用量采集：从容器安装路径获取磁盘占用大小
			$containerPath = (string)($container['path'] ?? '');
			if ($containerPath !== '') {
				$sizeResult = $bt->get_path_size($containerPath);
				$diskSize = is_array($sizeResult) ? (int)($sizeResult['size'] ?? 0) : 0;
				if ($diskSize > 0) {
					Db::execute('UPDATE MN_docker_user SET disk_usage=?, disk_usage_at=? WHERE id=?', [$diskSize, $this->context->now(), (int)$me['id']]);
					$me['disk_usage'] = $diskSize;
					$me['disk_usage_at'] = $this->context->now();
				}
				// 磁盘超限自动停机：超过配额且容器正在运行
				$plan = $this->context->plan($me);
				$diskMax = $plan ? (int)$plan['disk_max'] : 0;
				if ($diskMax > 0 && $diskSize > $diskMax * 1048576 && $mapped === 'running') {
					$cid = (string)($container['container_id'] ?? '');
					$cname = ltrim((string)($container['name'] ?? ($container['Names'][0] ?? '')), '/');
					if ($cid !== '') {
						$bt->container_stop($cid, $cname);
						Db::execute("UPDATE MN_docker_user SET container_status='stopped' WHERE id=?", [(int)$me['id']]);
						$me['container_status'] = 'stopped';
						mnbt_log(
							(string)$me['username'],
							'Docker容器',
							'磁盘超限自动停机：用量 ' . round($diskSize / 1048576, 1) . 'MB / 配额 ' . $diskMax . 'MB',
							'已停机',
							Db::instance()
						);
					}
				}
			}
		} elseif ((string)$me['container_status'] === 'running' || (string)$me['container_status'] === 'stopped') {
			// 应用列表中找不到，可能已被删除
			Db::execute("UPDATE MN_docker_user SET container_id=NULL, container_status='none', service_name=NULL, disk_usage=0, disk_usage_at=NULL WHERE id=?", [(int)$me['id']]);
			$me['container_id'] = null;
			$me['container_status'] = 'none';
			$me['service_name'] = null;
			$me['disk_usage'] = 0;
			$me['disk_usage_at'] = null;
			$container = null;
		}
		// 优先用 server_ip（节点外网 IP），否则回退到 host_ip / MN_docker_node.btip
		$containerIp = (string)($container['server_ip'] ?? ($container['host_ip'] ?? ''));
		return Response::ok([
			'container' => $container,
			'me' => array_merge($me, ['password_hash' => null]),
			'plan' => $this->context->plan($me),
			'node' => [
				'btip' => $containerIp !== '' ? $containerIp : ($nodeInfo['btip'] ?? ''),
				'ptl' => $nodeInfo['ptl'] ?? 'false',
			],
		]);
	}

	/** POST /v1/docker/container/start 启动 */
	public function start(array $params, array $ctx): Response
	{
		return $this->run('container_start');
	}

	/** POST /v1/docker/container/stop 停止 */
	public function stop(array $params, array $ctx): Response
	{
		return $this->run('container_stop');
	}

	/** POST /v1/docker/container/restart 重启 */
	public function restart(array $params, array $ctx): Response
	{
		return $this->run('container_restart');
	}

	/** GET /v1/docker/container/ports 容器端口（供反向代理选择） */
	public function ports(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		$container = $this->context->findInstalledApp($me, $bt->installed_apps());
		$ports = [];
		if ($container) {
			foreach ((array)($container['port'] ?? []) as $p) {
				$ports[] = (int)$p;
			}
		}
		sort($ports);
		return Response::ok(['ports' => $ports]);
	}

	/** DELETE /v1/docker/container 删除容器（卸载应用） */
	public function destroy(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		if (empty($me['service_name'])) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '您还没有容器，请先在应用商店创建');
		}
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		// 从 installed_apps 获取宝塔安装 ID（remove_app 的 id 参数，非 Docker container_id）
		$myApp = $this->context->findInstalledApp($me, $bt->installed_apps());
		$appId = (string)($myApp['id'] ?? '');
		if ($appId === '') {
			return Response::fail(ErrorCode::NOT_FOUND, '未找到应用安装 ID，请刷新后重试', ['raw' => $myApp]);
		}
		$r = $bt->app_remove(['id' => $appId, 'delete_data' => '0']);
		$ok = ($r['status'] ?? false) || (($r['code'] ?? 1) === 0);
		if ($ok) {
			Db::execute("UPDATE MN_docker_user SET container_id=NULL, container_status='none', service_name=NULL, app_name=NULL, container_spec=NULL, disk_usage=0, disk_usage_at=NULL WHERE id=?", [(int)$me['id']]);
			mnbt_log((string)$me['username'], 'Docker容器', '删除容器 ' . $me['service_name'] . ' (id=' . $appId . ')', '删除成功', Db::instance());
			return Response::ok(null, '容器已删除');
		}
		return Response::fail(
			ErrorCode::UPSTREAM_ERROR,
			'删除失败：' . ($r['msg'] ?? ($r['message'] ?? '未知错误')),
			['raw' => $r]
		);
	}

	/** 容器启停重启（仅操作自己的容器） */
	private function run(string $action): Response
	{
		$me = $this->context->requireUser();
		if (empty($me['container_id'])) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '您还没有容器，请先在应用商店创建');
		}
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		// 启动前复查磁盘配额：已超限则拒绝启动（disk_max=0 表示不限制；超限自动停机见 show）
		if ($action === 'container_start') {
			$plan = $this->context->plan($me);
			$diskMax = $plan ? (int)$plan['disk_max'] : 0;
			if ($diskMax > 0 && (int)($me['disk_usage'] ?? 0) > $diskMax * 1048576) {
				return Response::fail(
					ErrorCode::BUSINESS_REJECTED,
					'磁盘用量已超配额（' . round((int)$me['disk_usage'] / 1048576, 1) . 'MB / ' . $diskMax . 'MB），请先清理磁盘后再启动'
				);
			}
		}
		$container = $this->context->findContainer($me, $bt->container_list());
		if (!$container) {
			return Response::fail(ErrorCode::NOT_FOUND, '未找到您的容器，可能已被删除');
		}
		$cid = (string)($container['id'] ?? ($container['Id'] ?? ''));
		$cname = ltrim((string)($container['name'] ?? ($container['Names'][0] ?? '')), '/');
		$r = $bt->{$action}($cid, $cname);
		$ok = (bool)($r['status'] ?? $r['code'] ?? false);
		$msg = (string)($r['msg'] ?? ($r['message'] ?? '操作完成'));
		if ($ok) {
			return Response::ok(['raw' => $r], $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg, ['raw' => $r]);
	}
}
