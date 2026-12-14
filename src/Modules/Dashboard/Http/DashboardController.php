<?php

namespace MNBT\Modules\Dashboard\Http;

use MNBT\Http\Request;
use MNBT\Http\Response;

/**
 * 管理端仪表盘数据（R7：原 admin/api/gg.php 的 system_info 与 gglist）
 *
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2）：
 *  - 系统信息与公告列表作为 data 返回，前端从 res.data 读取
 *  - 公告列表为远端返回的 JSON（强制按 JSON 解析，非 JSON 一律回空数组，避免把
 *    远端内容原样输出到后台上下文）
 */
final class DashboardController
{
	/** GET /v1/admin/dashboard/system-info 系统信息（与启动注入同源 mnbt_sys_info） */
	public function systemInfo(array $params, array $ctx): Response
	{
		return Response::ok(mnbt_sys_info());
	}

	/** GET /v1/admin/dashboard/ads 远端公告列表 */
	public function ads(array $params, array $ctx): Response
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
		return Response::ok($decoded);
	}
}
