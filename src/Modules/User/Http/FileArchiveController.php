<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\FileGuard;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端文件压缩 / 解压 / 大小 / 权限（R7：原 user/api/file.php 后半的
 * file_compress / file_unzip / file_size / file_access / file_access_set）
 */
final class FileArchiveController
{
	/** POST /v1/user/files/archive 压缩选中文件 */
	public function compress(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$dest = FileGuard::normPath($request->input('dest', ''));
		$names = FileGuard::names($request->input('names', []));
		$type = (string)$request->input('type', 'zip');
		if (!in_array($type, ['zip', 'tar.gz', 'rar', '7z'], true)) {
			$type = 'zip';
		}
		if ($dir === null) {
			json_exit_error('目录格式错误！');
		}
		if ($dest === null || $dest === '/') {
			json_exit_error('压缩包存放路径格式错误！');
		}
		if ($names === null || empty($names)) {
			json_exit_error('错误！您未选择任何文件！');
		}
		foreach ($names as $name) {
			if (!FileGuard::checkName($name)) {
				json_exit_error('文件名格式错误：' . $name);
			}
		}
		// 宝塔 Zip 接口要求压缩包名与压缩类型后缀一致
		if (!preg_match('/\.' . preg_quote($type, '/') . '$/i', $dest)) {
			$dest .= '.' . $type;
		}
		// 宝塔 Zip 的 path 为解析 sfile 相对名的基准目录，需带尾部斜杠
		$result = NodeContext::api()->fileysr(implode(',', $names), FileGuard::abs($dest), $type, FileGuard::abs($dir) . '/');
		$ok = FileGuard::isOk($result);
		$this->log('文件压缩', '压缩了' . count($names) . '个文件到' . $dest, $ok, $result);
		if ($ok) {
			json_exit_success('压缩成功');
		}
		json_exit_error(FileGuard::errorOf($result, '压缩失败'));
		return true;
	}

	/** POST /v1/user/files/extract 解压压缩包 */
	public function extract(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$name = trim((string)$request->input('name', ''));
		$dest = FileGuard::normPath($request->input('dest', ''));
		if ($dir === null) {
			json_exit_error('目录格式错误！');
		}
		if ($dest === null) {
			json_exit_error('解压到的目录格式错误！');
		}
		if (!FileGuard::checkName($name)) {
			json_exit_error('文件名格式错误！');
		}
		$ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
		if ($ext === '7z') {
			json_exit_error('暂不支持解压 7z 格式，请使用 zip / tar.gz / rar 压缩包！');
		}
		$type = ($ext === 'gz' || $ext === 'tgz') ? 'tar.gz' : ($ext === 'rar' ? 'rar' : 'zip');
		$coding = (string)$request->input('coding', 'UTF-8') === 'GBK' ? 'GBK' : 'UTF-8';
		$result = NodeContext::api()->GetLogsjywj(
			FileGuard::abs(FileGuard::child($dir, $name)),
			FileGuard::abs($dest) . '/',
			$coding,
			(string)$request->input('password', ''),
			$type
		);
		$ok = FileGuard::isOk($result);
		$this->log('解压文件', '解压了文件' . FileGuard::child($dir, $name) . '到' . $dest, $ok, $result);
		if ($ok) {
			json_exit_success('解压成功');
		}
		json_exit_error(FileGuard::errorOf($result, '解压失败'));
		return true;
	}

	/** GET /v1/user/files/size 统计文件 / 目录大小 */
	public function size(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$path = FileGuard::normPath($request->input('path', ''));
		if ($path === null || $path === '/') {
			json_exit_error('路径错误！');
		}
		$result = NodeContext::api()->hqsize(FileGuard::abs($path));
		$size = (is_array($result) && isset($result['size']) && is_numeric($result['size'])) ? (float)$result['size'] : 0;
		json_exit_success('获取成功', ['size' => $size]);
		return true;
	}

	/** GET /v1/user/files/access 读取文件权限 */
	public function access(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$path = FileGuard::normPath($request->input('path', ''));
		if ($path === null || $path === '/') {
			json_exit_error('路径错误！');
		}
		$result = NodeContext::api()->file_access_get(FileGuard::abs($path));
		$access = '';
		if (is_array($result)) {
			foreach (['msg', 'data', 'access'] as $key) {
				if (isset($result[$key]) && (is_string($result[$key]) || is_numeric($result[$key]))) {
					$access = trim((string)$result[$key]);
					break;
				}
			}
		} elseif (is_string($result) || is_numeric($result)) {
			$access = trim((string)$result);
		}
		if (!preg_match('/^[0-7]{3,4}$/', $access)) {
			json_exit_error('节点未返回有效的文件权限信息！');
		}
		json_exit_success('获取成功', ['access' => $access]);
		return true;
	}

	/** PUT /v1/user/files/access 设置文件权限 */
	public function setAccess(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$path = FileGuard::normPath($request->input('path', ''));
		if ($path === null || $path === '/') {
			json_exit_error('路径错误！');
		}
		$access = (string)preg_replace('/[^0-7]/', '', (string)$request->input('access', ''));
		if (!preg_match('/^[0-7]{3,4}$/', $access)) {
			json_exit_error('权限格式错误！请输入如 644 / 755 的权限值');
		}
		$result = NodeContext::api()->file_access_set(FileGuard::abs($path), $access);
		$ok = FileGuard::isOk($result);
		$this->log('文件权限', '将' . $path . '权限设置为' . $access, $ok, $result);
		if ($ok) {
			json_exit_success('修改成功');
		}
		json_exit_error(FileGuard::errorOf($result, '修改失败'));
		return true;
	}

	private function log(string $type, string $content, bool $ok, mixed $result): void
	{
		$user = (string)(NodeContext::host()['user'] ?? '');
		logjl($user, $type, $content, $ok ? '操作成功' : '操作失败：' . FileGuard::errorOf($result, '未知错误'), Db::instance());
	}
}
