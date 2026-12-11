<?php

namespace MNBT\Database;

/**
 * 数据库连接工厂（安装器 / 修复 / 迁移共用）
 *
 * 与 MPHX/migrations.php 保持同一连接语义：关闭异常模式（query 返回 false 的旧
 * 语义）、utf8、清空会话 sql_mode。参数由调用方给定（安装期 config.php 尚未生成，
 * 不能走 Db 访问器），同参数连接在进程内复用。
 */
final class Connection
{
	/** @var array<string, \mysqli> 参数指纹 => 连接 */
	private static array $pool = [];

	/**
	 * 按参数建立 mysqli 连接；失败抛 RuntimeException（code 为 mysqli errno，可据此映射文案）
	 * @param array $dbconfig host/user/pwd/dbname/port
	 */
	public static function mysqli(array $dbconfig): \mysqli
	{
		$host = (string)($dbconfig['host'] ?? '');
		$user = (string)($dbconfig['user'] ?? '');
		$pwd = (string)($dbconfig['pwd'] ?? '');
		$dbname = (string)($dbconfig['dbname'] ?? '');
		$port = (int)($dbconfig['port'] ?? 0);
		if ($port <= 0) $port = 3306;

		$key = $host . '|' . $port . '|' . $user . '|' . $pwd . '|' . $dbname;
		if (isset(self::$pool[$key]) && self::$pool[$key] instanceof \mysqli && @self::$pool[$key]->ping()) {
			return self::$pool[$key];
		}
		if (!class_exists('mysqli')) {
			throw new \RuntimeException('服务器未启用 mysqli 扩展，无法连接数据库');
		}
		@mysqli_report(MYSQLI_REPORT_OFF);
		try {
			$db = @new \mysqli($host, $user, $pwd, $dbname, $port);
		} catch (\Throwable $e) {
			throw new \RuntimeException('连接数据库出错：' . $e->getMessage());
		}
		if (mysqli_connect_errno()) {
			throw new \RuntimeException('连接数据库出错：' . mysqli_connect_error(), mysqli_connect_errno());
		}
		$db->set_charset('utf8');
		$db->query("set sql_mode = ''");
		self::$pool[$key] = $db;
		return $db;
	}
}
