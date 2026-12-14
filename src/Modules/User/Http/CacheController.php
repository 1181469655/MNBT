<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端静态缓存规则（R7：原 user/api/cache.php 的 cache / cachedel 系列别名）
 *
 * 响应统一为 MNBT\Http\Response 包络，保留后缀/时间格式校验。
 */
final class CacheController
{
	/** PUT /v1/user/site/cache 新增或修改缓存规则（old_suffix 非空表示修改） */
	public function save(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$suffix = trim((string)$request->input('suffix', $request->input('ext', '')));
		$timeOut = trim((string)$request->input('time_out', $request->input('time', '30d')));
		$oldSuffix = trim((string)$request->input('old_suffix', ''));
		if ($suffix === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请输入文件后缀');
		}
		if (!preg_match('/^[A-Za-z0-9_,|-]+$/', $suffix)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '文件后缀格式错误，仅允许字母、数字、逗号、竖线、中划线和下划线');
		}
		if ($oldSuffix !== '' && !preg_match('/^[A-Za-z0-9_,|-]+$/', $oldSuffix)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '原文件后缀格式错误');
		}
		if (!preg_match('/^\d+[smhdMy]$/', $timeOut)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '缓存时间格式错误，例如：30d、12h、60m、3600s');
		}

		$host = NodeContext::host();
		$result = NodeContext::api()->set_static_cache((string)($host['sqldz'] ?? ''), $suffix, $timeOut, $oldSuffix);
		if (!isset($result['status']) || ($result['status'] !== true && $result['status'] !== 'true')) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '操作失败：' . ($result['msg'] ?? '未知错误'));
		}
		$action = $oldSuffix !== '' ? '修改' : '新增';
		logjl((string)($host['user'] ?? ''), '缓存配置', $action . '缓存规则: ' . $suffix . ' => ' . $timeOut, '操作成功', \MNBT\Database\Db::instance());
		return Response::ok(null, $action . '成功');
	}

	/** DELETE /v1/user/site/cache 删除缓存规则 */
	public function destroy(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$suffix = trim((string)$request->input('suffix', $request->input('ext', '')));
		if ($suffix === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		if (!preg_match('/^[A-Za-z0-9_,|-]+$/', $suffix)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '文件后缀格式错误');
		}

		$host = NodeContext::host();
		$result = NodeContext::api()->remove_static_cache((string)($host['sqldz'] ?? ''), $suffix);
		if (!isset($result['status']) || ($result['status'] !== true && $result['status'] !== 'true')) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '操作失败：' . ($result['msg'] ?? '未知错误'));
		}
		logjl((string)($host['user'] ?? ''), '缓存配置', '删除缓存规则: ' . $suffix, '删除成功', \MNBT\Database\Db::instance());
		return Response::ok(null, '删除成功');
	}
}
