<?php

namespace MNBT\Installer;

use MNBT\Database\Connection;
use MNBT\Support\SiteConfig;

/**
 * 完成步骤（R23）：生成 config.php（数据库配置 + 加密密钥 + 站点配置 $mn_conf）、写 install.lock、安装完成自动校验
 */
final class FinishStep
{
	/**
	 * 生成 config.php：数据库配置（var_export 写入杜绝拼接注入）+ 全新 64 位 hex 加密密钥。
	 * 已存在则绝不动——重装会换密钥，库里全部 enc1: 密文当场永久解不开。
	 * @return string 空串成功，否则错误说明
	 */
	public static function writeConfig(InstallerState $state, string &$secret = ''): string
	{
		$root = $state->root();
		if (is_file($root . '/config.php')) return ''; // 已存在：不写，保护旧密钥

		$cfg = $state->dbconfig();
		if (($cfg['host'] ?? '') === '' || ($cfg['dbname'] ?? '') === '') {
			return '数据库配置缺失，无法生成 config.php';
		}
		$dbconfigOut = [
			'host' => (string)$cfg['host'],
			'port' => (int)($cfg['port'] ?? 3306),
			'user' => (string)$cfg['user'],
			'pwd' => (string)$cfg['pwd'],
			'dbname' => (string)$cfg['dbname'],
		];
		$secret = bin2hex(random_bytes(32)); // 密文密钥：宝塔密钥/数据库密码/邮箱授权码等加密存储用
		// 原 cf_up.php 的站点配置改写入 config.php 的 $mn_conf（P4-1b）
		$content = "<?php\n" . '/*数据库配置*/' . "\n" . '$dbconfig=' . var_export($dbconfigOut, true) . ";\n"
			. '/*加密密钥（64位hex），请勿泄露*/' . "\n" . '$mnbt_secret_key=' . var_export($secret, true) . ";\n"
			. '/*站点配置*/' . "\n" . '$mn_conf=' . var_export(SiteConfig::defaults(), true) . ";\n";
		if (@file_put_contents($root . '/config.php', $content) === false) {
			return 'config.php 写入失败，请检查站点根目录权限';
		}
		return '';
	}

	/** 写 install.lock；失败返回错误说明 */
	public static function writeLock(InstallerState $state): string
	{
		if (@file_put_contents($state->installDir() . '/install.lock', '安装锁') === false) {
			return 'install.lock 写入失败，请检查 install 目录权限';
		}
		return '';
	}

	/**
	 * 安装完成自动校验：管理员账号存在；非 skip 模式校验迁移游标 = 当前版本。
	 * @return array ['ok'=>bool,'msg'=>string]
	 */
	public static function verify(InstallerState $state, bool $checkCursor = true): array
	{
		try {
			$db = Connection::pdo($state->dbconfig());
		} catch (\RuntimeException $e) {
			return ['ok' => false, 'msg' => '完成校验失败：' . $e->getMessage()];
		}
		$res = $db->query("SELECT `user` FROM `MN_config` WHERE `id`='1'");
		$admin = $res ? $res->fetch(\PDO::FETCH_ASSOC) : false;
		if ($res) $res->closeCursor();
		if (!$admin || ($admin['user'] ?? '') === '') {
			return ['ok' => false, 'msg' => '完成校验失败：MN_config 中没有管理员账号'];
		}
		if ($checkCursor && function_exists('mnbt_migrations_cursor')) {
			$cursor = mnbt_migrations_cursor($db);
			if ($cursor < $state->targetVersion()) {
				return ['ok' => false, 'msg' => '完成校验失败：迁移游标（' . $cursor . '）低于当前版本（' . $state->targetVersion() . '）'];
			}
		}
		return ['ok' => true, 'msg' => ''];
	}
}
