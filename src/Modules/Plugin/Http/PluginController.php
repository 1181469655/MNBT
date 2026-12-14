<?php

namespace MNBT\Modules\Plugin\Http;

use MNBT\Http\Request;
use MNBT\Security\CurrentUser;

/**
 * 插件管理（R7：原 admin/api/plugin.php 迁入模块控制器）
 *
 * 阶段 1 保留旧响应形状：列表返回裸 {total, rows}，安装/启用/卸载走
 * json_exit_success / json_exit_error；统一包络在阶段 2 切换。
 * 插件标识的合法性由 mnbt_plugin_* 内部统一校验，控制器不自行改写入参。
 */
final class PluginController
{
	/** GET /v1/admin/plugins 插件列表 */
	public function index(array $params, array $ctx): bool
	{
		$list = mnbt_plugin_list();
		$this->json(['total' => count($list), 'rows' => $list]);
		return true;
	}

	/** POST /v1/admin/plugins/{slug}/enable 启用或禁用 */
	public function enable(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$slug = $this->slug($params);
		$raw = $request->input('enabled', 'true');
		$on = $raw === true || in_array((string)$raw, ['1', 'true'], true);

		$result = mnbt_plugin_set_enabled($slug, $on);
		if ($result === true) {
			mnbt_log(CurrentUser::username() ?? 'admin', '插件管理', ($on ? '启用' : '禁用') . $slug, '成功');
			json_exit_success($on ? '已启用' : '已禁用');
		}
		json_exit_error(is_string($result) ? $result : '操作失败');
		return true;
	}

	/** POST /v1/admin/plugins/{slug}/install 安装 */
	public function install(array $params, array $ctx): bool
	{
		$slug = $this->slug($params);
		$result = mnbt_plugin_install($slug);
		if ($result === true) {
			mnbt_log(CurrentUser::username() ?? 'admin', '插件管理', '安装' . $slug, '成功');
			json_exit_success('安装成功');
		}
		json_exit_error(is_string($result) ? $result : '安装失败');
		return true;
	}

	/** DELETE /v1/admin/plugins/{slug} 卸载（文件保留，可重新安装） */
	public function uninstall(array $params, array $ctx): bool
	{
		$slug = $this->slug($params);
		$result = mnbt_plugin_uninstall($slug);
		if ($result === true) {
			mnbt_log(CurrentUser::username() ?? 'admin', '插件管理', '卸载' . $slug, '成功');
			json_exit_success('已卸载（文件仍保留，可重新安装）');
		}
		json_exit_error(is_string($result) ? $result : '卸载失败');
		return true;
	}

	private function slug(array $params): string
	{
		return trim((string)($params['slug'] ?? ''));
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
