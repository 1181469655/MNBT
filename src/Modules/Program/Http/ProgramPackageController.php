<?php

namespace MNBT\Modules\Program\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Program\ProgramPackage;

/**
 * 一键部署程序包的上传与导出（R7：原 admin/api/cx.php 的 cxtj / cxdc）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class ProgramPackageController
{
	/** 允许的源码包扩展名（与旧实现一致） */
	private const ALLOWED_EXT = ['zip', '7z', 'rar', 'gzip', 'jar'];

	/** POST /v1/admin/programs 新增程序（multipart：filecx 源码包字段名保持历史契约 + imgfile[] 截图） */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$name = trim((string)$request->input('cxname', ''));
		$intro = trim((string)$request->input('cxjs', ''));
		$price = (string)$request->input('cxrmb', '');
		$webSpace = (string)$request->input('cxwebkj', '');
		$sqlSpace = (string)$request->input('cxsqlkj', '');
		$alerts = (string)$request->input('alerts', '');
		$onSale = (string)$request->input('kg', '');
		$onSale = ($onSale === 'on' || $onSale === 'true') ? 'true' : 'false';

		$file = $_FILES['filecx'] ?? null;
		if ($name === '' || $intro === '' || $price === '' || $webSpace === '' || $sqlSpace === ''
			|| !is_array($file) || (string)($file['name'] ?? '') === ''
		) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '禁止留空');
		}

		$ext = strtolower((string)substr((string)strrchr((string)$file['name'], '.'), 1));
		if (!in_array($ext, self::ALLOWED_EXT, true)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '源码类型错误：目前仅支持zip,7z,rar,gzip,jar类型的压缩包');
		}
		// baseDir() 内部会递归创建 runtime/upload/
		$baseDir = ProgramPackage::baseDir();

		// 目录名取随机 8 位，重复则重试（最多 200 次）
		$date = (string)($GLOBALS['date'] ?? '');
		$dirName = '';
		for ($i = 0; $i < 200; $i++) {
			$candidate = substr(md5($date . mt_rand(16, 999) . $name . $intro . $price), mt_rand(0, 5), 8);
			if (!is_dir($baseDir . $candidate)) {
				$dirName = $candidate;
				break;
			}
		}
		if ($dirName === '') {
			return Response::fail(ErrorCode::SERVER_ERROR, '添加失败：无法分配程序目录');
		}

		$storagePrefix = 'runtime/upload/' . $dirName . '/';
		$packageDir = $baseDir . $dirName;
		@mkdir($packageDir);
		$srcFile = $packageDir . '/cxym.' . $ext;
		copy((string)$file['tmp_name'], $srcFile);
		@unlink((string)$file['tmp_name']);
		@mkdir($packageDir . '/tp');

		// 截图依次命名为 0,1,2…
		$images = [];
		$tmpNames = $_FILES['imgfile']['tmp_name'] ?? [];
		$fileNames = $_FILES['imgfile']['name'] ?? [];
		if (is_array($tmpNames)) {
			$index = 0;
			foreach ($tmpNames as $key => $tmp) {
				$extName = (string)substr((string)strrchr((string)($fileNames[$key] ?? ''), '.'), 1);
				$fileName = $index . '.' . $extName;
				$target = $packageDir . '/tp/' . $fileName;
				copy((string)$tmp, $target);
				@unlink((string)$tmp);
				$index++;
				$images[] = $storagePrefix . 'tp/' . $fileName;
			}
		}

		// 安装配置项的文件型字段落盘，路径回写进数组
		$fn_cz = $request->input('czf', []);
		if (!is_array($fn_cz)) {
			$fn_cz = [];
		}
		$configDir = $packageDir . '/setwj';
		foreach ($fn_cz as $key => $item) {
			$cz = (string)($item['cz'] ?? '');
			if ($cz !== 'setwj' && $cz !== 'setwjt') {
				continue;
			}
			// 键名将直接作为文件名写盘，按仓库既有标识符白名单校验
			// 用 \z 而非 $，避免结尾换行符绕过（如 "abc\n"）
			if (!preg_match('/^[a-zA-Z0-9_\-]+\z/', (string)$key)) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, '配置项标识名非法：仅允许字母、数字、下划线与短横线');
			}
			if (!is_dir($configDir)) {
				@mkdir($configDir);
			}
			$target = $configDir . '/' . $key . '.setwj';
			file_put_contents($target, (string)($item['nr'] ?? ''));
			$fn_cz[$key]['nr'] = $storagePrefix . 'setwj/' . $key . '.setwj';
		}

		$last = Db::row('SELECT * FROM MN_bs WHERE 1 order by id desc limit 1');
		$id = (int)(is_array($last) ? ($last['id'] ?? 0) : 0) + 1;
		$ok = Db::execute(
			'INSERT INTO `MN_bs` (`id`, `name`, `jc`, `src`, `date`, `cxwz`, `sxpz`, `tj`, `jg`, `inp`, `pz`, `alet`, `qk`)'
			. ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
			[
				$id,
				$name,
				$intro,
				json_encode($images, 256),
				(string)($GLOBALS['date'] ?? ''),
				$storagePrefix . 'cxym.' . $ext,
				json_encode([$webSpace, $sqlSpace]),
				json_encode([]),
				$price,
				json_encode($request->input('bdf', []), 256),
				json_encode($fn_cz, 256),
				$alerts,
				$onSale,
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '添加失败');
		}
		return Response::ok(null, '添加成功！');
	}

	/** POST /v1/admin/programs/export 打包导出选中程序（id 支持逗号串或数组） */
	public function export(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$ids = $request->input('id', []);
		if (is_string($ids)) {
			$ids = explode(',', $ids);
		}

		// 版本号写在包内配置里，安装向导据此判断兼容性
		$version = '';
		$blFile = dirname(__DIR__, 4) . '/src/Kernel/Version.php';
		if (is_file($blFile)) {
			include $blFile;
			$version = (string)($WEBQB ?? '');
		}

		$zipFile = ProgramPackage::baseDir() . 'export_file.zip';
		@unlink($zipFile);
		$done = 0;
		$failed = 0;
		foreach ((array)$ids as $id) {
			$id = trim((string)$id);
			if ($id === '') {
				continue;
			}
			$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
			if (!is_array($row)) {
				return Response::fail(ErrorCode::NOT_FOUND, '错误！程序不存在！');
			}
			$config = json_encode(['vs' => $version, 'config' => $row], 256);
			$dirName = ProgramPackage::dirName((string)($row['cxwz'] ?? ''));
			$result = zipfile(ProgramPackage::baseDir() . $dirName, $zipFile, '/', $config);
			if ((int)($result['code'] ?? 0) === 1) {
				$done++;
			} else {
				$failed++;
			}
		}
		return Response::ok(
			['done' => $done, 'failed' => $failed],
			'打包成功<b>' . $done . '</b>个程序，打包失败<b class=\'text-danger\'>' . $failed . '</b>个程序'
		);
	}
}
