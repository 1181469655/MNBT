<?php

namespace MNBT\Installer;

/**
 * 安装器状态（R23）：路径解析、数据库参数、步骤完成标记
 *
 * 幂等与续跑的两条腿：
 * - 步骤完成标记落在 runtime/temp/install_state.json，中断后重进向导按已完成步骤跳过校验；
 * - 数据库参数先存状态文件，完成步骤才生成 config.php——写了一半的安装不会污染站点根。
 * 状态文件在 runtime/temp 下（deny-all + gitignore），重装删除 install.lock 后由向导重置。
 */
final class InstallerState
{
	/** @var array<string, bool> 步骤完成标记 */
	private array $state = [];

	private string $root;
	private string $installDir;
	private string $statePath;

	public function __construct(?string $root = null)
	{
		$this->root = rtrim($root ?? dirname(__DIR__, 2), '/\\');
		$this->installDir = $this->root . '/install';
		$this->statePath = $this->root . '/runtime/temp/install_state.json';
		$this->state = $this->load();
	}

	public function root(): string
	{
		return $this->root;
	}

	public function installDir(): string
	{
		return $this->installDir;
	}

	public function statePath(): string
	{
		return $this->statePath;
	}

	/** 站点是否已安装（install.lock 存在即视为已安装，重复安装被拦） */
	public function lockExists(): bool
	{
		return is_file($this->installDir . '/install.lock');
	}

	/**
	 * 当前目标版本号（与 MN_dbver 游标同一套整数），来源 src/Kernel/Version.php 的 $WEBQB
	 */
	public function targetVersion(): int
	{
		return (int)($GLOBALS['WEBQB'] ?? 0);
	}

	/**
	 * 数据库连接参数：优先取安装状态文件，回落到已存在的 config.php
	 * （install.lock 丢失但站点还活着的续跑场景）
	 */
	public function dbconfig(): array
	{
		if (isset($this->state['dbconfig']) && is_array($this->state['dbconfig'])) {
			return $this->state['dbconfig'];
		}
		$fromConfig = self::dbconfigFromConfigFile($this->root . '/config.php');
		if ($fromConfig !== []) {
			$this->setDbconfig($fromConfig);
			return $fromConfig;
		}
		return [];
	}

	/** 持久化数据库参数（只在 database 步骤连接测试通过后写入） */
	public function setDbconfig(array $dbconfig): void
	{
		$this->state['dbconfig'] = [
			'host' => (string)($dbconfig['host'] ?? ''),
			'port' => (int)($dbconfig['port'] ?? 0),
			'user' => (string)($dbconfig['user'] ?? ''),
			'pwd' => (string)($dbconfig['pwd'] ?? ''),
			'dbname' => (string)($dbconfig['dbname'] ?? ''),
		];
		$this->save();
	}

	public function markDone(string $step): void
	{
		$this->state['done'][$step] = true;
		$this->save();
	}

	public function isDone(string $step): bool
	{
		return !empty($this->state['done'][$step]);
	}

	/** 清空状态文件（重新安装入口调用） */
	public function reset(): void
	{
		$this->state = [];
		if (is_file($this->statePath)) @unlink($this->statePath);
	}

	private function load(): array
	{
		if (!is_file($this->statePath)) return [];
		$j = json_decode((string)@file_get_contents($this->statePath), true);
		return is_array($j) ? $j : [];
	}

	private function save(): void
	{
		$dir = dirname($this->statePath);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return;
		@file_put_contents($this->statePath, json_encode($this->state, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * 从已存在的 config.php 读 $dbconfig（隔离作用域 include，避免副作用）
	 * @return array 空数组表示读不到（文件不存在或不含 $dbconfig）
	 */
	public static function dbconfigFromConfigFile(string $file): array
	{
		if (!is_file($file)) return [];
		$dbconfig = [];
		$read = static function () use ($file, &$dbconfig): void {
			include $file;
		};
		try {
			$read();
		} catch (\Throwable $e) {
			return [];
		}
		return is_array($dbconfig) ? $dbconfig : [];
	}
}
