<?php

namespace MNBT\Modules\Dashboard\Http;

use MNBT\Http\Request;

/**
 * 管理端仪表盘数据（R7：原 admin/api/gg.php 的 system_info 与 gglist）
 *
 * 阶段 1 保留旧响应形状：
 *  - 系统信息为纯字段载荷（无 qk/success 包装），前端 parseResult 直接当数据用
 *  - 公告列表为远端返回的 JSON（强制按 JSON 解析，非 JSON 一律回空数组，避免把
 *    远端内容原样输出到后台上下文）
 */
final class DashboardController
{
	/** GET /v1/admin/dashboard/system-info 系统信息（与启动注入同源 mnbt_sys_info） */
	public function systemInfo(array $params, array $ctx): bool
	{
		$this->json(mnbt_sys_info());
		return true;
	}

	/** GET /v1/admin/dashboard/ads 远端公告列表 */
	public function ads(array $params, array $ctx): bool
	{
		$mn_conf = [];
		$confFile = ROOT . 'cf_up.php';
		if (is_file($confFile)) {
			include $confFile;
		}
		$url = ($mn_conf['aet'] ?? 'http') . '://' . ($mn_conf['url'] ?? '') . ':'
			. ($mn_conf['port'] ?? '') . '/' . ($mn_conf['install_wj'] ?? '') . '/guanggao.php';
		$result = send_post($url, []);
		if ($result === false) {
			$result = '';
		}
		$decoded = json_decode((string)$result, true);
		if (!is_array($decoded)) {
			$decoded = [];
		}
		$this->json($decoded);
		return true;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
