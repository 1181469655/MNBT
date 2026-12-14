<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端站点用量与增强（R7：原 user/api/site.php 的 sqldr / sxsyxx / setgzip）
 *
 * 响应统一为 MNBT\Http\Response 包络，保留旧判定口径（空间超限即停站、停 FTP）。
 */
final class SiteUsageController
{
	/** POST /v1/user/site/import-sql 导入站点目录下的 .sql 文件 */
	public function importSql(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$dir = (string)$request->input('path', '');
		$name = (string)$request->input('filename', '');
		if (substr($dir, 0, 1) !== '/') {
			NodeContext::message('目录格式错误！', ErrorCode::VALIDATION_FAILED);
		}
		if (strpos($name, '/') !== false) {
			NodeContext::message('文件名格式错误！', ErrorCode::VALIDATION_FAILED);
		}
		if (substr(strtolower($name), -4, 4) !== '.sql') {
			NodeContext::message('错误！您导入的文件不是SQL文件！', ErrorCode::VALIDATION_FAILED);
		}
		$host = (array)(NodeContext::host() ?? []);
		$path = NodeContext::osPrefix() . (string)($host['sqldz'] ?? '') . $dir;
		$api = NodeContext::api();
		$listing = dirfiles(($api->GetLogshqwjlo($path) ?: [])['FILES'] ?? [], 'file');
		$file = false;
		foreach ((array)($listing['file'] ?? []) as $item) {
			if (($item['name'] ?? '') === $name) {
				$file = $item;
				break;
			}
		}
		if (!$file) {
			NodeContext::message('错误！文件不存在！', ErrorCode::NOT_FOUND);
		}
		$quota = json_decode((string)($host['hxb'] ?? ''), true) ?: [];
		$size = (int)round((int)($file['size'] ?? 0) / 1048576);
		$max = (float)($quota['max'] ?? 0);
		$used = (float)($quota['dq'] ?? 0);
		if ($size > $max) {
			NodeContext::message('错误！导入的文件大于您的最大可用数据库空间！', ErrorCode::BUSINESS_REJECTED);
		}
		if ($max <= $used) {
			NodeContext::message('错误！您的数据库空间已满！', ErrorCode::BUSINESS_REJECTED);
		}
		if ($size > $max - $used) {
			NodeContext::message('错误！导入的文件大于您现在可用的数据库空间大小！请清除数据库空间至剩余' . $size . 'MB为止！', ErrorCode::BUSINESS_REJECTED);
		}
		$result = $api->drsql([$path . $name, (string)($host['sqluser'] ?? '')]) ?: [];
		$msg = (string)($result['msg'] ?? '');
		$ok = array_key_exists('status', $result)
			? in_array($result['status'], [true, 'true', 1, '1'], true)
			: ($msg === '' || str_contains($msg, '成功'));
		logjl((string)($host['user'] ?? ''), '导入SQL', '导入SQL文件' . $name, $ok ? '导入成功' : '导入失败', Db::instance());
		if ($ok) {
			return Response::ok(null, $msg);
		}
		return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : '导入失败');
	}

	/** POST /v1/user/site/refresh-usage 刷新网页空间 / 数据库空间 / 流量，超限即停站 */
	public function refreshUsage(array $params, array $ctx): Response
	{
		$host = (array)(NodeContext::host() ?? []);
		$id = (int)($host['id'] ?? 0);
		$webQuota = json_decode((string)($host['hxa'] ?? ''), true) ?: [];
		$sqlQuota = json_decode((string)($host['hxb'] ?? ''), true) ?: [];
		$trafficQuota = json_decode((string)($host['llmax'] ?? ''), true) ?: [];
		$api = NodeContext::api();
		$site = (string)($host['sqldz'] ?? '');

		// 网页空间：宝塔返回字节数，按 1024*1000 折算成 MB
		$web = $api->webkjjs(NodeContext::osPrefix() . $site) ?: [];
		$webQuota['dq'] = sprintf('%.2f', ((float)($web['size'] ?? 0)) / (1024 * 1000));
		Db::execute('update `MN_zj` set `hxa` =? where `id`=?', [json_encode($webQuota, 256), $id]);

		// 数据库空间：宝塔返回带单位字符串，统一折算成 MB
		$sqlData = $api->sqlkjhq((string)($host['sqluser'] ?? '')) ?: [];
		$raw = (string)($sqlData['data_size'] ?? '0');
		$unit = strtolower(substr($raw, -2));
		if ($unit === 'kb') {
			$sqlMb = (float)str_ireplace(substr($raw, -2), '', $raw);
		} elseif ($unit === 'mb') {
			$sqlMb = (float)str_ireplace(substr($raw, -2), '', $raw) * 1000;
		} elseif (substr(strtolower($raw), -1) === 'b') {
			$sqlMb = (float)preg_replace('/[^0-9.]/', '', $raw) / 1000;
		} else {
			$sqlMb = 0;
		}
		$sqlQuota['dq'] = sprintf('%.2f', $sqlMb / 1024);
		Db::execute('update `MN_zj` set `hxb` =? where `id`=?', [json_encode($sqlQuota, 256), $id]);

		// 流量：只累计上次统计点之后的新日志行
		$logData = $api->getlog($site) ?: [];
		$bytes = 0;
		if (($logData['status'] ?? false) && ($logData['msg'] ?? '') != '') {
			$latest = (string)($trafficQuota['statistics'] ?? '');
			foreach (explode(' - - ', (string)$logData['msg']) as $index => $line) {
				if ($index === 0) {
					continue;
				}
				preg_match('/\[(.*?)\]/', $line, $ts);
				if (!($ts[1] ?? '')) {
					continue;
				}
				if ($latest !== '' && $ts[1] <= $latest) {
					continue;
				}
				$cols = explode(' ', $line);
				if (!isset($cols[6]) || !is_numeric($cols[6])) {
					continue;
				}
				$bytes += (float)$cols[6];
				if ($ts[1] > $latest) {
					$latest = $ts[1];
				}
			}
			if ($latest !== '') {
				$trafficQuota['statistics'] = $latest;
			}
		}
		$trafficQuota['dq'] = ((float)($trafficQuota['dq'] ?? 0)) + $bytes;
		Db::execute('update `MN_zj` set `llmax` =? where `id`=?', [json_encode($trafficQuota, 256), $id]);

		// 未定义 max/dq 时按 0，避免 PHP8 Warning→Exception 导致 500
		$inQuota = ((float)($trafficQuota['dq'] ?? 0) <= (float)($trafficQuota['max'] ?? 0) * 1024 * 1024 * 1024)
			&& ((float)($webQuota['dq'] ?? 0) <= (float)($webQuota['max'] ?? 0))
			&& ((float)($sqlQuota['dq'] ?? 0) <= (float)($sqlQuota['max'] ?? 0));
		if ($inQuota) {
			$api->qdweb((string)($host['btid'] ?? ''), $site);
			$api->ftpxg((string)($host['ftpid'] ?? ''), (string)($host['user'] ?? ''), '1');
		} else {
			$api->ztweb((string)($host['btid'] ?? ''), $site);
			$api->ftpxg((string)($host['ftpid'] ?? ''), (string)($host['user'] ?? ''), '0');
		}
		return Response::ok(null, '刷新成功！');
	}

	/** PUT /v1/user/site/gzip 开启 / 关闭 Gzip 压缩 */
	public function gzip(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$action = $request->input('action', $request->input('status', ''));
		$api = NodeContext::api();
		$site = NodeContext::site();
		if ($action === 'off' || $action === '0' || $action === 0 || $action === false) {
			$result = $api->remove_gzip_status($site) ?: [];
		} else {
			$level = (int)$request->input('level', 6);
			if ($level < 1 || $level > 9) {
				$level = 6;
			}
			$minLen = trim((string)$request->input('min_len', '1k'));
			if ($minLen === '') {
				$minLen = '1k';
			}
			$types = trim((string)$request->input(
				'types',
				'text/plain application/javascript application/x-javascript text/javascript text/css application/xml'
					. ' application/json image/jpeg image/gif image/png font/ttf font/otf image/svg+xml'
					. ' application/xml+rss text/x-js'
			));
			$result = $api->set_gzip($site, $types, (string)$level, $minLen) ?: [];
		}
		$ok = isset($result['status']) && ($result['status'] === true || $result['status'] === 'true');
		$user = (string)(NodeContext::host()['user'] ?? '');
		if ($ok) {
			logjl($user, 'Gzip配置', '修改Gzip压缩为: ' . $action, '修改成功', Db::instance());
			return Response::ok(null, '修改成功');
		}
		logjl($user, 'Gzip配置', '修改Gzip压缩为: ' . $action, '修改失败：' . ($result['msg'] ?? '未知错误'), Db::instance());
		return Response::fail(ErrorCode::UPSTREAM_ERROR, '操作失败：' . ($result['msg'] ?? '未知错误'));
	}
}
