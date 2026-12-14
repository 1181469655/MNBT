<?php

namespace MNBT\Modules\Settings;

/**
 * 付款方式规范化（原 admin/api/setting.php 的 egn=setpaymethods 校验段）
 *
 * 前端提交 JSON 字符串或数组都接受；插件名 / 方法名只保留安全字符，
 * 同名方法与重复项直接丢弃，排序限制在 0~999。
 */
final class PaymentMethods
{
	/**
	 * @return array<int,array{plugin:string,method:string,display_name:string,icon:string,sort:int}>|null null 表示数据格式错误
	 */
	public static function normalize(mixed $raw): ?array
	{
		$data = is_string($raw) ? json_decode($raw, true) : $raw;
		if (!is_array($data)) {
			return null;
		}

		$clean = [];
		$seen = [];
		foreach ($data as $row) {
			if (!is_array($row)) {
				continue;
			}
			$plugin = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($row['plugin'] ?? ''));
			$method = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($row['method'] ?? ''));
			if ($plugin === '' || $method === '') {
				continue;
			}
			$key = $plugin . '__' . $method;
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$clean[] = [
				'plugin' => $plugin,
				'method' => $method,
				'display_name' => mb_substr(trim((string)($row['display_name'] ?? '')), 0, 40),
				'icon' => mb_substr(trim((string)($row['icon'] ?? '')), 0, 60),
				'sort' => isset($row['sort']) ? max(0, min(999, (int)$row['sort'])) : 99,
			];
		}
		return $clean;
	}
}
