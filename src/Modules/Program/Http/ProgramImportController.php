<?php

namespace MNBT\Modules\Program\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Program\ProgramPackage;

/**
 * 一键部署程序的导入（R7：原 admin/api/cx.php 的 cxfiledru）
 *
 * 分片上传：fesw=已上传大小、zsize=总大小；未传完时在包络 data 中返回 completed=false 与 size，
 * 传完解压并按包内 mnbt_file_conf.json 落库。响应统一为 MNBT\Http\Response 包络。
 */
final class ProgramImportController
{
	/** POST /v1/admin/programs/import 分片上传 + 解压导入 */
	public function import(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$uploaded = (int)$request->input('fesw', 0);
		$total = (int)$request->input('zsize', 0);
		$file = $_FILES['file'] ?? null;

		$tmpPath = ProgramPackage::baseDir() . 'file_import_tmp';
		$zipPath = ProgramPackage::baseDir() . 'import_file.zip';
		if (is_dir($tmpPath)) {
			deldir($tmpPath);
		}
		if (!is_dir($tmpPath)) {
			@mkdir($tmpPath);
		}
		if ($uploaded === 0) {
			@unlink($zipPath);
		}
		// 分片累加写入同一个 zip，直到达到总大小
		if (!is_file($zipPath) || filesize($zipPath) < $total) {
			if (is_array($file) && is_file((string)$file['tmp_name'])) {
				file_put_contents($zipPath, (string)file_get_contents((string)$file['tmp_name']), FILE_APPEND | LOCK_EX);
				@unlink((string)$file['tmp_name']);
			}
		}
		$size = is_file($zipPath) ? (int)filesize($zipPath) : 0;
		if ($size > $total) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '抱歉，我们遇见了一个未知的错误！请重新导入！');
		}
		if ($size < $total) {
			// 上传未完成，通知继续上传
			return Response::ok(['completed' => false, 'size' => $size]);
		}

		$zip = new \ZipArchive();
		if ($zip->open($zipPath) !== true) {
			@unlink($zipPath);
			return Response::fail(ErrorCode::UNPROCESSABLE, '错误！压缩包打开失败！');
		}
		// 逐条解压并校验，防止 zip-slip（../ 段或绝对路径条目写到目标目录之外）
		$destReal = realpath($tmpPath);
		if ($destReal === false) {
			$zip->close();
			@unlink($zipPath);
			return Response::fail(ErrorCode::SERVER_ERROR, '错误！解压目标目录不存在！');
		}
		$count = $zip->numFiles;
		for ($i = 0; $i < $count; $i++) {
			$name = $zip->getNameIndex($i);
			if ($name === false || $name === '') {
				continue;
			}
			$entry = str_replace('\\', '/', $name);
			// 绝对路径、盘符路径或含控制字符的条目直接跳过
			if ($entry[0] === '/' || preg_match('#^[a-zA-Z]:/#', $entry) || preg_match('/[\x00-\x1F]/', $entry)) {
				continue;
			}
			$escaped = false;
			foreach (explode('/', $entry) as $seg) {
				if ($seg === '..') {
					$escaped = true;
					break;
				}
			}
			// 仅过滤字符串 ".." 不够，需按路径段拆分判断（如 a/../b）
			if ($escaped) {
				continue;
			}
			$zip->extractTo($tmpPath, $name);
			// 解压后再用 realpath 复核落点，防符号链接等绕过；前缀比较补分隔符，避免 dest 误配 destory
			$real = realpath($tmpPath . '/' . $entry);
			if ($real === false || ($real !== $destReal && strpos($real, $destReal . DIRECTORY_SEPARATOR) !== 0)) {
				if ($real !== false) {
					if (is_file($real)) {
						@unlink($real);
					} elseif (is_dir($real)) {
						@deldir($real);
					}
				}
				continue;
			}
		}
		$zip->close();
		@unlink($zipPath);

		$imported = array_values(array_diff(scandir($tmpPath) ?: [], ['.', '..']));
		$existing = scandir(ProgramPackage::baseDir()) ?: [];
		if (!$imported) {
			return Response::fail(ErrorCode::UNPROCESSABLE, '错误！导入文件不存在！');
		}

		$done = 0;
		$failed = 0;
		$onSale = (string)$request->input('sxj', '');
		foreach ($imported as $dirName) {
			if (in_array($dirName, $existing, true) || !ProgramPackage::isValidName($dirName)) {
				$failed++;
				continue;
			}
			$path = $tmpPath . '/' . $dirName;
			$confFile = $path . '/mnbt_file_conf.json';
			if (!is_file($confFile)) {
				$failed++;
				continue;
			}
			$decoded = json_decode((string)file_get_contents($confFile), true);
			$config = (is_array($decoded) && is_array($decoded['config'] ?? null)) ? $decoded['config'] : null;
			if (!is_array($config) || !$config) {
				$failed++;
				continue;
			}
			@unlink($confFile);

			$columns = [];
			$params = [];
			foreach ($config as $key => $value) {
				// 列名来自导入包，只接受标识符，避免拼出非法/注入的列名
				if (!preg_match('/^[a-zA-Z0-9_]+$/', (string)$key)) {
					continue;
				}
				if ($key === 'id') {
					$last = Db::row('SELECT * FROM MN_bs WHERE 1 order by id desc limit 1');
					$value = (int)(is_array($last) ? ($last['id'] ?? 0) : 0) + 1;
				}
				if ($key === 'qk') {
					$value = $onSale;
				}
				if ($key === 'name' && Db::row('SELECT * FROM MN_bs WHERE name=? limit 1', [(string)$value])) {
					$columns = [];
					break;
				}
				// 导入包的配置行可能携带旧站点路径（../filecx/... 或旧绝对路径），
				// 统一归一为新站点的根相对规范路径 runtime/upload/<dirName>/...
				$prefix = 'runtime/upload/' . $dirName . '/';
				if ($key === 'cxwz' && is_scalar($value)) {
					$base = basename(str_replace('\\', '/', (string)$value));
					$value = $base !== '' ? $prefix . $base : $value;
				} elseif ($key === 'src') {
					$items = is_array($value) ? $value : json_decode((string)$value, true);
					if (!is_array($items)) {
						$items = [];
					}
					$mapped = [];
					foreach ($items as $item) {
						if (!is_scalar($item)) {
							continue;
						}
						$item = str_replace('\\', '/', (string)$item);
						if (preg_match('#^https?://#i', $item)) {
							$mapped[] = $item;
							continue;
						}
						$file = basename($item);
						if ($file !== '') {
							$mapped[] = $prefix . 'tp/' . $file;
						}
					}
					$value = json_encode($mapped, 256);
				} elseif ($key === 'pz') {
					$pz = is_array($value) ? $value : json_decode((string)$value, true);
					if (is_array($pz)) {
						foreach ($pz as $pk => $step) {
							if (!is_array($step)) {
								continue;
							}
							$cz = (string)($step['cz'] ?? '');
							if (($cz !== 'setwj' && $cz !== 'setwjt') || !isset($step['nr']) || !is_scalar($step['nr'])) {
								continue;
							}
							$file = basename(str_replace('\\', '/', (string)$step['nr']));
							if ($file !== '') {
								$pz[$pk]['nr'] = $prefix . 'setwj/' . $file;
							}
						}
						$value = json_encode($pz, 256);
					}
				}
				$columns[] = '`' . $key . '`';
				$params[] = $value;
			}
			if (!$columns || !$params) {
				$failed++;
				continue;
			}
			$sql = 'INSERT INTO `MN_bs` (' . implode(',', $columns) . ') VALUES ('
				. implode(',', array_fill(0, count($columns), '?')) . ')';
			if (!rename($path, ProgramPackage::baseDir() . $dirName)) {
				$failed++;
				continue;
			}
			if (Db::execute($sql, $params)) {
				$done++;
			} else {
				$failed++;
				ProgramPackage::remove($dirName);
			}
		}
		if (is_dir($tmpPath)) {
			deldir($tmpPath);
		}
		return Response::ok(
			['completed' => true, 'imported' => $done, 'failed' => $failed],
			'导入成功<b>' . $done . '</b>个程序！导入失败<b class=\'text-danger\'>' . $failed . '</b>个程序！'
		);
	}
}
