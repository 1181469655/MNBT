<?php

namespace MNBT\Modules\Domain;

use MNBT\Database\Db;

/**
 * 域名商品查询（表 MN_domain_product）
 *
 * 两种开通通道：
 *  - cname ：管理员提前把 `*.base` 泛解析 CNAME 到节点，用户绑定 `<prefix>.base` 即可访问，不调 DNS API；
 *  - dnspod：域名托管在 DNSPod，用户绑定 `<prefix>.base` 时由系统调 API 自动建 A 记录指向节点 IP。
 */
final class DomainService
{
	public const CHANNEL_CNAME = 'cname';
	public const CHANNEL_DNSPOD = 'dnspod';

	/**
	 * 域名商品列表
	 *
	 * @return array<int, array<string,mixed>>
	 */
	public static function products(?string $btdh = null, bool $enabledOnly = true): array
	{
		$where = [];
		$params = [];
		if ($enabledOnly) {
			$where[] = "qk='true'";
		}
		if ($btdh !== null && $btdh !== '') {
			$where[] = 'btdh=?';
			$params[] = $btdh;
		}
		$sql = 'SELECT * FROM MN_domain_product';
		if ($where) {
			$sql .= ' WHERE ' . implode(' AND ', $where);
		}
		return Db::all($sql . ' ORDER BY id ASC', $params);
	}

	/** 按 id 取商品 */
	public static function product(int $id): ?array
	{
		$row = Db::row('SELECT * FROM MN_domain_product WHERE id=? LIMIT 1', [$id]);
		return is_array($row) ? $row : null;
	}

	/** 按基础域名取商品 */
	public static function productByUrl(string $url): ?array
	{
		$row = Db::row('SELECT * FROM MN_domain_product WHERE url=? LIMIT 1', [strtolower(trim($url))]);
		return is_array($row) ? $row : null;
	}

	/**
	 * 按域名后缀匹配基础域名商品（最长匹配优先）。
	 *
	 * @param string|null $btdh 限定节点；null 表示不限节点
	 */
	public static function matchByDomain(string $domain, ?string $btdh = null): ?array
	{
		$domain = strtolower(trim($domain));
		if ($domain === '') {
			return null;
		}
		$best = null;
		foreach (self::products($btdh, true) as $product) {
			$base = strtolower((string)($product['url'] ?? ''));
			if ($base === '' || $domain === $base) {
				continue;
			}
			if (!str_ends_with($domain, '.' . $base)) {
				continue;
			}
			if ($best === null || strlen($base) > strlen((string)$best['url'])) {
				$best = $product;
			}
		}
		return $best;
	}

	/** 子域名相对基础域名的前缀（不匹配返回空串） */
	public static function prefixOf(string $domain, string $base): string
	{
		$domain = strtolower(trim($domain));
		$base = strtolower(trim($base));
		if ($domain === '' || $base === '') {
			return '';
		}
		$suffix = '.' . $base;
		return str_ends_with($domain, $suffix) ? substr($domain, 0, -strlen($suffix)) : '';
	}
}
