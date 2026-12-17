<?php

namespace MNBT\Modules\Domain;

/**
 * 用户端域名绑定（原核心 user/api/domain.php 的 tjurl/scurl/seturl + domain_shop 插件版本）
 *
 * 绑定动作全部落在宝塔：整站绑定用 btapi_addym/delym，子目录绑定用 addzml/delzml。
 * 若域名属于 channel=dnspod 的基础域名，绑定/改前缀/解绑时同步维护 MN_dns_record 里的 A 记录；
 * channel=cname 的基础域名依赖管理员预配的泛解析，不需要任何 API 调用。
 */
final class DomainBinder
{
	public const MAIN_PATH = '/';

	/**
	 * 站点已绑定域名（整站 + 子目录）
	 *
	 * @return array<int, array{name:string,port:string,addtime:string,path:string}>
	 */
	public static function rows(): array
	{
		$api = SiteApi::client();
		$siteId = SiteApi::siteId();
		$main = SiteApi::site();
		$rows = [];

		$normal = $api->btapi_ym($siteId) ?: [];
		if (is_array($normal)) {
			foreach ($normal as $val) {
				if (!is_array($val)) {
					continue;
				}
				$name = (string)($val['name'] ?? '');
				if ($name === '' || $name === $main) {
					continue;
				}
				$rows[] = [
					'name' => $name,
					'port' => (string)($val['port'] ?? ''),
					'addtime' => (string)($val['addtime'] ?? ''),
					'path' => self::MAIN_PATH,
				];
			}
		}

		$binding = $api->urlzmlls($siteId) ?: [];
		foreach ((array)($binding['binding'] ?? []) as $val) {
			if (!is_array($val)) {
				continue;
			}
			$rows[] = [
				'name' => (string)($val['domain'] ?? ''),
				'port' => (string)($val['port'] ?? ''),
				'addtime' => (string)($val['addtime'] ?? ''),
				'path' => (string)($val['path'] ?? ''),
			];
		}
		return $rows;
	}

	/**
	 * 子目录下拉：站点目录下的可选目录（'/' 表示整站）
	 *
	 * @return array<int, string>
	 */
	public static function dirs(): array
	{
		$binding = SiteApi::client()->urlzmlls(SiteApi::siteId()) ?: [];
		$dirs = [];
		foreach ((array)($binding['dirs'] ?? []) as $dir) {
			if (is_scalar($dir) && (string)$dir !== '') {
				$dirs[] = (string)$dir;
			}
		}
		array_unshift($dirs, self::MAIN_PATH);
		return array_values(array_unique($dirs));
	}

	/** 是否已达到主机允许的域名绑定上限（0/空 = 不限） */
	public static function limitReached(): bool
	{
		$max = (int)(SiteApi::host()['ymbds'] ?? 0);
		if ($max <= 0) {
			return false;
		}
		return count(self::allRawRows()) >= $max + 1;
	}

	/** 当前节点 IP（用于 dnspod 通道自动建 A 记录） */
	public static function nodeIp(): string
	{
		return (string)(\MNBT\Modules\User\NodeContext::node()['btip'] ?? '');
	}

	/**
	 * 添加域名
	 *
	 * @return array{ok:bool,msg:string,dns:array{ok:bool,msg:string,channel:string,provider_id:int}}
	 */
	public static function add(string $domain, string $path): array
	{
		$dir = SiteApi::normalizeDir($path);
		if ($dir === false) {
			return ['ok' => false, 'msg' => '子目录不合法', 'dns' => self::emptyDns()];
		}
		$api = SiteApi::client();
		if ($dir === '') {
			$r = $api->btapi_addym(SiteApi::siteId(), SiteApi::site(), $domain) ?: [];
		} else {
			$r = $api->addzml(SiteApi::siteId(), $domain, $dir, SiteApi::sitePath()) ?: [];
		}
		if (!SiteApi::isOn($r)) {
			return ['ok' => false, 'msg' => '添加失败' . SiteApi::msgOf($r), 'dns' => self::emptyDns()];
		}

		$dns = self::syncBindDns($domain);
		DnsService::action('domain.bound', [
			'domain' => $domain,
			'path' => $dir === '' ? self::MAIN_PATH : $dir,
			'channel' => $dns['channel'],
			'provider_id' => $dns['provider_id'],
			'dns_ok' => $dns['ok'],
		], ['source' => 'user', 'user' => SiteApi::user()]);

		return ['ok' => true, 'msg' => '添加成功', 'dns' => $dns];
	}

	/**
	 * 删除域名（同时清理该子域自动创建的 A 记录）
	 *
	 * @return array{ok:bool,msg:string}
	 */
	public static function remove(string $domain, string $path, string $port): array
	{
		$dir = SiteApi::normalizeDir($path);
		if ($dir === false) {
			return ['ok' => false, 'msg' => '子目录不合法'];
		}
		$api = SiteApi::client();
		if ($dir === '') {
			$r = $api->btapi_delym(SiteApi::siteId(), SiteApi::site(), $domain, $port) ?: [];
		} else {
			$r = $api->delzml(SiteApi::siteId(), $domain, SiteApi::sitePath()) ?: [];
		}
		if (!SiteApi::isOn($r)) {
			return ['ok' => false, 'msg' => '删除失败' . SiteApi::msgOf($r)];
		}

		self::cleanBindDns($domain);
		DnsService::action('domain.unbound', [
			'domain' => $domain,
			'path' => $dir === '' ? self::MAIN_PATH : $dir,
		], ['source' => 'user', 'user' => SiteApi::user()]);
		return ['ok' => true, 'msg' => '删除成功'];
	}

	/**
	 * 修改域名前缀（宝塔没有重命名原语：删旧 + 加新，新名失败时告知旧域名已删除）
	 *
	 * @return array{ok:bool,msg:string,new_domain:string}
	 */
	public static function rename(string $oldDomain, string $newPrefix, string $path, string $port): array
	{
		$dot = strpos($oldDomain, '.');
		$zone = $dot === false ? '' : substr($oldDomain, $dot + 1);
		if ($zone === '') {
			return ['ok' => false, 'msg' => '域名格式错误', 'new_domain' => ''];
		}
		$newDomain = $newPrefix . '.' . $zone;

		$dir = SiteApi::normalizeDir($path);
		if ($dir === false) {
			return ['ok' => false, 'msg' => '子目录不合法', 'new_domain' => ''];
		}

		$api = SiteApi::client();
		if ($dir === '') {
			$r = $api->btapi_delym(SiteApi::siteId(), SiteApi::site(), $oldDomain, $port) ?: [];
		} else {
			$r = $api->delzml(SiteApi::siteId(), $oldDomain, SiteApi::sitePath()) ?: [];
		}
		if (!SiteApi::isOn($r)) {
			return ['ok' => false, 'msg' => '删除旧域名失败' . SiteApi::msgOf($r), 'new_domain' => ''];
		}

		$target = $newDomain . ':' . $port;
		if ($dir === '') {
			$r2 = $api->btapi_addym(SiteApi::siteId(), SiteApi::site(), $target) ?: [];
		} else {
			$r2 = $api->addzml(SiteApi::siteId(), $target, $dir, SiteApi::sitePath()) ?: [];
		}
		if (!SiteApi::isOn($r2)) {
			return ['ok' => false, 'msg' => '添加新域名失败' . SiteApi::msgOf($r2) . '（原域名已删除，请重新添加）', 'new_domain' => ''];
		}

		// DNS 记录跟随前缀迁移：先清理旧前缀，再按新前缀重建
		self::cleanBindDns($oldDomain);
		$dns = self::syncBindDns($newDomain);
		DnsService::action('domain.renamed', [
			'old_domain' => $oldDomain,
			'domain' => $newDomain,
			'path' => $dir === '' ? self::MAIN_PATH : $dir,
			'channel' => $dns['channel'],
			'dns_ok' => $dns['ok'],
		], ['source' => 'user', 'user' => SiteApi::user()]);

		return ['ok' => true, 'msg' => '修改成功', 'new_domain' => $newDomain];
	}

	/** 域名归属：返回该域名所属的基础域名商品（仅当前节点上架的商品） */
	public static function productOf(string $domain): ?array
	{
		return DomainService::matchByDomain($domain, (string)(SiteApi::host()['ssbt'] ?? ''));
	}

	/** 用户是否在当前站点绑定过该基础域名下的子域名 */
	public static function ownsUnder(string $base): bool
	{
		foreach (self::rows() as $row) {
			if (DomainService::prefixOf($row['name'], $base) !== '') {
				return true;
			}
		}
		return false;
	}

	/**
	 * 绑定后按通道补 DNS：dnspod 建 A 记录，cname 依赖管理员泛解析
	 *
	 * @return array{ok:bool,msg:string,channel:string,provider_id:int}
	 */
	private static function syncBindDns(string $domain): array
	{
		$out = self::emptyDns();
		$product = self::productOf($domain);
		if ($product === null) {
			return $out;
		}
		$out['channel'] = (string)($product['channel'] ?? DomainService::CHANNEL_CNAME);
		$out['provider_id'] = (int)($product['provider_id'] ?? 0);
		if ($out['channel'] !== DomainService::CHANNEL_DNSPOD) {
			return $out;
		}

		$base = (string)$product['url'];
		$prefix = DomainService::prefixOf($domain, $base);
		$ip = self::nodeIp();
		if ($prefix === '' || $ip === '') {
			$out['ok'] = false;
			$out['msg'] = '无法自动创建 A 记录（缺少前缀或节点 IP）';
			return $out;
		}
		$r = DnsService::createRecord(SiteApi::user(), (int)$product['provider_id'], $base, $prefix, 'A', $ip, 600, 1);
		$out['ok'] = $r['ok'];
		$out['msg'] = $r['msg'];
		return $out;
	}

	/** 解绑/改名后清理该子域系统自动创建的 A 记录 */
	private static function cleanBindDns(string $domain): void
	{
		$product = self::productOf($domain);
		if ($product === null || (string)($product['channel'] ?? '') !== DomainService::CHANNEL_DNSPOD) {
			return;
		}
		$prefix = DomainService::prefixOf($domain, (string)$product['url']);
		if ($prefix === '') {
			return;
		}
		DnsService::deleteAutoRecords(SiteApi::user(), (string)$product['url'], $prefix);
	}

	/** @return array{ok:bool,msg:string,channel:string,provider_id:int} */
	private static function emptyDns(): array
	{
		return ['ok' => true, 'msg' => '', 'channel' => DomainService::CHANNEL_CNAME, 'provider_id' => 0];
	}

	/** 上限判定用：域名表 + 子目录绑定的原始条数 */
	private static function allRawRows(): array
	{
		$api = SiteApi::client();
		$siteId = SiteApi::siteId();
		$normal = $api->GetLogsy($siteId) ?: [];
		$binding = ($api->urlzmlls($siteId) ?: [])['binding'] ?? [];
		return array_merge(is_array($normal) ? $normal : [], is_array($binding) ? $binding : []);
	}
}
