<?php
/**
 * 契约用例归一化（PRD §10.4）
 *
 * 纯函数、无副作用：用于把快照/响应中的易变字段归一化，避免快照天天变。
 * 用例里的 normalize 数组给出需要忽略/归一的字段路径（点号分隔，支持 * 通配一层）：
 *   ["meta.ts", "meta.request_id", "data.out_trade_no"]
 * 命中的值统一替换为占位符 <normalized>，等价于“该字段不参与比对”。
 *
 * 另外提供常见类型的归一助手（供用例或后续快照层复用）：
 *   contract_normalize_timestamp()  时间戳 -> <timestamp>
 *   contract_normalize_id()         自增 id -> <id>
 *   contract_normalize_path()       绝对路径/子目录前缀 -> <root>/...
 *   contract_normalize_token()      随机 token -> <token>
 */

declare(strict_types=1);

if (!function_exists('contract_normalize')) {
	/**
	 * 按路径数组归一化数据结构（返回新数组，不修改入参）。
	 *
	 * @param mixed $data
	 * @param array<int, string> $paths 例：["meta.ts", "meta.request_id", "data.items.*.id"]
	 * @return mixed
	 */
	function contract_normalize($data, array $paths = [])
	{
		if ($paths === []) {
			return $data;
		}
		$split = [];
		foreach ($paths as $path) {
			if (!is_string($path)) {
				continue;
			}
			$path = trim($path);
			if ($path === '') {
				continue;
			}
			$split[] = explode('.', $path);
		}
		if ($split === []) {
			return $data;
		}
		return contract_normalize_walk($data, $split, []);
	}

	/**
	 * @param mixed $node
	 * @param array<int, array<int, string>> $patterns
	 * @param array<int, string> $prefix 当前已走过的路径段
	 * @return mixed
	 */
	function contract_normalize_walk($node, array $patterns, array $prefix)
	{
		// 如果当前路径完整匹配某个模式，整个子树替换为占位符
		foreach ($patterns as $segments) {
			if (count($segments) === count($prefix)) {
				$matched = true;
				foreach ($segments as $idx => $seg) {
					if ($seg !== '*' && $seg !== ($prefix[$idx] ?? null)) {
						$matched = false;
						break;
					}
				}
				if ($matched) {
					return '<normalized>';
				}
			}
		}
		if (!is_array($node)) {
			return $node;
		}
		$hasNext = false;
		foreach ($patterns as $segments) {
			if (count($segments) > count($prefix)) {
				$hasNext = true;
				break;
			}
		}
		if (!$hasNext) {
			return $node;
		}
		$out = [];
		foreach ($node as $key => $value) {
			$nextPrefix = $prefix;
			$nextPrefix[] = (string)$key;
			$out[$key] = contract_normalize_walk($value, $patterns, $nextPrefix);
		}
		return $out;
	}

	/** 时间戳归一：任意时间值替换为占位符 */
	function contract_normalize_timestamp($value): string
	{
		return '<timestamp>';
	}

	/** 自增 id 归一：忽略具体数值 */
	function contract_normalize_id($value): string
	{
		return '<id>';
	}

	/** 随机 token / 请求号归一 */
	function contract_normalize_token($value): string
	{
		return '<token>';
	}

	/**
	 * 绝对路径归一：统一分隔符为 /，并把站点物理根替换成 <root>。
	 * 例：D:\www\mnbt\runtime\temp\x.txt -> <root>/runtime/temp/x.txt
	 */
	function contract_normalize_path(string $path, string $root = ''): string
	{
		$normalized = str_replace('\\', '/', $path);
		if ($root !== '') {
			$normalizedRoot = rtrim(str_replace('\\', '/', $root), '/');
			if ($normalizedRoot !== '' && strncmp($normalized, $normalizedRoot, strlen($normalizedRoot)) === 0) {
				$normalized = '<root>' . substr($normalized, strlen($normalizedRoot));
			}
		}
		// 未提供 root 时至少抹掉盘符/常见绝对前缀，保持可比较
		$normalized = preg_replace('#^[A-Za-z]:/#', '<root>/', $normalized) ?? $normalized;
		return $normalized;
	}

	/**
	 * 递归归一化任意字符串里的绝对路径（纯函数，返回新结构）。
	 *
	 * @param mixed $data
	 * @return mixed
	 */
	function contract_normalize_paths($data, string $root = '')
	{
		if (is_array($data)) {
			$out = [];
			foreach ($data as $k => $v) {
				$out[$k] = contract_normalize_paths($v, $root);
			}
			return $out;
		}
		if (is_string($data)) {
			return contract_normalize_path($data, $root);
		}
		return $data;
	}
}
