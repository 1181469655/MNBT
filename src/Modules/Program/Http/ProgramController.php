<?php

namespace MNBT\Modules\Program\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Program\ProgramPackage;

/**
 * 一键部署程序列表与维护（R7：原 admin/api/cx.php 的 listbs / cxxgjl / cxsc / cxscxz）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 * 上传、导出、导入见 ProgramPackageController / ProgramImportController。
 */
final class ProgramController
{
	/** GET /v1/admin/programs 程序列表 */
	public function index(array $params, array $ctx): Response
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
			$path = ProgramPackage::resolvePath((string)($row['cxwz'] ?? ''));
			$row['cxdx'] = sprintf('%.2f ', (is_file($path) ? (int)filesize($path) : 0) / 1048576);
			$src = json_decode((string)($row['src'] ?? '[]'), true);
			$mapped = [];
			if (is_array($src)) {
				foreach ($src as $item) {
					if (is_scalar($item)) {
						$mapped[] = ProgramPackage::srcUrl((string)$item);
					}
				}
			}
			$row['src'] = json_encode($mapped, 256);
			$fn_cz = json_decode((string)($row['pz'] ?? ''), true);
			if (is_array($fn_cz)) {
				foreach ($fn_cz as $key => $item) {
					$cz = (string)($item['cz'] ?? '');
					if ($cz === 'setwj' || $cz === 'setwjt') {
						$tpl = ProgramPackage::resolvePath((string)($item['nr'] ?? ''));
						$fn_cz[$key]['nr'] = (string)@file_get_contents($tpl);
					}
				}
				$row['pz'] = json_encode($fn_cz, 256);
			}
		}
		unset($row);
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** PUT /v1/admin/programs/{id} 修改程序（含安装配置项文件重写） */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (string)($params['id'] ?? '');
		$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
		if (!is_array($row)) {
			return Response::fail(ErrorCode::NOT_FOUND, '修改失败！');
		}

		$fn_cz = $request->input('czf', []);
		if (!is_array($fn_cz)) {
			$fn_cz = [];
		}
		$dirName = ProgramPackage::dirName((string)($row['cxwz'] ?? ''));
		if ($fn_cz && ($dirName === '' || !ProgramPackage::isValidName($dirName))) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '程序目录异常，无法写入配置文件');
		}
		$configDir = ProgramPackage::baseDir() . $dirName . '/setwj';
		$storagePrefix = 'runtime/upload/' . $dirName . '/';
		foreach ($fn_cz as $key => $item) {
			$cz = (string)($item['cz'] ?? '');
			if ($cz !== 'setwj' && $cz !== 'setwjt') {
				continue;
			}
			// 键名直接用于写盘路径，按仓库既有标识符白名单校验，非法则整体拒绝
			// 用 \z 而非 $，避免结尾换行符绕过（如 "abc\n"）
			if (!preg_match('/^[a-zA-Z0-9_\-]+\z/', (string)$key)) {
				return Response::fail(ErrorCode::VALIDATION_FAILED, '配置项标识名非法：仅允许字母、数字、下划线与短横线');
			}
			$file = $configDir . '/' . $key . '.setwj';
			@unlink($file);
			if (!is_dir($configDir)) {
				@mkdir($configDir);
			}
			file_put_contents($file, (string)($item['nr'] ?? ''));
			$fn_cz[$key]['nr'] = $storagePrefix . 'setwj/' . $key . '.setwj';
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
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '修改失败！');
		}
		return Response::ok(null, '修改成功');
	}

	/** DELETE /v1/admin/programs/{id} 删除程序及其程序包目录 */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (string)($params['id'] ?? '');
		$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
		$dirName = is_array($row) ? ProgramPackage::dirName((string)($row['cxwz'] ?? '')) : '';
		ProgramPackage::remove($dirName);
		if (!Db::execute('DELETE FROM MN_bs WHERE id=? limit 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		return Response::ok(null, '删除成功');
	}

	/** DELETE /v1/admin/programs?idsz[]=1&idsz[]=2 批量删除 */
	public function destroyBatch(array $params, array $ctx): Response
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
		return Response::ok(['deleted' => $deleted, 'codr' => $failed]);
	}
}
