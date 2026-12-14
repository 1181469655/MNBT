<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Docker\Console\ConsoleContext;

/**
 * Docker 控制台应用商店（R7：原 docker/ajax.php 的 app_list / app_detail / app_dependence / app_create）
 *
 * 单容器模型 + 套餐配额校验 + 端口冲突检测，创建成功只写"创建中"状态，
 * 容器真实状态由 GET /v1/docker/container 回写；响应统一为 MNBT\Http\Response 包络。
 */
final class ConsoleAppController
{
	private ConsoleContext $context;

	public function __construct()
	{
		$this->context = new ConsoleContext();
	}

	/** GET /v1/docker/apps 应用商店列表 */
	public function index(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		return Response::ok(['data' => $bt->app_list()]);
	}

	/** GET /v1/docker/apps/{appname} 单个应用详情（按 appname 过滤列表） */
	public function show(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		$appname = (string)($params['appname'] ?? '');
		if ($appname === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '缺少应用名');
		}
		$r = $bt->app_list();
		$list = $r['data'] ?? $r;
		$found = null;
		if (is_array($list)) {
			foreach ($list as $app) {
				if (($app['appname'] ?? '') === $appname) {
					$found = $app;
					break;
				}
			}
		}
		if (!$found) {
			return Response::fail(ErrorCode::NOT_FOUND, '应用不存在');
		}
		return Response::ok(['app' => $found]);
	}

	/** GET /v1/docker/apps/{appname}/dependence 应用依赖 */
	public function dependence(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		return Response::ok(['data' => $bt->app_dependence((string)($params['appname'] ?? ''))]);
	}

	/** POST /v1/docker/apps 创建应用（开通容器） */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$me = $this->context->requireUser();
		// 单容器：已有容器则拒绝
		if (!empty($me['container_id']) || !empty($me['service_name'])) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '每个账户仅允许创建一个容器，如需重建请联系管理员先删除现有容器');
		}
		[$bt] = $this->context->userNode($me);
		if (!$bt) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		// 表单与 JSON 请求体都兼容：应用专属参数需要原样透传
		$payload = array_merge((array)($_POST), $request->json());
		$appName = trim((string)($payload['app_name'] ?? ''));
		$mVersion = trim((string)($payload['m_version'] ?? ''));
		$sVersion = trim((string)($payload['s_version'] ?? ''));
		// s_version 允许为空：部分应用（如 frps）只有 m_version=latest 无子版本，
		// 强制 s_version='0' 会拼出 latest.0 无效 tag
		if ($appName === '' || $mVersion === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '应用参数不完整');
		}
		// 配额校验
		$plan = $this->context->plan($me);
		$cpuMax = $plan ? (float)$plan['cpu_max'] : 1;
		$memMax = $plan ? (float)$plan['mem_max'] : 512;
		$cpus = max(0, (int)($payload['cpus'] ?? 0));
		$memoryLimit = max(0, (int)($payload['memory_limit'] ?? 0));
		// 0 = 不限制；宝塔后端用 int() 转换，必须整数
		if ($cpus > $cpuMax) {
			$cpus = (int)floor($cpuMax);
		}
		if ($memoryLimit > $memMax) {
			$memoryLimit = (int)floor($memMax);
		}
		// 组装 service_name（唯一，前缀 mnbt_ + 用户名净化）
		$cleanUser = preg_replace('/[^a-z0-9]/', '', strtolower((string)$me['username']));
		if ($cleanUser === '') {
			$cleanUser = 'u' . (int)$me['id'];
		}
		$serviceName = 'mnbt_' . substr($cleanUser, 0, 20);

		// 收集应用专属参数（透传 env/field 中除通用参数外的值）
		$builtins = [
			'app_name' => 1, 'service_name' => 1, 'm_version' => 1, 's_version' => 1,
			'cpus' => 1, 'memory_limit' => 1, 'allow_access' => 1, 'gn' => 1,
			'MNBT_CSRF_TOKEN' => 1, '_csrf' => 1,
		];
		$requestParams = [
			'app_name' => $appName,
			'service_name' => $serviceName,
			'm_version' => $mVersion,
			's_version' => $sVersion,
			'allow_access' => (string)($payload['allow_access'] ?? '1'),
			'cpus' => (string)$cpus,
			'memory_limit' => (string)$memoryLimit,
		];
		foreach ($payload as $k => $v) {
			if (!isset($builtins[$k]) && is_string($v)) {
				$requestParams[(string)$k] = $v;
			}
		}

		// 端口冲突检测：请求的端口是否已被同节点其他容器占用（纯数字且 1-65535 视为端口）
		$requested = [];
		foreach ($requestParams as $k => $v) {
			if (is_string($v) && ctype_digit($v) && (int)$v >= 1 && (int)$v <= 65535) {
				$requested[(int)$v] = $k;
			}
		}
		if ($requested) {
			$installed = $bt->installed_apps();
			$list = $installed['data'] ?? $installed;
			$existing = [];
			if (is_array($list)) {
				foreach ($list as $app) {
					foreach ((array)($app['port'] ?? []) as $p) {
						$existing[(int)$p] = ($app['service_name'] ?? '') . '/' . ($app['apptitle'] ?? $app['appname'] ?? '');
					}
				}
			}
			$conflicts = [];
			foreach ($requested as $port => $key) {
				if (isset($existing[$port])) {
					$conflicts[] = $port . '（参数 ' . $key . '，已被 ' . $existing[$port] . ' 占用）';
				}
			}
			if ($conflicts) {
				mnbt_log((string)$me['username'], 'Docker容器', '创建容器 ' . $appName . ' 端口冲突：' . implode('; ', $conflicts), '创建失败', Db::instance());
				return Response::fail(ErrorCode::CONFLICT, '端口冲突：' . implode('；', $conflicts) . '。请返回应用商店，系统将自动分配新端口。');
			}
		}

		$r = $bt->app_create($requestParams);
		$ok = ($r['status'] ?? false) || ((($r['code'] ?? 1) === 0) && (($r['status'] ?? false) === true));
		if (!$ok) {
			return Response::fail(
				ErrorCode::UPSTREAM_ERROR,
				'创建失败：' . ($r['msg'] ?? ($r['message'] ?? '未知错误')),
				['raw' => $r]
			);
		}
		$spec = [
			'app_name' => $appName, 'm_version' => $mVersion, 's_version' => $sVersion,
			'cpus' => $cpus, 'memory_limit' => $memoryLimit, 'params' => $requestParams,
		];
		Db::execute(
			"UPDATE MN_docker_user SET service_name=?, app_name=?, container_spec=?, container_status='creating' WHERE id=?",
			[$serviceName, $appName, json_encode($spec, JSON_UNESCAPED_UNICODE), (int)$me['id']]
		);
		mnbt_log((string)$me['username'], 'Docker容器', '创建容器 ' . $appName . ' (' . $serviceName . ')', '创建中', Db::instance());
		return Response::ok(['service_name' => $serviceName], '应用创建请求已提交，请耐心等待 1-5 分钟初始化');
	}
}
