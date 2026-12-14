<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Docker\Console\ConsoleContext;

/**
 * Docker 控制台反向代理（R7：原 docker/ajax.php 的 proxy_list / proxy_create / proxy_delete）
 *
 * 归属标记沿用"用户名|备注"前缀：带前缀的代理只对本人生效；
 * 无前缀的存量代理无法归属，保持旧行为（列表原样返回、删除放行）。
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class ConsoleProxyController
{
	private ConsoleContext $context;

	public function __construct()
	{
		$this->context = new ConsoleContext();
	}

	/** GET /v1/docker/proxies 反向代理列表（只含本人或无法归属的存量项） */
	public function index(array $params, array $ctx): Response
	{
		$me = $this->context->requireUser();
		$px = $this->context->proxy($me);
		if (!$px) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '所属节点不可用');
		}
		$r = $px->proxy_list(1, 200);
		$list = $r['data'] ?? $r;
		if (!is_array($list)) {
			$list = [];
		}
		$username = (string)$me['username'];
		$filtered = [];
		foreach ($list as $item) {
			if (!is_array($item)) {
				$filtered[] = $item;
				continue;
			}
			$remark = (string)($item['ps'] ?? $item['remark'] ?? '');
			if ($remark === '' || strpos($remark, $username . '|') === 0) {
				$filtered[] = $item;
			}
		}
		return Response::ok(['data' => $filtered]);
	}

	/** POST /v1/docker/proxies 创建反向代理 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$me = $this->context->requireUser();
		$px = $this->context->proxy($me);
		if (!$px) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '所属节点不可用');
		}
		// 配额检查（只统计本人名下的代理）
		$plan = $this->context->plan($me);
		$proxyMax = $plan ? (int)$plan['proxy_max'] : 0;
		if ($proxyMax > 0) {
			$existing = $px->proxy_list(1, 200);
			$existingList = $existing['data'] ?? $existing;
			$count = 0;
			if (is_array($existingList)) {
				foreach ($existingList as $item) {
					if (is_array($item) && strpos((string)($item['ps'] ?? $item['remark'] ?? ''), $me['username'] . '|') === 0) {
						$count++;
					}
				}
			}
			if ($count >= $proxyMax) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, '反向代理数量已达上限（' . $proxyMax . '个），请先删除后再添加');
			}
		}
		$domains = trim((string)$request->input('domains', ''));
		$port = (int)$request->input('port', 0);
		$proto = (string)$request->input('proto', 'http');
		$ip = trim((string)$request->input('ip', '127.0.0.1'));
		$proxyPath = (string)$request->input('proxy_path', '/');
		if ($domains === '' || $port <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '域名和容器端口不能为空');
		}
		// ip 基本校验：必须为合法 IP 或 host:port 格式，拒绝空值与特殊字符
		if ($ip === '' || !preg_match('/^[a-zA-Z0-9.\-]+(:[0-9]{1,5})?$/', $ip)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '代理目标 IP 格式不正确');
		}
		// 代理目标，IP 默认 127.0.0.1（容器与本机同机部署），协议由用户选择
		$proxyPass = ($proto === 'https' ? 'https' : 'http') . '://' . $ip . ':' . $port;
		// 归属标记：remark 以 "用户名|" 前缀标识代理归属，供列表过滤与删除校验使用
		$remark = $me['username'] . '|' . (string)$request->input('remark', '');
		$r = $px->proxy_create([
			'domains' => $domains,
			'proxy_pass' => $proxyPass,
			'proxy_path' => $proxyPath !== '' ? $proxyPath : '/',
			'remark' => $remark,
		]);
		$ok = ($r['status'] ?? false) || (($r['code'] ?? 1) === 0);
		if (!$ok) {
			return Response::fail(
				ErrorCode::UPSTREAM_ERROR,
				'创建失败：' . ($r['msg'] ?? ($r['message'] ?? '未知错误')),
				['raw' => $r]
			);
		}
		mnbt_log((string)$me['username'], 'Docker代理', '创建反向代理 ' . $domains . ' → ' . $proxyPass, '创建成功', Db::instance());
		return Response::ok(null, '反向代理创建成功');
	}

	/** DELETE /v1/docker/proxies/{id} 删除反向代理 */
	public function destroy(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$me = $this->context->requireUser();
		$px = $this->context->proxy($me);
		if (!$px) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '所属节点不可用');
		}
		$id = (int)($params['id'] ?? 0);
		$siteName = trim((string)$request->input('site_name', ''));
		if ($id <= 0 || $siteName === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		// 归属校验：remark 带 "用户名|" 前缀的代理只有本人才允许删除
		$target = null;
		$r0 = $px->proxy_list(1, 200);
		$l0 = $r0['data'] ?? $r0;
		if (is_array($l0)) {
			foreach ($l0 as $item) {
				if (is_array($item) && (int)($item['id'] ?? 0) === $id) {
					$target = $item;
					break;
				}
			}
		}
		if ($target !== null) {
			$targetRemark = (string)($target['ps'] ?? $target['remark'] ?? '');
			if ($targetRemark !== '' && strpos($targetRemark, $me['username'] . '|') !== 0) {
				return Response::fail(ErrorCode::FORBIDDEN, '无权操作：该反向代理不属于当前账户');
			}
		}
		$r = $px->proxy_delete($id, $siteName);
		$ok = ($r['status'] ?? false) || (($r['code'] ?? 1) === 0);
		if (!$ok) {
			return Response::fail(
				ErrorCode::UPSTREAM_ERROR,
				'删除失败：' . ($r['msg'] ?? ($r['message'] ?? '未知错误')),
				['raw' => $r]
			);
		}
		mnbt_log((string)$me['username'], 'Docker代理', '删除反向代理 #' . $id . ' ' . $siteName, '删除成功', Db::instance());
		return Response::ok(null, '反向代理已删除');
	}
}
