<?php

namespace MNBT\Installer;

use MNBT\Database\Connection;

/**
 * 数据库步骤（R23）：连接测试与参数保存
 *
 * 只把连接参数存入安装状态，不写 config.php——配置与加密密钥统一由完成步骤生成，
 * 写了一半的安装不会在站点根留下半成品配置。
 */
final class DatabaseStep
{
	/**
	 * 校验表单、测试连接、保存参数到安装状态
	 * 返回 ['ok'=>bool,'msg'=>string,'data'=>array]；data.in_table 供前端切换升级/修复面板
	 */
	public static function save(InstallerState $state, array $post): array
	{
		$host = trim((string)($post['db_host'] ?? ''));
		$port = trim((string)($post['db_port'] ?? ''));
		$user = (string)($post['db_user'] ?? '');
		$pwd = (string)($post['db_pwd'] ?? '');
		$name = trim((string)($post['db_name'] ?? ''));
		if ($host === '' || $port === '' || $user === '' || $name === '') {
			return ['ok' => false, 'msg' => '保存错误，请确保每项都不为空', 'data' => null];
		}
		if (!preg_match('/^\d{1,5}$/', $port)) {
			return ['ok' => false, 'msg' => '数据库端口格式不正确', 'data' => null];
		}
		$dbconfig = ['host' => $host, 'port' => (int)$port, 'user' => $user, 'pwd' => $pwd, 'dbname' => $name];

		// config.php 除了数据库配置还存着 $mnbt_secret_key：install.lock 丢了但站点还活着时，
		// 走完这一步会把旧密钥覆盖掉，库里全部 enc1: 密文（节点密钥、主机密码、邮箱授权码）当场永久解不开。
		// 所以已存在就不写，要重装请先把文件删除或改名——这是运维的动作，不是我们替运维猜。
		if (is_file($state->root() . '/config.php')) {
			return ['ok' => false, 'msg' => '站点根目录已存在 config.php，说明这台机器已经安装过。继续写入会覆盖原数据库配置和加密密钥 $mnbt_secret_key，库里以 enc1: 存储的宝塔节点密钥、主机密码、邮箱授权码将永久无法解密。请退出安装向导；确实要全新重装，请先在服务器上删除或改名 config.php 再重新提交。', 'data' => null];
		}

		try {
			$db = Connection::pdo($dbconfig);
		} catch (\RuntimeException $e) {
			$enumMsg = [
				2002 => '连接数据库失败，数据库地址填写错误！',
				1045 => '连接数据库失败，数据库用户名或密码填写错误！',
				1049 => '连接数据库失败，数据库名不存在！',
			];
			$errno = (int)$e->getCode();
			$msg = $enumMsg[$errno] ?? ('[' . $errno . '] ' . $e->getMessage());
			return ['ok' => false, 'msg' => $msg, 'data' => null];
		}

		$state->setDbconfig($dbconfig);
		$state->markDone('database');

		// 用 SHOW TABLES 获取全部表名，PHP 端忽略大小写比较；发现旧库则前端切升级/修复面板
		$inTable = false;
		$allTables = [];
		$dbError = '';
		$res = $db->query('SHOW TABLES');
		if ($res) {
			while ($row = $res->fetch(\PDO::FETCH_NUM)) {
				$tbl = (string)($row[0] ?? '');
				$allTables[] = $tbl;
				if (strcasecmp($tbl, 'MN_config') === 0) $inTable = true;
			}
			$res->closeCursor();
		} else {
			$info = $db->errorInfo();
			$dbError = (string)($info[2] ?? '');
		}

		return ['ok' => true, 'msg' => '数据库信息保存成功', 'data' => [
			'in_table' => $inTable,
			'all_tables' => $allTables,
			'db_error' => $inTable ? '' : $dbError,
		]];
	}
}
