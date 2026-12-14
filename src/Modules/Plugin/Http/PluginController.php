<?php

namespace MNBT\Modules\Plugin\Http;

use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Security\CurrentUser;

/**
 * 插件管理（R7：原 admin/api/plugin.php 迁入模块控制器）
 *
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2）；插件标识的合法性由
 * mnbt_plugin_* 内部统一校验，控制器不自行改写入参。
 */
final class PluginController
{
	/** GET /v1/admin/plugins 插件列表 */
	public function index(array $params, array $ctx): Response
	{
		$list = mnbt_plugin_list();
		return Response::ok(['total' => count($list), 'rows' => $list]);
	}

	/** POST /v1/admin/plugins/{slug}/enable 启用或禁用 */
	public function enable(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$slug = $this->slug($params);
		$raw = $request->input('enabled', 'true');
		$on = $raw === true || in_array((string)$raw, ['1', 'true'], true);

		$result = mnbt_plugin_set_enabled($slug, $on);
		if ($result === true) {
			mnbt_log(CurrentUser::username() ?? 'admin', '插件管理', ($on ? '启用' : '禁用') . $slug, '成功');
			return Response::ok(null, $on ? '已启用' : '已禁用');
		}
		return Response::fail(ErrorCode::BUSINESS_REJECTED, is_string($result) ? $result : '操作失败');
	}

	/** POST /v1/admin/plugins/{slug}/install 安装 */
	public function install(array $params, array $ctx): Response
	{
		$slug = $this->slug($params);
		$result = mnbt_plugin_install($slug);
		if ($result === true) {
			mnbt_log(CurrentUser::username() ?? 'admin', '插件管理', '安装' . $slug, '成功');
			return Response::ok(null, '安装成功');
		}
		return Response::fail(ErrorCode::BUSINESS_REJECTED, is_string($result) ? $result : '安装失败');
	}

	/** DELETE /v1/admin/plugins/{slug} 卸载（文件保留，可重新安装） */
	public function uninstall(array $params, array $ctx): Response
	{
		$slug = $this->slug($params);
		$result = mnbt_plugin_uninstall($slug);
		if ($result === true) {
			mnbt_log(CurrentUser::username() ?? 'admin', '插件管理', '卸载' . $slug, '成功');
			return Response::ok(null, '已卸载（文件仍保留，可重新安装）');
		}
		return Response::fail(ErrorCode::BUSINESS_REJECTED, is_string($result) ? $result : '卸载失败');
	}

	private function slug(array $params): string
	{
		return trim((string)($params['slug'] ?? ''));
	}
}
