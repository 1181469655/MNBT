<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;

/**
 * Docker 外部开通 API 入口（R7：原 api/docker.php 的鉴权与指令分发）
 *
 * 入口 api/docker.php?gn=xx 只做 include + 调用本类；鉴权口径与 api/api.php 一致：
 * mn_key（系统 API 密钥）、mn_bh（Docker 节点编号）、mn_keye（节点调用密钥）、
 * mn_vs（插件版本 >= 15）、username（待操作账号）。
 */
final class ProvisionEndpoint
{
	/** 对接方插件最低版本 */
	private const MIN_PLUGIN_VERSION = 15;

	/** 处理一次外部调用 */
	public static function handle(array $query, array $post): void
	{
		$conf = (array)($GLOBALS['conf'] ?? []);
		if (($conf['apiqk'] ?? '') === 'false') {
			OpenContext::fail(100, '错误！API 已关闭！请在系统后台 API 设置处开启');
		}

		$gn = (string)($query['gn'] ?? '');
		$nodeId = (int)($post['mn_bh'] ?? 0);
		$key = (string)($post['mn_key'] ?? '');
		$keye = (string)($post['mn_keye'] ?? '');
		$version = (int)($post['mn_vs'] ?? 0);
		$username = (string)($post['username'] ?? '');
		if ($version < self::MIN_PLUGIN_VERSION) {
			OpenContext::fail(300, '插件版本不支持当前 MNBT 版本');
		}
		if ($gn === '' || $nodeId <= 0 || $key === '' || $keye === '' || $username === '') {
			OpenContext::fail(100, '错误！表单填写不完整！');
		}
		if (!hash_equals((string)($conf['api'] ?? ''), $key)) {
			mnbt_log('外部API', 'DockerAPI鉴权', 'DockerAPI-' . $nodeId . ' ' . $username . ' 系统密钥错误', '鉴权失败', Db::instance());
			OpenContext::fail(100, '错误！系统 API 密钥不匹配');
		}

		$node = Db::row('SELECT * FROM MN_docker_node WHERE id=? limit 1', [$nodeId]);
		if (!is_array($node) || ($node['qk'] ?? '') !== 'true') {
			OpenContext::fail(100, '错误！该 Docker 节点不存在或已被关闭');
		}
		$expected = md5(mnbt_secret_decrypt((string)($node['ktmy'] ?? '')) . mnbt_secret_decrypt((string)($node['qmk'] ?? '')));
		if (!hash_equals($expected, $keye)) {
			mnbt_log('外部API', 'DockerAPI鉴权', 'DockerAPI-' . $nodeId . ' ' . $username . ' 调用密钥错误', '鉴权失败', Db::instance());
			OpenContext::fail(100, '错误！节点调用密钥不匹配');
		}

		require_once dirname(__DIR__, 4) . '/src/Security/DockerMember.php';
		$ctx = new OpenContext($nodeId, $node, $username, $post);
		$accounts = new AccountActions($ctx);
		$queries = new QueryActions($ctx);
		$map = [
			'cfif' => [$accounts, 'connection'],
			'kt' => [$accounts, 'provision'],
			'zt' => [$accounts, 'pause'],
			'jc' => [$accounts, 'resume'],
			'tj' => [$accounts, 'remove'],
			'xf' => [$accounts, 'renew'],
			'bg' => [$accounts, 'changePlan'],
			'czmm' => [$accounts, 'resetPassword'],
			'ztcx' => [$queries, 'status'],
			'sy' => [$queries, 'usage'],
			'start' => [$queries, 'containerStart'],
			'stop' => [$queries, 'containerStop'],
			'restart' => [$queries, 'containerRestart'],
		];
		if (!isset($map[$gn])) {
			$ctx->respond(100, '未知指令');
		}
		[$handler, $method] = $map[$gn];
		$handler->$method();
		$ctx->respond(100, '未知指令');
	}
}
