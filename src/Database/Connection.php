<?php

namespace MNBT\Database;

/**
 * 数据库连接工厂（安装器 / 升级 / 修复 / 迁移共用）
 *
 * R9：统一使用 PDO（pdo_mysql）作为唯一连接实现。与旧连接语义一致：
 * 关闭异常模式（query 返回 false 的旧语义）、utf8、清空会话 sql_mode。
 * 参数由调用方给定（安装期 config.php 尚未生成，不能走 Db 访问器），
 * 同参数连接在进程内复用。
 */
final class Connection
{
	/** @var array<string, \PDO> 参数指纹 => 连接 */
	private static array $pool = [];

	/**
	 * 按参数建立 PDO 连接；失败抛 RuntimeException（code 为驱动 errno，可据此映射文案）
	 * @param array $dbconfig host/user/pwd/dbname/port
	 */
	public static function pdo(array $dbconfig): \PDO
	{
		$host = (string)($dbconfig['host'] ?? '');
		$user = (string)($dbconfig['user'] ?? '');
		$pwd = (string)($dbconfig['pwd'] ?? '');
		$dbname = (string)($dbconfig['dbname'] ?? '');
		$port = (int)($dbconfig['port'] ?? 0);
		if ($port <= 0) $port = 3306;

		$key = $host . '|' . $port . '|' . $user . '|' . $pwd . '|' . $dbname;
		if (isset(self::$pool[$key]) && self::$pool[$key] instanceof \PDO) {
			// PDO 没有 ping()，用轻量查询判断复用连接是否仍可用
			try {
				$probe = self::$pool[$key]->query('SELECT 1');
				if ($probe !== false) {
					if ($probe instanceof \PDOStatement) $probe->closeCursor();
					return self::$pool[$key];
				}
			} catch (\Throwable $e) {
				// 连接已失效，重建
			}
			unset(self::$pool[$key]);
		}
		if (!class_exists(\PDO::class) || !extension_loaded('pdo_mysql')) {
			throw new \RuntimeException('服务器未启用 pdo_mysql 扩展，无法连接数据库');
		}
		$dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname . ';charset=utf8';
		$options = [
			\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT,
			\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
			\PDO::ATTR_EMULATE_PREPARES => false,
			\PDO::ATTR_STRINGIFY_FETCHES => true,
		];
		try {
			$db = new \PDO($dsn, $user, $pwd, $options);
		} catch (\PDOException $e) {
			$errno = 0;
			if (isset($e->errorInfo[1]) && $e->errorInfo[1] !== null) {
				$errno = (int)$e->errorInfo[1];
			}
			if ($errno === 0) {
				if (preg_match('/\[(\d+)\]/', $e->getMessage(), $m)) {
					$errno = (int)$m[1];
				} elseif (is_numeric($e->getCode())) {
					$errno = (int)$e->getCode();
				}
			}
			throw new \RuntimeException('连接数据库出错：' . $e->getMessage(), $errno, $e);
		} catch (\Throwable $e) {
			throw new \RuntimeException('连接数据库出错：' . $e->getMessage());
		}
		$db->query("set sql_mode = ''");
		self::$pool[$key] = $db;
		return $db;
	}
}
