<?php

namespace MNBT\Database;

/**
 * 数据库访问器（R2）
 *
 * 持有现有全局 $DB（src/Database/Database.php 的 DB 实例），双向同步 $GLOBALS；
 * 新代码禁止 global $DB。R9 已将 class DB 合并为单一 PDO 封装（复用 Connection::pdo），
 * 本类背后的实现已切换为 PDO，调用方不变。
 */
final class Db
{
	/** 获取当前数据库连接实例（由 src/Kernel/Common.php 初始化） */
	public static function instance(): object
	{
		$db = $GLOBALS['DB'] ?? null;
		if (!$db) {
			throw new \RuntimeException('数据库连接尚未初始化');
		}
		return $db;
	}

	/** 预处理查询单行 */
	public static function row(string $sql, array $params = []): mixed
	{
		return self::instance()->get_row_prepare($sql, $params);
	}

	/** 预处理查询多行 */
	public static function all(string $sql, array $params = []): array
	{
		$rows = self::instance()->get_all_prepare($sql, $params);
		return is_array($rows) ? $rows : [];
	}

	/** 预处理执行写语句 */
	public static function execute(string $sql, array $params = []): bool
	{
		return (bool) self::instance()->query_prepare($sql, $params);
	}

	/** 预处理查询单列（如 count） */
	public static function column(string $sql, array $params = []): mixed
	{
		return self::instance()->count_prepare($sql, $params);
	}
}
