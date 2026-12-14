<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\FileGuard;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端文件上传 / 下载（R7：原 user/api/file.php 的 file_upload_prepare /
 * file_upload / file_download）
 *
 * 上传为分片 + 断点续传，配额按网页空间（hxa）校验；下载走宝塔外链并计入流量。
 * 响应统一为 MNBT\Http\Response 包络（下载返回 JSON URL，不直接输出文件流）。
 */
final class FileTransferController
{
	/** POST /v1/user/files/upload/prepare 查询已接收字节数（断点续传） */
	public function prepare(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$name = trim((string)$request->input('name', ''));
		$size = (string)$request->input('size', '0');
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if (!FileGuard::checkName($name)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '文件名格式错误！');
		}
		if ($name === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '禁止上传配置文件(.user.ini)！');
		}
		if (!ctype_digit($size)) {
			$size = '0';
		}
		$result = NodeContext::api()->fileupa(FileGuard::abs($dir) . '/' . $name . '.' . $size . '.upload.tmp');
		$offset = 0;
		if (FileGuard::isOk($result)) {
			$msg = $result['msg'] ?? 0;
			if (is_array($msg)) {
				$offset = is_numeric($msg['size'] ?? null) ? (float)$msg['size'] : 0;
			} elseif (is_numeric($msg)) {
				$offset = (float)$msg;
			}
		}
		return Response::ok(['size' => $offset], '获取成功');
	}

	/** POST /v1/user/files/upload 上传一个分片 */
	public function upload(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$name = trim((string)$request->input('name', ''));
		$start = is_numeric($request->input('start')) ? (float)$request->input('start') : 0;
		$total = is_numeric($request->input('size')) ? (float)$request->input('size') : 0;
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if (!FileGuard::checkName($name)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '上传的文件名格式错误！');
		}
		if ($name === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '禁止上传配置文件(.user.ini)！');
		}
		$file = $_FILES['file'] ?? null;
		if (!is_array($file) || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '上传的分片数据为空！');
		}

		// 网页空间配额校验（hxa: {max: 总量MB, dq: 已用MB}）
		$quota = json_decode((string)(NodeContext::host()['hxa'] ?? ''), true);
		if (!is_array($quota)) {
			$quota = [];
		}
		$max = (float)($quota['max'] ?? 0);
		$used = (float)($quota['dq'] ?? 0);
		$mb = round($total / 1048576);
		if ($max > 0 && $mb > $max) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '错误！上传的文件大于您的最大可用网页空间，无法上传此文件！');
		}
		if ($max > 0 && $max <= $used) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '错误！网页空间已满！');
		}
		if ($max > 0 && $mb > $max - $used) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '错误！上传的文件大于当前可使用的网页空间，请清理空间后再试！');
		}

		$result = NodeContext::api()->fileups(FileGuard::abs($dir) . '/', $file, (string)$start, $name, (string)$total);
		if (is_numeric($result)) {
			// 宝塔返回已接收到的偏移量，分片未传完
			return Response::ok(['size' => (float)$result, 'done' => false], '分片上传成功');
		}
		if (FileGuard::isOk($result)) {
			return Response::ok(['done' => true], '上传成功！');
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, FileGuard::errorOf($result, '上传失败'));
	}

	/** GET /v1/user/files/download 生成下载链接（流量计入当月已用） */
	public function download(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$name = trim((string)$request->input('name', ''));
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if (!FileGuard::checkName($name)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '文件名格式错误！');
		}
		$api = NodeContext::api();
		$listing = $api->GetLogshqwjlo(FileGuard::abs($dir));
		$file = null;
		foreach (dirfiles(is_array($listing) ? ($listing['FILES'] ?? []) : [], 'file')['file'] as $item) {
			if (($item['name'] ?? '') === $name) {
				$file = $item;
				break;
			}
		}
		if (!$file) {
			return Response::fail(ErrorCode::NOT_FOUND, '文件不存在！');
		}

		$data = [];
		if (!empty($file['download'])) {
			// 外链已开启：直接取链接；若带有密码则关闭后重新开启
			$data = $api->wailhq($file['download']);
			if (!is_array($data)) {
				$data = [];
			}
			if (($data['password'] ?? '') !== '') {
				$api->wailgb($file['download']);
				$data = $api->wailkq(FileGuard::abs($dir) . '/', $name);
				if (!is_array($data)) {
					$data = [];
				}
			}
		} else {
			$data = $api->wailkq(FileGuard::abs($dir) . '/', $name);
			if (!is_array($data)) {
				$data = [];
			}
		}
		$token = (string)($data['msg']['token'] ?? '');
		if ($token === '') {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '创建下载链接失败，请稍后再试！');
		}

		$host = (array)(NodeContext::host() ?? []);
		$traffic = json_decode((string)($host['llmax'] ?? ''), true);
		if (!is_array($traffic)) {
			$traffic = [];
		}
		$traffic['dq'] = (float)($traffic['dq'] ?? 0) + (float)($file['size'] ?? 0);
		Db::execute(
			'update `MN_zj` set `llmax`=? where `id`=?',
			[json_encode($traffic, JSON_UNESCAPED_UNICODE), (int)($host['id'] ?? 0)]
		);
		logjl((string)($host['user'] ?? ''), '文件下载', '获取了文件' . FileGuard::child($dir, $name) . '的下载链接', '成功', Db::instance());

		$node = (array)(NodeContext::node() ?? []);
		$panel = ((string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http')
			. '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? '');
		return Response::ok(['url' => $panel . '/down/' . $token], '获取成功');
	}
}
