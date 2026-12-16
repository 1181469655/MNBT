<?php

namespace MNBT\Modules\Files\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\Program\ProgramPackage;

/**
 * 后台文件下载（R7：原 admin/wjxz.php）
 *
 * 三个下载源：一键部署程序包（MN_bs.cxwz，经 ProgramPackage 解析历史/当前路径）、
 * 文件导出包（runtime/upload/export_file.zip）、魔方对接插件包（integrations 下两份
 * mnbthost 源码目录动态打包，失败回退静态包）。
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
		$source = ProgramPackage::resolvePath((string)($row['cxwz'] ?? ''));
		return $this->download($source, (string)($row['name'] ?? 'program') . '.zip');
	}

	/** GET /v1/admin/files/download/export 文件导出包 */
	public function export(array $params, array $ctx): bool
	{
		return $this->download(ProgramPackage::baseDir() . 'export_file.zip', 'export_file' . mt_rand(10, 100) . '.zip');
	}

	/** GET /v1/admin/files/download/addon 对接插件包（ne=sw 为 swapidc，其余为魔方） */
	public function addon(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		if ((string)$request->input('ne', '') === 'sw') {
			return $this->download(ROOT . 'admin/mnbt/mnbt.sw.zip', 'mnbt_swapidc.zip');
		}
		// 魔方对接插件：优先从源码目录动态打包（新老魔方各一份 mnbthost），
		// 保证下载到的始终是当前版本；ZipArchive 不可用或打包失败时回退旧静态包
		$zipPath = ProgramPackage::baseDir() . 'mnbt_mofang.zip';
		$built = $this->buildMofangPackage($zipPath);
		return $this->download($built ? $zipPath : ROOT . 'admin/mnbt/mnbt.mr.zip', 'mnbt_mofang.zip');
	}

	/** 把 integrations 下新老魔方两份 mnbthost 模块打成 zip */
	private function buildMofangPackage(string $zipPath): bool
	{
		if (!class_exists('ZipArchive')) {
			return false;
		}
		$parent = dirname($zipPath);
		if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
			return false;
		}
		$zip = new \ZipArchive();
		if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			return false;
		}
		$sources = [
			'zjmf_finance/mnbthost' => ROOT . 'integrations/zjmf_finance/mnbthost',
			'ZJMF_CBAP/module/mnbthost' => ROOT . 'integrations/ZJMF_CBAP/module/mnbthost',
		];
		$hasFile = false;
		foreach ($sources as $top => $dir) {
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
