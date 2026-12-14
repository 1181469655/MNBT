<?php

namespace MNBT\Installer;

/**
 * 站点步骤（R23）：站点名称 / 站长 QQ / 公告的校验与写入 MN_config
 *
 * URL / 端口 / 安装目录等站点配置（原 cf_up.php 内容）现写入 config.php 的 $mn_conf，
 * 由 FinishStep 生成；默认值统一从 SiteConfig::defaults() 取得。
 */
final class SiteStep
{
	/** 站点配置默认值（原 cf_up.php 结构，供安装器写入 config.php） */
	public static function defaultConfig(): array
	{
		return \MNBT\Support\SiteConfig::defaults();
	}

	/** 校验站点信息；返回 ['ok','msg','data'=>['site_name','site_qq','site_gg']] */
	public static function validate(string $siteName, string $siteQq, string $siteGg): array
	{
		$siteName = trim($siteName);
		if ($siteName === '') return ['ok' => false, 'msg' => '请填写控制面板名称', 'data' => null];
		if (mb_strlen($siteName) > 80) return ['ok' => false, 'msg' => '控制面板名称过长', 'data' => null];
		if ($siteQq !== '' && !preg_match('/^\d{5,15}$/', $siteQq)) {
			return ['ok' => false, 'msg' => 'QQ 号格式不正确', 'data' => null];
		}
		if (mb_strlen($siteGg) > 2000) return ['ok' => false, 'msg' => '网站公告过长', 'data' => null];
		return ['ok' => true, 'msg' => '', 'data' => [
			'site_name' => $siteName,
			'site_qq' => trim($siteQq),
			'site_gg' => trim($siteGg),
		]];
	}

	/** 把站点信息写入 MN_config（date 为安装日期） */
	public static function apply(\PDO $db, string $siteName, string $siteQq, string $siteGg, string $date): void
	{
		try {
			$st = $db->prepare("UPDATE `MN_config` SET `name`=?, `qqh`=?, `gg`=?, `date`=? WHERE `id`='1'");
		} catch (\Throwable $e) {
			throw new \RuntimeException('写入站点配置失败：' . $e->getMessage());
		}
		if (!$st) {
			$info = $db->errorInfo();
			throw new \RuntimeException('写入站点配置失败：' . (string)($info[2] ?? ''));
		}
		try {
			$ok = $st->execute([$siteName, $siteQq, $siteGg, $date]);
		} catch (\Throwable $e) {
			$st->closeCursor();
			throw new \RuntimeException('写入站点配置失败：' . $e->getMessage());
		}
		if (!$ok) {
			$info = $st->errorInfo();
			$st->closeCursor();
			throw new \RuntimeException('写入站点配置失败：' . (string)($info[2] ?? ''));
		}
		$st->closeCursor();
	}
}
