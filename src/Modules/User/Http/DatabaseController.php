<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端数据库备份与权限（R7：原 user/api/database.php）
 *
 * 响应统一为 MNBT\Http\Response 包络；宝塔侧异常映射为语义错误码。
 */
final class DatabaseController
{
	/** POST /v1/user/site/database/backups 备份指定数据库（受备份次数限制） */
	public function backup(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (string)$request->input('id', '');
		$user = (string)(NodeContext::host()['user'] ?? '');
		$host = Db::row('select * from MN_zj where user=?', [$user]);
		$quota = json_decode((string)($host['backup'] ?? ''), true) ?: [];
		$max = (int)($quota['max'] ?? 0);
		$used = (int)($quota['dq'] ?? 0);
		if ($used >= $max) {
			NodeContext::message('你的备份次数用完了');
		}

		$data = NodeContext::api()->Databaseadd($id) ?: [];
		$msg = (string)($data['msg'] ?? '');
		logjl($user, '数据库备份', '备份了ID为' . $id . '的数据库', $msg === '备份成功!' ? '备份成功' : '备份失败', Db::instance());
		if ($msg !== '备份成功!') {
			NodeContext::message('宝塔那边出现了一点小问题请联系开发人员判断错误', ErrorCode::UPSTREAM_ERROR);
		}
		$quota['dq'] = $used + 1;
		Db::execute('UPDATE `MN_zj` SET `backup` = ? WHERE `user` = ?', [json_encode($quota), $user]);
		return Response::ok(null, $msg);
	}

	/** DELETE /v1/user/site/database/backups/{id} 删除备份并回退已用次数 */
	public function destroyBackup(array $params, array $ctx): Response
	{
		$id = (string)($params['id'] ?? '');
		$user = (string)(NodeContext::host()['user'] ?? '');
		$data = NodeContext::api()->DatabaseDelete($id) ?: [];
		$msg = (string)($data['msg'] ?? '');
		logjl($user, '数据库备份', '删除了ID为' . $id . '的数据库备份', $msg === '删除成功' ? '删除成功' : '删除失败', Db::instance());
		if ($msg !== '删除成功') {
			NodeContext::message('宝塔那边出现了一点小问题请联系开发人员判断错误', ErrorCode::UPSTREAM_ERROR);
		}
		$row = Db::row('select * from MN_zj where user=?', [$user]);
		$quota = json_decode((string)($row['backup'] ?? ''), true) ?: [];
		$used = (int)($quota['dq'] ?? 0);
		$max = (int)($quota['max'] ?? 0);
		if ($used <= $max && $used > 0) {
			$quota['dq'] = $used - 1;
			Db::execute('UPDATE `MN_zj` SET `backup` = ? WHERE `user` = ?', [json_encode($quota), $user]);
		}
		return Response::ok(null, $msg);
	}

	/** GET /v1/user/site/database/backups/download 生成备份文件下载链接（返回 JSON URL，不直接输出文件流） */
	public function download(array $params, array $ctx): Response
	{
		require_once dirname(__DIR__, 4) . '/src/Support/DatabaseBackup.php';
		$request = $ctx['request'] ?? Request::current();
		$filename = trim((string)$request->input('filename', ''));
		if ($filename === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '备份文件不能为空');
		}
		$host = (array)(NodeContext::host() ?? []);
		$api = NodeContext::api();
		$list = $api->Databasebackuplist((string)($host['hxd'] ?? ''));
		$item = database_backup_find_item(database_backup_list_data($list), $filename);
		if (!$item) {
			return Response::fail(ErrorCode::NOT_FOUND, '备份文件不存在或无权限下载');
		}
		[$path, $name] = database_backup_split_file((string)$item['filename']);
		if ($path === '' || $name === '') {
			return Response::fail(ErrorCode::SERVER_ERROR, '备份文件路径异常');
		}
		$downloadData = $api->wailkq($path, $name);
		$token = database_backup_extract_download_token($downloadData);
		if ($token === '') {
			$message = is_array($downloadData) && isset($downloadData['msg']) && is_scalar($downloadData['msg'])
				? (string)$downloadData['msg']
				: '获取下载链接失败';
			return Response::fail(ErrorCode::UPSTREAM_ERROR, $message !== '' ? $message : '获取下载链接失败');
		}
		$node = (array)(NodeContext::node() ?? []);
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		$url = database_backup_build_download_url(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			$token
		);
		logjl((string)($host['user'] ?? ''), '数据库备份', '下载数据库备份' . $item['filename'], '获取下载链接成功', Db::instance());
		return Response::ok(['url' => $url], '获取下载链接成功');
	}

	/** POST /v1/user/site/database/backups/restore 还原备份 */
	public function restore(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$filename = trim((string)$request->input('filename', ''));
		$dbUser = trim((string)$request->input('user', ''));
		$data = NodeContext::api()->Databaserestore($filename, $dbUser) ?: [];
		$msg = (string)($data['msg'] ?? '');
		$ok = array_key_exists('status', $data)
			? in_array($data['status'], [true, 'true', 1, '1'], true)
			: ($msg === '' || str_contains($msg, '成功'));
		logjl(
			(string)(NodeContext::host()['user'] ?? ''),
			'数据库备份',
			'恢复了数据库备份' . $filename,
			$ok ? '恢复成功' : '恢复失败',
			Db::instance()
		);
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '恢复失败');
	}

	/** PUT /v1/user/site/database/access 设置数据库访问权限 */
	public function access(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$host = (array)(NodeContext::host() ?? []);
		$data = NodeContext::api()->SetDatabaseAccess(
			(string)($host['sqluser'] ?? ''),
			(string)$request->input('dataAccess', '')
		) ?: [];
		$msg = (string)($data['msg'] ?? '');
		$ok = !array_key_exists('status', $data)
			|| in_array($data['status'], [true, 'true', 1, '1'], true);
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '操作失败');
	}

	/** DELETE /v1/user/site/database/tables 清空库内所有表 */
	public function truncateAll(array $params, array $ctx): Response
	{
		$host = (array)(NodeContext::host() ?? []);
		$dbUser = (string)($host['sqluser'] ?? '');
		$conn = null;
		if (extension_loaded('pdo_mysql')) {
			try {
				$conn = new \PDO(
					'mysql:host=localhost;dbname=' . $dbUser . ';charset=utf8',
					$dbUser,
					mnbt_secret_decrypt((string)($host['sqlpass'] ?? '')),
					[
						\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
						\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_NUM,
					]
				);
			} catch (\Throwable $e) {
				$conn = null;
			}
		}
		if (!$conn) {
			NodeContext::message('数据库连接失败请联系开发人员', ErrorCode::SERVER_ERROR);
		}
		$tables = [];
		$result = $conn->query('SHOW TABLES');
		if ($result instanceof \PDOStatement) {
			while ($row = $result->fetch(\PDO::FETCH_NUM)) {
				$tables[] = (string)($row[0] ?? '');
			}
			$result->closeCursor();
		}
		// 表名来自 SHOW TABLES，但 MySQL 表名可以包含反引号，统一加引号并转义内部反引号
		foreach ($tables as $table) {
			$conn->query('DROP TABLE IF EXISTS `' . str_replace('`', '``', $table) . '`');
		}
		$conn = null;
		logjl((string)($host['user'] ?? ''), '清空数据库', '清空了所有数据库表（共 ' . count($tables) . ' 张）', '清空成功', Db::instance());
		return Response::ok(null, '删除成功');
	}
}
