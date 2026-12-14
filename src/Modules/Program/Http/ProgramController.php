<?php

namespace MNBT\Modules\Program\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\Program\ProgramPackage;

/**
 * 一键部署程序列表与维护（R7：原 admin/api/cx.php 的 listbs / cxxgjl / cxsc / cxscxz）
 *
 * 阶段 1 保留旧响应形状：列表为裸 {total,rows}，其余走 json_exit。
 * 上传、导出、导入见 ProgramPackageController / ProgramImportController。
 */
final class ProgramController
{
	/** GET /v1/admin/programs 程序列表 */
	public function index(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$sorting = strtoupper((string)$request->input('sortOrder', '')) === 'DESC' ? 'DESC' : 'ASC';
		$paixu = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$request->input('sort', 'id'));
		if ($paixu === '') {
			$paixu = 'id';
		}
		$limit = (int)$request->input('limit', 0);
		$offset = max(0, ((int)$request->input('page', 1) - 1) * $limit);

		$total = (int)Db::column('SELECT count(*) from MN_bs WHERE 1');
		$rows = Db::all('SELECT * FROM MN_bs order by ' . $paixu . ' ' . $sorting . ' LIMIT ' . $offset . ',' . $limit);
		foreach ($rows as &$row) {
			$path = (string)($row['cxwz'] ?? '');
			$row['cxdx'] = sprintf('%.2f ', (is_file($path) ? (int)filesize($path) : 0) / 1048576);
			$fn_cz = json_decode((string)($row['pz'] ?? ''), true);
			if (is_array($fn_cz)) {
				foreach ($fn_cz as $key => $item) {
					$cz = (string)($item['cz'] ?? '');
					if ($cz === 'setwj' || $cz === 'setwjt') {
						$fn_cz[$key]['nr'] = (string)@file_get_contents((string)($item['nr'] ?? ''));
					}
				}
				$row['pz'] = json_encode($fn_cz, 256);
			}
		}
		unset($row);
		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** PUT /v1/admin/programs/{id} 修改程序（含安装配置项文件重写） */
	public function update(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (string)($params['id'] ?? '');
		$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
		if (!is_array($row)) {
			json_exit('修改失败！');
		}

		$fn_cz = $request->input('czf', []);
		if (!is_array($fn_cz)) {
			$fn_cz = [];
		}
		$dirName = ProgramPackage::dirName((string)($row['cxwz'] ?? ''));
		if ($fn_cz && ($dirName === '' || !ProgramPackage::isValidName($dirName))) {
			json_exit_error('程序目录异常，无法写入配置文件');
		}
		$configDir = ProgramPackage::baseDir() . $dirName . '/setwj';
		foreach ($fn_cz as $key => $item) {
			$cz = (string)($item['cz'] ?? '');
			if ($cz !== 'setwj' && $cz !== 'setwjt') {
				continue;
			}
			// 键名直接用于写盘路径，按仓库既有标识符白名单校验，非法则整体拒绝
			// 用 \z 而非 $，避免结尾换行符绕过（如 "abc\n"）
			if (!preg_match('/^[a-zA-Z0-9_\-]+\z/', (string)$key)) {
				json_exit_error('配置项标识名非法：仅允许字母、数字、下划线与短横线');
			}
			$file = $configDir . '/' . $key . '.setwj';
			@unlink($file);
			if (!is_dir($configDir)) {
				@mkdir($configDir);
			}
			file_put_contents($file, (string)($item['nr'] ?? ''));
			$fn_cz[$key]['nr'] = $file;
		}

		$ok = Db::execute(
			'update `MN_bs` set `name` =?, `jc` =?, `jg` =?, `inp` =?, `sxpz` =?, `qk` =?, `pz`=?, `alet`=? where `id`=?',
			[
				trim((string)$request->input('cxname', '')),
				trim((string)$request->input('cxjc', '')),
				(string)$request->input('cxrmb', ''),
				json_encode($request->input('bdf', []), 256),
				json_encode([(string)$request->input('webkj', ''), (string)$request->input('sqlkj', '')]),
				(string)$request->input('cxkg', ''),
				json_encode($fn_cz, 256),
				(string)$request->input('alerts', ''),
				$id,
			]
		);
		json_exit($ok ? '修改成功' : '修改失败！');
		return true;
	}

	/** DELETE /v1/admin/programs/{id} 删除程序及其程序包目录 */
	public function destroy(array $params, array $ctx): bool
	{
		$id = (string)($params['id'] ?? '');
		$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
		$dirName = is_array($row) ? ProgramPackage::dirName((string)($row['cxwz'] ?? '')) : '';
		ProgramPackage::remove($dirName);
		json_exit(Db::execute('DELETE FROM MN_bs WHERE id=? limit 1', [$id]) ? '删除成功' : '删除失败');
		return true;
	}

	/** DELETE /v1/admin/programs?idsz[]=1&idsz[]=2 批量删除 */
	public function destroyBatch(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$ids = $request->input('idsz', []);
		if (is_string($ids)) {
			$ids = explode(',', $ids);
		}

		$deleted = 0;
		$failed = 0;
		foreach ((array)$ids as $id) {
			$id = trim((string)$id);
			if ($id === '') {
				$failed++;
				continue;
			}
			$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
			if (!Db::execute('DELETE FROM MN_bs WHERE id=? limit 1', [$id])) {
				$failed++;
				continue;
			}
			ProgramPackage::remove(is_array($row) ? ProgramPackage::dirName((string)($row['cxwz'] ?? '')) : '');
			$deleted++;
		}
		json_exit($deleted, ['codr' => $failed]);
		return true;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
