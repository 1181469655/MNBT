<?php

namespace MNBT\Modules\Files\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;

/**
 * 后台文件下载（R7：原 admin/wjxz.php）
 *
 * 三个下载源：一键部署程序包（MN_bs.cxwz）、文件导出包（filecx/export_file.zip）、
 * 魔方对接插件包（源码目录动态打包，失败回退静态包）。
 * 输出是二进制流而非 JSON，故由控制器直接写响应头后 return true。
 */
final class DownloadController
{
	/** GET /v1/admin/files/download/program 一键部署程序包 */
	public function program(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [(string)$request->input('id', '')]);
		if (!is_array($row)) {
			echo '文件不存在';
			return true;
		}
		return $this->download((string)($row['cxwz'] ?? ''), (string)($row['name'] ?? 'program') . '.zip');
	}

	/** GET /v1/admin/files/download/export 文件导出包 */
	public function export(array $params, array $ctx): bool
	{
		return $this->download(ROOT . 'filecx/export_file.zip', 'export_file' . mt_rand(10, 100) . '.zip');
	}

	/** GET /v1/admin/files/download/addon 对接插件包（ne=sw 为 swapidc，其余为魔方） */
	public function addon(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		if ((string)$request->input('ne', '') === 'sw') {
			return $this->download(ROOT . 'admin/mnbt/mnbt.sw.zip', 'mnbt_swapidc.zip');
		}
		// 魔方对接插件：优先从源码目录动态打包（mnbthost 虚拟主机 + mnbtdocker Docker），
		// 保证下载到的始终是当前版本；ZipArchive 不可用或打包失败时回退旧静态包
		$zipPath = ROOT . 'filecx/mnbt_mofang.zip';
		$built = $this->buildMofangPackage($zipPath);
		return $this->download($built ? $zipPath : ROOT . 'admin/mnbt/mnbt.mr.zip', 'mnbt_mofang.zip');
	}

	/** 把 mf_modules/servers 下的两个对接模块打成 zip */
	private function buildMofangPackage(string $zipPath): bool
	{
		if (!class_exists('ZipArchive')) {
			return false;
		}
		$zip = new \ZipArchive();
		if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			return false;
		}
		$hasFile = false;
		foreach (['mnbthost', 'mnbtdocker'] as $top) {
			$dir = ROOT . 'mf_modules/servers/' . $top;
			if (!is_dir($dir)) {
				continue;
			}
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $file) {
				if (!$file->isFile()) {
					continue;
				}
				$zip->addFile($file->getPathname(), $top . '/' . substr($file->getPathname(), strlen($dir) + 1));
				$hasFile = true;
			}
		}
		return $hasFile && $zip->close();
	}

	/** 流式输出文件；不存在时按旧文案提示 */
	private function download(string $file, string $fileName): bool
	{
		if ($file === '' || !is_file($file)) {
			echo '文件不存在';
			return true;
		}
		ob_clean();
		flush();
		header('Content-Description: File Transfer');
		header('Content-Type: application/force-download');
		header('Content-Length: ' . filesize($file));
		header('Content-Disposition: attachment; filename=' . $this->gbk($fileName));
		readfile($file);
		return true;
	}

	/** 下载文件名按 GBK 下发（沿用旧行为，中文文件名在旧版宝塔/浏览器上不乱码） */
	private function gbk(string $name): string
	{
		if (!function_exists('iconv')) {
			return $name;
		}
		$converted = @iconv('utf-8', 'gbk//IGNORE', $name);
		return is_string($converted) && $converted !== '' ? $converted : $name;
	}
}
