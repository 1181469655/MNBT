<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\FileGuard;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端在线文件管理：浏览 / 读写 / 增删 / 重命名 / 复制（R7：原 user/api/file.php 前半）
 *
 * 响应统一为 MNBT\Http\Response 包络；
 * 压缩解压见 FileArchiveController，上传下载见 FileTransferController。
 */
final class FileController
{
	/** GET /v1/user/files 目录浏览（分页、排序） */
	public function index(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$path = FileGuard::normPath($request->input('path', ''));
		if ($path === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		$page = max(1, (int)$request->input('page', 1));
		$limit = (int)$request->input('limit', 100);
		if (!in_array($limit, [20, 50, 100, 200, 500, 1000], true)) {
			$limit = 100;
		}
		$sort = (string)$request->input('sort', 'name');
		if (!in_array($sort, ['name', 'size', 'mtime'], true)) {
			$sort = 'name';
		}
		$reverse = (string)$request->input('sortOrder', 'asc') === 'desc' ? 'True' : 'False';

		$api = NodeContext::api();
		$abs = FileGuard::abs($path);
		$listing = $api->GetLogshqwjlo($abs, $reverse, $sort, (string)$limit, (string)$page);
		if (!is_array($listing)) {
			$listing = [];
		}
		// 节点未按请求路径返回（站点目录被移动等异常）时强制回落站点根，防止越权浏览
		$returned = isset($listing['PATH']) ? rtrim((string)$listing['PATH'], '/') : '';
		$currentPath = $path;
		if ($returned !== '' && strcasecmp($returned, rtrim($abs, '/')) !== 0) {
			$listing = $api->GetLogshqwjlo(FileGuard::base(), $reverse, $sort, (string)$limit, (string)$page);
			if (!is_array($listing)) {
				$listing = [];
			}
			$currentPath = '/';
		}

		$rows = array_merge(
			dirfiles($listing['DIR'] ?? [], 'dir')['file'],
			dirfiles($listing['FILES'] ?? [], 'file')['file']
		);
		$total = 0;
		if (preg_match('/共(\d+)条/', (string)($listing['PAGE'] ?? ''), $matches)) {
			$total = (int)$matches[1];
		}
		if ($total === 1 && empty($rows)) {
			$total = 0;
		}
		return Response::ok(['rows' => $rows, 'total' => $total, 'path' => $currentPath], '获取成功');
	}

	/** GET /v1/user/files/content 读取文件内容 */
	public function read(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$path = FileGuard::normPath($request->input('path', ''));
		if ($path === null || $path === '/') {
			return Response::fail(ErrorCode::NOT_FOUND, '文件不存在！');
		}
		$result = NodeContext::api()->hqwjnr(FileGuard::abs($path));
		if (!is_array($result)) {
			$result = [];
		}
		$content = $result['DATA'] ?? $result['data'] ?? null;
		if ($content !== null && !is_scalar($content)) {
			$content = null;
		}
		if ($content === null) {
			// 部分面板版本成功时也可能不携带 DATA，此时视为空文件
			if (!empty($result['status'])) {
				$content = '';
			} else {
				return Response::fail(ErrorCode::UPSTREAM_ERROR, (string)($result['msg'] ?? '文件读取失败！'));
			}
		}
		$encoding = '';
		foreach (['ENCODING', 'encoding'] as $key) {
			if (!empty($result[$key]) && is_string($result[$key])) {
				$encoding = $result[$key];
				break;
			}
		}
		return Response::ok(['content' => (string)$content, 'encoding' => $encoding], '获取成功');
	}

	/** PUT /v1/user/files/content 保存文件内容 */
	public function save(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$path = FileGuard::normPath($request->input('path', ''));
		if ($path === null || $path === '/') {
			return Response::fail(ErrorCode::NOT_FOUND, '被保存文件不存在！');
		}
		if (basename($path) === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '错误！禁止修改配置文件(.user.ini)！');
		}
		// 文件内容原样保存，不做任何转义
		$result = NodeContext::api()->setwj([(string)$request->input('content', ''), FileGuard::abs($path)]);
		$ok = FileGuard::isOk($result);
		$this->log('修改文件', '修改了文件' . $path, $ok, $result);
		if ($ok) {
			return Response::ok(null, '保存成功');
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, FileGuard::errorOf($result, '保存失败'));
	}

	/** POST /v1/user/files 新建文件或目录 */
	public function create(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$name = trim((string)$request->input('name', ''));
		$type = (string)$request->input('type', 'file') === 'dir' ? 'dir' : 'file';
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if (!FileGuard::checkName($name)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '名称格式错误！');
		}
		if ($name === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '错误！禁止创建配置文件(.user.ini)！');
		}
		$api = NodeContext::api();
		$abs = FileGuard::abs(FileGuard::child($dir, $name));
		$result = $type === 'dir' ? $api->xjwjj($abs) : $api->xjwj($abs);
		$ok = FileGuard::isOk($result);
		$label = $type === 'dir' ? '新建目录' : '新建文件';
		$this->log($label, $label . FileGuard::child($dir, $name), $ok, $result);
		if ($ok) {
			return Response::ok(null, '创建成功');
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, FileGuard::errorOf($result, '创建失败'));
	}

	/** DELETE /v1/user/files 删除单个文件或目录 */
	public function destroy(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$name = trim((string)$request->input('name', ''));
		$type = (string)$request->input('type', 'file') === 'dir' ? 'dir' : 'file';
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if (!FileGuard::checkName($name)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '文件名格式错误！');
		}
		if ($name === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '错误！禁止删除配置文件(.user.ini)！');
		}
		$api = NodeContext::api();
		$host = (array)(NodeContext::host() ?? []);
		$result = $type === 'file'
			? $api->delwj(FileGuard::abs(FileGuard::child($dir, $name)))
			: $api->delwjj($dir, $name, [(string)($host['btid'] ?? ''), FileGuard::base()]);
		$ok = FileGuard::isOk($result);
		$this->log('文件删除', '删除了文件' . FileGuard::child($dir, $name), $ok, $result);
		if ($ok) {
			return Response::ok(null, '删除成功');
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, FileGuard::errorOf($result, '删除失败'));
	}

	/** DELETE /v1/user/files/batch 批量删除 */
	public function destroyBatch(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$names = FileGuard::names($request->input('names', []));
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if ($names === null || empty($names)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '您未选择需要删除的文件或目录！');
		}
		foreach ($names as $name) {
			if (!FileGuard::checkName($name)) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, '文件名格式错误：' . $name);
			}
			if ($name === '.user.ini') {
				return Response::fail(ErrorCode::FORBIDDEN, '错误！禁止删除配置文件(.user.ini)！');
			}
		}
		$host = (array)(NodeContext::host() ?? []);
		$result = NodeContext::api()->xzdelwj(
			$dir,
			(string)json_encode($names, JSON_UNESCAPED_UNICODE),
			[(string)($host['btid'] ?? ''), FileGuard::base()]
		);
		$ok = FileGuard::isOk($result);
		$this->log('文件删除', '批量删除了' . count($names) . '个文件', $ok, $result);
		if ($ok) {
			return Response::ok(null, '删除成功');
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, FileGuard::errorOf($result, '删除失败'));
	}

	/** PUT /v1/user/files/name 重命名 */
	public function rename(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = FileGuard::normPath($request->input('path', ''));
		$old = trim((string)$request->input('oldname', ''));
		$new = trim((string)$request->input('newname', ''));
		if ($dir === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '目录格式错误！');
		}
		if (!FileGuard::checkName($old)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '原文件名格式错误！');
		}
		if (!FileGuard::checkName($new)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '新文件名格式错误！');
		}
		if ($old === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '错误！禁止重命名配置文件(.user.ini)！');
		}
		if ($new === '.user.ini') {
			return Response::fail(ErrorCode::FORBIDDEN, '错误！该文件(.user.ini)已存在！');
		}
		if ($old === $new) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '新名称与原名称相同！');
		}
		// cxname 内部含运行目录/域名绑定子目录保护
		$result = NodeContext::api()->cxname([FileGuard::base(), $dir, $old, $new]);
		$ok = FileGuard::isOk($result);
		$this->log('重命名', '将' . $old . '重命名为' . $new, $ok, $result);
		if ($ok) {
			return Response::ok(null, '重命名成功');
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, FileGuard::errorOf($result, '重命名失败'));
	}

	private function user(): string
	{
		return (string)(NodeContext::host()['user'] ?? '');
	}

	private function log(string $type, string $content, bool $ok, mixed $result): void
	{
		logjl($this->user(), $type, $content, $ok ? '操作成功' : '操作失败：' . FileGuard::errorOf($result, '未知错误'), Db::instance());
	}
}
