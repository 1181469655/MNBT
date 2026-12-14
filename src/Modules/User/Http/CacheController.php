<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端静态缓存规则（R7：原 user/api/cache.php 的 cache / cachedel 系列别名）
 *
 * 阶段 1 保留旧响应形状（json_exit 文本）与后缀/时间格式校验。
 */
final class CacheController
{
	/** PUT /v1/user/site/cache 新增或修改缓存规则（old_suffix 非空表示修改） */
	public function save(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$suffix = trim((string)$request->input('suffix', $request->input('ext', '')));
		$timeOut = trim((string)$request->input('time_out', $request->input('time', '30d')));
		$oldSuffix = trim((string)$request->input('old_suffix', ''));
		if ($suffix === '') {
			json_exit('请输入文件后缀');
		}
		if (!preg_match('/^[A-Za-z0-9_,|-]+$/', $suffix)) {
			json_exit('文件后缀格式错误，仅允许字母、数字、逗号、竖线、中划线和下划线');
		}
		if ($oldSuffix !== '' && !preg_match('/^[A-Za-z0-9_,|-]+$/', $oldSuffix)) {
			json_exit('原文件后缀格式错误');
		}
		if (!preg_match('/^\d+[smhdMy]$/', $timeOut)) {
			json_exit('缓存时间格式错误，例如：30d、12h、60m、3600s');
		}

		$host = NodeContext::host();
		$result = NodeContext::api()->set_static_cache((string)($host['sqldz'] ?? ''), $suffix, $timeOut, $oldSuffix);
		if (!isset($result['status']) || ($result['status'] !== true && $result['status'] !== 'true')) {
			json_exit('操作失败：' . ($result['msg'] ?? '未知错误'));
		}
		$action = $oldSuffix !== '' ? '修改' : '新增';
		logjl((string)($host['user'] ?? ''), '缓存配置', $action . '缓存规则: ' . $suffix . ' => ' . $timeOut, '操作成功', \MNBT\Database\Db::instance());
		json_exit($action . '成功');
		return true;
	}

	/** DELETE /v1/user/site/cache 删除缓存规则 */
	public function destroy(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$suffix = trim((string)$request->input('suffix', $request->input('ext', '')));
		if ($suffix === '') {
			json_exit('参数错误');
		}
		if (!preg_match('/^[A-Za-z0-9_,|-]+$/', $suffix)) {
			json_exit('文件后缀格式错误');
		}

		$host = NodeContext::host();
		$result = NodeContext::api()->remove_static_cache((string)($host['sqldz'] ?? ''), $suffix);
		if (!isset($result['status']) || ($result['status'] !== true && $result['status'] !== 'true')) {
			json_exit('操作失败：' . ($result['msg'] ?? '未知错误'));
		}
		logjl((string)($host['user'] ?? ''), '缓存配置', '删除缓存规则: ' . $suffix, '删除成功', \MNBT\Database\Db::instance());
		json_exit('删除成功');
		return true;
	}
}
