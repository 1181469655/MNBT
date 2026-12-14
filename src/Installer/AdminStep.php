<?php

namespace MNBT\Installer;

/**
 * 管理员步骤（R23）：管理员账号与密码强度校验、写入 MN_config
 */
final class AdminStep
{
	/** 校验账号与密码强度；返回 ['ok','msg','data'=>['admin_user','admin_pwd']] */
	public static function validate(string $adminUser, string $adminPwd): array
	{
		if ($adminUser === '') return ['ok' => false, 'msg' => '请填写管理员账号', 'data' => null];
		if (mb_strlen($adminUser) < 3 || mb_strlen($adminUser) > 50) {
			return ['ok' => false, 'msg' => '管理员账号长度需在 3～50 位', 'data' => null];
		}
		if (!preg_match('/^[a-zA-Z0-9_\x{4e00}-\x{9fa5}-]+$/u', $adminUser)) {
			return ['ok' => false, 'msg' => '管理员账号含非法字符', 'data' => null];
		}
		if (strlen($adminPwd) < 6 || strlen($adminPwd) > 64) {
			return ['ok' => false, 'msg' => '管理员密码长度需在 6～64 位', 'data' => null];
		}
		return ['ok' => true, 'msg' => '', 'data' => ['admin_user' => $adminUser, 'admin_pwd' => $adminPwd]];
	}

	/** 把管理员写入 MN_config；密码存 bcrypt 哈希，不落明文（V1.87 起安装即哈希） */
	public static function apply(\PDO $db, string $adminUser, string $adminPwd): void
	{
		$hash = password_hash($adminPwd, PASSWORD_DEFAULT);
		try {
			$st = $db->prepare("UPDATE `MN_config` SET `user`=?, `pwd`=? WHERE `id`='1'");
		} catch (\Throwable $e) {
			throw new \RuntimeException('写入管理员失败：' . $e->getMessage());
		}
		if (!$st) {
			$info = $db->errorInfo();
			throw new \RuntimeException('写入管理员失败：' . (string)($info[2] ?? ''));
		}
		try {
			$ok = $st->execute([$adminUser, $hash]);
		} catch (\Throwable $e) {
			$st->closeCursor();
			throw new \RuntimeException('写入管理员失败：' . $e->getMessage());
		}
		if (!$ok) {
			$info = $st->errorInfo();
			$st->closeCursor();
			throw new \RuntimeException('写入管理员失败：' . (string)($info[2] ?? ''));
		}
		$st->closeCursor();
	}
}
