<?php

namespace MNBT\Installer;

use MNBT\Database\Connection;

/**
 * Schema 步骤（R23）：建表 / 升级补齐 / 修复 / 迁移游标播种
 *
 * - 全新安装只读 database/schema.sql（初始结构的唯一来源），安装器不内联 DDL；
 * - repair / upgrade 模式读取 database/ 下随包的补齐 SQL 与增量列定义，只补缺失项；
 * - 语句执行容忍"对象已存在"类错误码（与迁移引擎一致），中断重跑幂等；
 * - 非 skip 模式成功后把迁移游标 MN_dbver 播种到当前版本。
 */
final class SchemaStep
{
	/** 与 src/Database/Migrations.php 同一套容忍错误码：表/列/索引已存在、删除不存在的对象 */
	private const TOLERANT_ERRNO = [1050, 1060, 1061, 1826, 1091];

	/** 标准表清单（含 V1.83 Docker 集成四表、V1.85 迁移游标表 MN_dbver、V1.90 幂等键表） */
	public static function standardTables(): array
	{
		return [
			'MN_config', 'MN_log', 'MN_bt', 'MN_zj', 'MN_bs', 'MN_dd',
			'MN_monitor_task', 'MN_monitor_log', 'MN_notice_log',
			'MN_node', 'MN_node_task', 'MN_node_nonce',
			'MN_hostsec_word', 'MN_hostsec_policy', 'MN_hostsec_check',
			'MN_hostsec_match', 'MN_hostsec_action_log', 'MN_hostsec_whitelist',
			'MN_plugin', 'MN_plugin_option',
			'MN_docker_node', 'MN_docker_user', 'MN_docker_plan', 'MN_docker_order', 'MN_dbver',
			'MN_idempotency_keys', 'MN_open_key',
			'MN_domain_product', 'MN_dns_provider', 'MN_dns_record',
		];
	}

	/** 连接（参数来自安装状态） */
	private static function db(InstallerState $state): \PDO
	{
		return Connection::pdo($state->dbconfig());
	}

	/** 表是否存在（忽略大小写，兼容跨系统迁移场景） */
	private static function tableExists(\PDO $db, string $table): bool
	{
		$res = $db->query('SHOW TABLES');
		if (!$res) return false;
		$found = false;
		while ($row = $res->fetch(\PDO::FETCH_NUM)) {
			if (strcasecmp((string)($row[0] ?? ''), $table) === 0) {
				$found = true;
				break;
			}
		}
		$res->closeCursor();
		return $found;
	}

	/** 规范表名 → 实际表名映射（忽略大小写） */
	private static function tableCaseMap(\PDO $db, array $canonicalList): array
	{
		$map = [];
		$res = $db->query('SHOW TABLES');
		if (!$res) return $map;
		$existing = [];
		while ($row = $res->fetch(\PDO::FETCH_NUM)) {
			$existing[] = (string)($row[0] ?? '');
		}
		$res->closeCursor();
		foreach ($canonicalList as $canon) {
			foreach ($existing as $real) {
				if (strcasecmp($real, $canon) === 0) {
					$map[$canon] = $real;
					break;
				}
			}
		}
		return $map;
	}

	/** 读取表的全部列名（小写），表不存在返回空数组 */
	private static function tableColumns(\PDO $db, string $table): array
	{
		$cols = [];
		$res = $db->query("SHOW COLUMNS FROM `{$table}`");
		if (!$res) return $cols;
		while ($row = $res->fetch(\PDO::FETCH_ASSOC)) {
			$cols[] = strtolower((string)($row['Field'] ?? ''));
		}
		$res->closeCursor();
		return $cols;
	}

	/**
	 * 各版本增量列定义：数据文件 database/upgrade_columns.php（随发版追加，勿写死当前版本号），
	 * 实际表名传入闭包（兼容大小写迁移场景）；仅添加缺失列
	 */
	private static function upgradeColumns(string $config, string $zj, string $bt, string $dplan, string $duser): array
	{
		$fn = include dirname(__DIR__, 2) . '/database/upgrade_columns.php';
		if (!$fn instanceof \Closure) {
			throw new \RuntimeException('database/upgrade_columns.php 格式错误（应返回闭包）');
		}
		return $fn($config, $zj, $bt, $dplan, $duser);
	}

	/**
	 * 旧库检测（前端 check_upgrade 动作）：MN_config 是否存在、缺哪些表/列
	 */
	public static function detect(InstallerState $state): array
	{
		$db = self::db($state);
		$result = ['is_v179' => false, 'need_upgrade' => false, 'missing_tables' => [], 'missing_columns' => []];
		if (!self::tableExists($db, 'MN_config')) return $result;
		$result['is_v179'] = true;

		$res = $db->query('SHOW TABLES');
		$existing = [];
		if ($res) {
			while ($row = $res->fetch(\PDO::FETCH_NUM)) {
				$existing[] = strtolower((string)($row[0] ?? ''));
			}
			$res->closeCursor();
		}
		foreach (self::standardTables() as $tbl) {
			if (!in_array(strtolower($tbl), $existing, true)) {
				$result['need_upgrade'] = true;
				$result['missing_tables'][] = $tbl;
			}
		}

		$missing = [
			["SHOW COLUMNS FROM `MN_config` LIKE 'pay_methods'", 'MN_config.pay_methods'],
			["SHOW COLUMNS FROM `MN_bt` LIKE 'mrbts_php'", 'MN_bt.mrbts_php'],
			["SHOW COLUMNS FROM `MN_bt` LIKE 'wwwroot'", 'MN_bt.wwwroot'],
		];
		foreach ($missing as [$sql, $label]) {
			$res = $db->query($sql);
			$found = $res ? (bool)$res->fetch(\PDO::FETCH_NUM) : false;
			if ($res) $res->closeCursor();
			if (!$found) {
				$result['need_upgrade'] = true;
				$result['missing_columns'][] = $label;
			}
		}
		return $result;
	}

	/**
	 * 执行修复：补齐缺失的表（database/repair.sql）与缺失的列（增量列定义），不覆盖已有数据
	 * @return array ['ok'=>bool,'applied'=>int,'failed'=>int,'error'=>string,'tbl_map'=>array]
	 */
	public static function repair(InstallerState $state): array
	{
		$db = self::db($state);
		$applied = 0;
		$failed = 0;
		$error = '';

		// 规范名 → 实际名映射（兼容跨系统迁移后大小写不一致）
		$tblMap = self::tableCaseMap($db, self::standardTables());
		$skipExisting = static function ($q) use ($tblMap): bool {
			if (preg_match('/CREATE TABLE.*?`(\w+)`/', $q, $m)) {
				return isset($tblMap[$m[1]]); // 表已存在（任意大小写），跳过
			}
			return false;
		};
		$ok = self::execFile($db, $state->root() . '/database/repair.sql', $skipExisting, $applied, $failed, $error);

		// 补齐字段（使用实际表名，仅添加缺失列）
		$alterSqls = self::upgradeColumns(
			$tblMap['MN_config'] ?? 'MN_config',
			$tblMap['MN_zj'] ?? 'MN_zj',
			$tblMap['MN_bt'] ?? 'MN_bt',
			$tblMap['MN_docker_plan'] ?? 'MN_docker_plan',
			$tblMap['MN_docker_user'] ?? 'MN_docker_user',
		);
		foreach ($alterSqls as $tableName => $cols) {
			$existingCols = self::tableColumns($db, $tableName);
			if ($existingCols === []) continue; // 表不存在，repair_tables 已尝试创建
			foreach ($cols as $colName => $alterSql) {
				if (!in_array(strtolower($colName), $existingCols, true)) {
					if ($db->query($alterSql)) {
						$applied++;
					} else {
						$failed++;
						$info = $db->errorInfo();
						$error .= (string)($info[2] ?? '') . '<br/>';
					}
				}
			}
		}

		return ['ok' => ($ok && $failed === 0), 'applied' => $applied, 'failed' => $failed, 'error' => $error, 'tbl_map' => $tblMap];
	}

	/**
	 * 按 install_mode 执行结构变更
	 * - install：全新安装，只执行 database/schema.sql（初始结构唯一来源）
	 * - upgrade：旧库补齐（database/legacy/v179_to_v181.sql + database/repair.sql + 缺失列），保留数据
	 * - skip：只改配置不动表结构，要求旧表存在
	 * @return array ['ok'=>bool,'applied'=>int,'failed'=>int,'error'=>string]
	 */
	public static function run(InstallerState $state, string $mode): array
	{
		$db = self::db($state);
		$applied = 0;
		$failed = 0;
		$error = '';

		if ($mode === 'skip') {
			if (!self::tableExists($db, 'MN_config')) {
				return ['ok' => false, 'applied' => 0, 'failed' => 0, 'error' => '未检测到已有数据表，无法跳过导入，请勾选强制重装或检查数据库'];
			}
			return ['ok' => true, 'applied' => 0, 'failed' => 0, 'error' => ''];
		}

		if ($mode === 'upgrade') {
			// 1. 运行 V1.79→V1.81 升级脚本（脚本已幂等化，1.81 库上重跑安全）
			self::execFile($db, $state->root() . '/database/legacy/v179_to_v181.sql', null, $applied, $failed, $error);
			// 2. 补齐缺失的表与字段（含 V1.83 Docker 四表 + 增量列）
			$rep = self::repair($state);
			$applied += $rep['applied'];
			$failed += $rep['failed'];
			$error .= $rep['error'];
		} else {
			// 全新安装：初始结构只来自 database/schema.sql
			self::execFile($db, $state->root() . '/database/schema.sql', null, $applied, $failed, $error);
		}

		if ($failed !== 0) {
			return ['ok' => false, 'applied' => $applied, 'failed' => $failed, 'error' => $error];
		}
		self::seedCursor($state);
		return ['ok' => true, 'applied' => $applied, 'failed' => 0, 'error' => ''];
	}

	/**
	 * 迁移链基线播种：结构已带到当前版本，把游标 MN_dbver 抬到 $WEBQB，
	 * 之后在线更新只跑更高版本的增量、不重放历史迁移。播种失败不阻断安装。
	 */
	public static function seedCursor(InstallerState $state): void
	{
		if (!function_exists('mnbt_migrations_seed')) return; // src/Database/Migrations.php 由入口加载
		$err = '';
		mnbt_migrations_seed($state->dbconfig(), $state->targetVersion(), $err);
	}

	/**
	 * 顺序执行 SQL 文件；容忍"对象已存在"类错误码（中断重跑幂等），其余按失败累计
	 * @param callable|null $skipCheck 每条语句的跳过判定（如 CREATE TABLE 已存在）
	 */
	private static function execFile(\PDO $db, string $file, ?callable $skipCheck, int &$applied, int &$failed, string &$error): bool
	{
		$sql = @file_get_contents($file);
		if ($sql === false || trim($sql) === '') {
			$error .= '无法读取 SQL 文件：' . $file . '<br/>';
			return false;
		}
		foreach (explode(';', $sql) as $q) {
			$q = trim($q);
			if ($q === '') continue;
			if ($skipCheck && $skipCheck($q)) continue;
			$res = $db->query($q);
			if ($res !== false) {
				if ($res instanceof \PDOStatement) $res->closeCursor();
				$applied++;
				continue;
			}
			$info = $db->errorInfo();
			$errno = (int)($info[1] ?? 0);
			if (in_array($errno, self::TOLERANT_ERRNO, true)) {
				$applied++; // 幂等：对象已存在，跳过
				continue;
			}
			$failed++;
			$error .= (string)($info[2] ?? '') . '<br/>';
		}
		return $failed === 0;
	}
}
