<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端数据库备份与权限（R7：原 user/api/database.php）
 *
 * 阶段 1 保留旧响应形状：成功走 json_exit / json_exit_success，宝塔侧异常回
 * {"code":"宝塔那边出现了一点小问题请联系开发人员判断错误"}。
 */
final class DatabaseController
{
	/** POST /v1/user/site/database/backups 备份指定数据库（受备份次数限制） */
	public function backup(array $params, array $ctx): bool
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
			NodeContext::message('宝塔那边出现了一点小问题请联系开发人员判断错误');
		}
		$quota['dq'] = $used + 1;
		Db::execute('UPDATE `MN_zj` SET `backup` = ? WHERE `user` = ?', [json_encode($quota), $user]);
		json_exit($msg);
		return true;
	}

	/** DELETE /v1/user/site/database/backups/{id} 删除备份并回退已用次数 */
	public function destroyBackup(array $params, array $ctx): bool
	{
		$id = (string)($params['id'] ?? '');
		$user = (string)(NodeContext::host()['user'] ?? '');
		$data = NodeContext::api()->DatabaseDelete($id) ?: [];
		$msg = (string)($data['msg'] ?? '');
		logjl($user, '数据库备份', '删除了ID为' . $id . '的数据库备份', $msg === '删除成功' ? '删除成功' : '删除失败', Db::instance());
		if ($msg !== '删除成功') {
			NodeContext::message('宝塔那边出现了一点小问题请联系开发人员判断错误');
		}
		$row = Db::row('select * from MN_zj where user=?', [$user]);
		$quota = json_decode((string)($row['backup'] ?? ''), true) ?: [];
		$used = (int)($quota['dq'] ?? 0);
		$max = (int)($quota['max'] ?? 0);
		if ($used <= $max && $used > 0) {
			$quota['dq'] = $used - 1;
			Db::execute('UPDATE `MN_zj` SET `backup` = ? WHERE `user` = ?', [json_encode($quota), $user]);
		}
		json_exit($msg);
		return true;
	}

	/** GET /v1/user/site/database/backups/download 生成备份文件下载链接 */
	public function download(array $params, array $ctx): bool
	{
		require_once SYSTEM_ROOT . 'database_backup.function.php';
		$request = $ctx['request'] ?? Request::current();
		$filename = trim((string)$request->input('filename', ''));
		if ($filename === '') {
			json_exit_error('备份文件不能为空');
		}
		$host = (array)(NodeContext::host() ?? []);
		$api = NodeContext::api();
		$list = $api->Databasebackuplist((string)($host['hxd'] ?? ''));
		$item = database_backup_find_item(database_backup_list_data($list), $filename);
		if (!$item) {
			json_exit_error('备份文件不存在或无权限下载');
		}
		[$path, $name] = database_backup_split_file((string)$item['filename']);
		if ($path === '' || $name === '') {
			json_exit_error('备份文件路径异常');
		}
		$token = database_backup_extract_download_token($api->wailkq($path, $name));
		if ($token === '') {
			json_exit_error('获取下载链接失败');
		}
		$node = (array)(NodeContext::node() ?? []);
		$protocol = (string)($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		$url = database_backup_build_download_url(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			$token
		);
		logjl((string)($host['user'] ?? ''), '数据库备份', '下载数据库备份' . $item['filename'], '获取下载链接成功', Db::instance());
		json_exit_success('获取下载链接成功', ['url' => $url]);
		return true;
	}

	/** POST /v1/user/site/database/backups/restore 还原备份 */
	public function restore(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$filename = trim((string)$request->input('filename', ''));
		$dbUser = trim((string)$request->input('user', ''));
		$data = NodeContext::api()->Databaserestore($filename, $dbUser) ?: [];
		$msg = (string)($data['msg'] ?? '');
		logjl(
			(string)(NodeContext::host()['user'] ?? ''),
			'数据库备份',
			'恢复了数据库备份' . $filename,
			$msg === '备份成功!' ? '恢复成功' : '恢复失败',
			Db::instance()
		);
		json_exit($msg);
		return true;
	}

	/** PUT /v1/user/site/database/access 设置数据库访问权限 */
	public function access(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$host = (array)(NodeContext::host() ?? []);
		$data = NodeContext::api()->SetDatabaseAccess(
			(string)($host['sqluser'] ?? ''),
			(string)$request->input('dataAccess', '')
		) ?: [];
		json_exit((string)($data['msg'] ?? ''));
		return true;
	}

	/** DELETE /v1/user/site/database/tables 清空库内所有表 */
	public function truncateAll(array $params, array $ctx): bool
	{
		$host = (array)(NodeContext::host() ?? []);
		$dbUser = (string)($host['sqluser'] ?? '');
		$conn = mysqli_connect('localhost', $dbUser, mnbt_secret_decrypt((string)($host['sqlpass'] ?? '')), $dbUser);
		if (!$conn) {
			NodeContext::message('数据库连接失败请联系开发人员');
		}
		$tables = [];
		$result = mysqli_query($conn, 'SHOW TABLES');
		if ($result instanceof \mysqli_result) {
			while ($row = mysqli_fetch_array($result)) {
				$tables[] = (string)$row[0];
			}
		}
		// 表名来自 SHOW TABLES，但 MySQL 表名可以包含反引号，统一加引号并转义内部反引号
		foreach ($tables as $table) {
			mysqli_query($conn, 'DROP TABLE IF EXISTS `' . str_replace('`', '``', $table) . '`');
		}
		// 先记日志再输出：json_exit 会 exit，后面的 logjl 永远不会执行
		logjl((string)($host['user'] ?? ''), '清空数据库', '清空了所有数据库表（共 ' . count($tables) . ' 张）', '清空成功', Db::instance());
		json_exit('删除成功');
		return true;
	}
}
