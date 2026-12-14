<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\Response;
use MNBT\Modules\Program\ProgramPackage;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端程序商店与密码目录（R7：原 user/api/panel.php 的 deploy_list / pass_list）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class AppCatalogController
{
	/** GET /v1/user/apps 可部署程序列表（含主机空间配额，供前端判断能否部署） */
	public function deployable(array $params, array $ctx): Response
	{
		$rows = Db::all("SELECT * FROM MN_bs WHERE qk='1' OR qk=1 ORDER BY id DESC");
		if (!$rows) {
			// 兼容无 qk 字段
			$rows = Db::all('SELECT * FROM MN_bs ORDER BY id DESC');
		}
		$list = [];
		foreach ($rows as $row) {
			$srcList = [];
			foreach ($this->jsonField($row['src'] ?? '[]') as $item) {
				if (is_scalar($item)) {
					$srcList[] = ProgramPackage::srcUrl((string)$item);
				}
			}
			$list[] = [
				'id' => $row['id'] ?? 0,
				'name' => $row['name'] ?? '',
				'jc' => $row['jc'] ?? '',
				'jg' => $row['jg'] ?? 0,
				'src' => $srcList,
				'sxpz' => $this->jsonField($row['sxpz'] ?? '{}'),
				'tj' => $this->jsonField($row['tj'] ?? '[]'),
				'alet' => $row['alet'] ?? '',
				'qk' => $row['qk'] ?? '1',
			];
		}
		$host = (array)(NodeContext::host() ?? []);
		return Response::ok([
			'list' => $list,
			'web' => json_decode((string)($host['hxa'] ?? ''), true) ?: [],
			'sql' => json_decode((string)($host['hxb'] ?? ''), true) ?: [],
		], '获取成功');
	}

	/** GET /v1/user/site/password-dirs 密码访问目录列表 */
	public function passwordDirs(array $params, array $ctx): Response
	{
		$host = (array)(NodeContext::host() ?? []);
		$data = NodeContext::api()->GetLogs((string)($host['btid'] ?? '')) ?: [];
		$list = [];
		if (is_array($data)) {
			$site = (string)($host['sqldz'] ?? '');
			// Linux 宝塔常按站点名分组；Windows 可能直接是列表
			if ($site !== '' && isset($data[$site]) && is_array($data[$site])) {
				$list = $data[$site];
			} elseif (isset($data[0]) || array_keys($data) === range(0, count($data) - 1)) {
				$list = $data;
			} else {
				foreach ($data as $item) {
					if (!is_array($item)) {
						continue;
					}
					if (isset($item['name'])) {
						$list[] = $item;
					} elseif (isset($item[0])) {
						$list = array_merge($list, $item);
					}
				}
			}
		}
		return Response::ok(['list' => array_values((array)$list)], '获取成功');
	}

	/** 程序包里的 JSON 字段统一转数组 */
	private function jsonField(mixed $value): array
	{
		if (is_array($value)) {
			return $value;
		}
		$decoded = json_decode((string)$value, true);
		return is_array($decoded) ? $decoded : [];
	}
}
