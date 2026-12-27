<?php

namespace MNBT\Modules\HostSecurity\Service;

use MNBT\Database\Db;

/**
 * 域名 → 站点 → 节点解析
 *
 * 审查维度是域名，不直接接受前端传目录。域名先在本地主机表（MN_zj.sqldz）精确匹配，
 * 找不到再尝试从宝塔站点的绑定域名反查（最多探测若干节点，失败即放弃）。
 * 解析出的站点目录必须落在节点建站根目录下，杜绝任意路径扫描。
 */
final class DomainResolver
{
	/** 可检查域名列表（本地主机站点名 + 已绑定域名） */
	public static function listDomains(string $search = '', int $limit = 200): array
	{
		$where = 'WHERE 1';
		$bind = [];
		if ($search !== '') {
			$where .= ' AND (z.sqldz LIKE ? OR z.user LIKE ?)';
			$like = '%' . $search . '%';
			$bind[] = $like;
			$bind[] = $like;
		}
		$rows = Db::all(
			'SELECT z.id AS host_id, z.sqldz AS domain, z.user AS host_user, z.btid AS site_id, z.ssbt AS btdh, '
				. 'n.node_id AS node_id, n.status AS node_status, n.enabled AS node_enabled '
				. 'FROM `MN_zj` z LEFT JOIN `MN_node` n ON n.bt_id=z.ssbt '
				. $where . ' ORDER BY z.id DESC LIMIT ' . max(1, min(500, $limit)),
			$bind
		);
		$out = [];
		$seen = [];
		foreach ($rows as $row) {
			$domain = trim((string)($row['domain'] ?? ''));
			if ($domain === '' || isset($seen[$domain])) continue;
			$seen[$domain] = true;
			$row['site_dir'] = self::safeSiteDir((string)($row['btdh'] ?? ''), $domain);
			$out[] = $row;
		}
		return $out;
	}

	/** 解析单个域名，返回检查所需上下文；失败返回 null */
	public static function resolve(string $domain): ?array
	{
		$domain = self::normalizeDomain($domain);
		if ($domain === '') return null;
		$row = Db::row(
			'SELECT z.id AS host_id, z.sqldz AS domain, z.user AS host_user, z.btid AS site_id, z.ssbt AS btdh, '
				. 'n.node_id AS node_id, n.status AS node_status, n.enabled AS node_enabled '
				. 'FROM `MN_zj` z LEFT JOIN `MN_node` n ON n.bt_id=z.ssbt WHERE z.sqldz=? LIMIT 1',
			[$domain]
		);
		if (!is_array($row)) {
			$row = self::lookupViaBt($domain);
		}
		if (!is_array($row)) return null;
		if (empty($row['node_id'])) return null;
		$dir = self::safeSiteDir((string)($row['btdh'] ?? ''), (string)($row['domain'] ?? $domain));
		if ($dir === '') return null;
		$row['site_dir'] = $dir;
		$row['domain'] = $domain;
		return $row;
	}

	public static function normalizeDomain(string $domain): string
	{
		$domain = strtolower(trim($domain));
		$domain = preg_replace('/^https?:\/\//', '', $domain) ?? $domain;
		$domain = explode('/', $domain)[0];
		$domain = explode(':', $domain)[0]; // 去端口
		if ($domain === '' || strlen($domain) > 250 || strpos($domain, '..') !== false) return '';
		return $domain;
	}

	/**
	 * 站点目录白名单：必须等于「节点建站根 + 站点名」且不含 .. / 绝对路径逃逸
	 */
	public static function safeSiteDir(string $btdh, string $siteName): string
	{
		$siteName = trim($siteName);
		if ($siteName === '' || strpos($siteName, '..') !== false
			|| strpos($siteName, '/') !== false || strpos($siteName, '\\') !== false) return '';
		$node = Db::row('SELECT * FROM `MN_bt` WHERE `btdh`=? LIMIT 1', [$btdh]);
		if (!is_array($node)) return '';
		$base = function_exists('mnbt_node_site_dir') ? mnbt_node_site_dir($node) : '/www/wwwroot';
		$base = rtrim(str_replace('\\', '/', $base), '/');
		if ($base === '' || strpos($base, '..') !== false) return '';
		return $base . '/' . $siteName;
	}

	/** 宝塔侧反查：域名可能不是站点主名，尝试从各节点站点绑定域名里找 */
	private static function lookupViaBt(string $domain): ?array
	{
		$nodes = Db::all('SELECT * FROM `MN_bt` ORDER BY `id` ASC LIMIT 50');
		if (!class_exists('\bt_api_set')) {
			require_once dirname(__DIR__, 4) . '/src/Support/BtApi.php';
		}
		foreach ($nodes as $node) {
			try {
				$protocol = ((string)($node['ptl'] ?? '') === 'true') ? 'https' : 'http';
				$api = new \bt_api_set(
					$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
					(string)mnbt_secret_decrypt((string)($node['btmy'] ?? ''))
				);
				$res = $api->get_domain_list($domain);
				if (!is_array($res)) continue;
				$list = $res['data'] ?? $res;
				if (!is_array($list)) continue;
				foreach ($list as $item) {
					if (!is_array($item)) continue;
					$bound = strtolower(trim((string)($item['domain'] ?? '')));
					$site = trim((string)($item['sitename'] ?? $item['name'] ?? ''));
					if ($bound !== $domain || $site === '') continue;
					$agent = Db::row('SELECT node_id, status, enabled FROM `MN_node` WHERE `bt_id`=? LIMIT 1', [(string)($node['btdh'] ?? '')]);
					if (!is_array($agent)) continue;
					return [
						'host_id' => 0, 'domain' => $domain, 'host_user' => '',
						'site_id' => (string)($item['id'] ?? ''), 'btdh' => (string)($node['btdh'] ?? ''),
						'node_id' => (string)$agent['node_id'], 'node_status' => $agent['status'],
						'node_enabled' => $agent['enabled'],
					];
				}
			} catch (\Throwable $e) {
				continue;
			}
		}
		return null;
	}
}
