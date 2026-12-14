<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\FileGuard;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端文件复制 / 剪切（R7：原 user/api/file.php 的 file_copy）
 *
 * 逐个文件复制，避免宝塔批量复制接口造成跨站点粘贴；剪切在复制成功后删除源文件。
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class FileCopyController
{
	/** POST /v1/user/files/copy 复制 / 剪切（type=cut 表示剪切） */
	public function copy(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$from = FileGuard::normPath($request->input('ypath', ''));
		$to = FileGuard::normPath($request->input('xpath', ''));
		$names = FileGuard::names($request->input('names', []));
		$cut = (string)$request->input('type', 'copy') === 'cut';
		if ($from === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '原目录格式错误！');
		}
		if ($to === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '粘贴目录格式错误！');
		}
		if ($names === null || empty($names)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '错误！您未选择任何文件！');
		}
		foreach ($names as $name) {
			if (!FileGuard::checkName($name)) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, '文件名格式错误：' . $name);
			}
			if ($name === '.user.ini') {
				return Response::fail(ErrorCode::FORBIDDEN, '错误！禁止操作配置文件(.user.ini)！');
			}
		}
		if ($from === $to) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '错误！原目录与粘贴目录不能相同！');
		}
		if ($to !== '/') {
			foreach ($names as $name) {
				if (strpos($to, $from . $name . '/') === 0) {
					return Response::fail(ErrorCode::VALIDATION_FAILED, '错误的逻辑，从' . $from . $name . '粘贴到' . $to . '有包含关系，存在无限循环复制风险！');
				}
			}
		}

		$api = NodeContext::api();
		$yes = 0;
		$no = 0;
		foreach ($names as $name) {
			$result = $api->filecopy(
				FileGuard::abs(FileGuard::child($from, $name)),
				FileGuard::abs(FileGuard::child($to, $name))
			);
			if (FileGuard::isOk($result)) {
				$yes++;
			} else {
				$no++;
			}
		}
		if ($cut) {
			$host = (array)(NodeContext::host() ?? []);
			$api->xzdelwj(
				$from,
				(string)json_encode($names, JSON_UNESCAPED_UNICODE),
				[(string)($host['btid'] ?? ''), FileGuard::base()]
			);
		}
		$label = $cut ? '剪切' : '复制';
		logjl(
			(string)(NodeContext::host()['user'] ?? ''),
			'文件操作',
			$label . '了' . count($names) . '个文件',
			$no === 0 ? '操作成功' : '成功' . $yes . '个，失败' . $no . '个',
			Db::instance()
		);
		if ($no === 0) {
			return Response::ok(null, $label . '成功！');
		}
		return Response::fail(
			ErrorCode::UPSTREAM_ERROR,
			$label . '成功' . $yes . '个文件，' . $label . '失败' . $no . '个文件',
			['success_count' => $yes, 'fail_count' => $no]
		);
	}
}
