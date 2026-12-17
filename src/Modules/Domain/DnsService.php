<?php

namespace MNBT\Modules\Domain;

use MNBT\Database\Db;
use MNBT\Modules\Domain\Provider\DnsPodProvider;

/**
 * DNS 记录服务（原 domain_shop 插件的 lib/dns.php）
 *
 * 表：MN_dns_provider（服务商凭证，api_secret 密文）、MN_dns_record（记录镜像）。
 * 写入顺序始终是「先远程、后本地」：远程成功本地失败时回滚远程，保证两边不漂移。
 */
final class DnsService
{
	/**
	 * 服务商列表
	 *
	 * @return array<int, array<string,mixed>>
	 */
	public static function providers(bool $enabledOnly = true): array
	{
		$sql = 'SELECT * FROM MN_dns_provider';
		if ($enabledOnly) {
			$sql .= " WHERE qk='true'";
		}
		return Db::all($sql . ' ORDER BY id ASC');
	}

	/** 按 id 取服务商 */
	public static function provider(int $id): ?array
	{
		$row = Db::row('SELECT * FROM MN_dns_provider WHERE id=? LIMIT 1', [$id]);
		return is_array($row) ? $row : null;
	}

	/** 实例化服务商适配器；不支持的类型返回 null */
	public static function adapter(array $provider): ?DnsPodProvider
	{
		if ((string)($provider['slug'] ?? '') !== 'dnspod') {
			return null;
		}
		$secret = (string) mnbt_secret_decrypt((string)($provider['api_secret'] ?? ''));
		return new DnsPodProvider((string)($provider['api_id'] ?? ''), $secret);
	}

	/**
	 * 创建记录（远程 + 本地）
	 *
	 * @return array{ok:bool,msg:string,id:int}
	 */
	public static function createRecord(string $user, int $providerId, string $domain, string $name, string $type, string $value, int $ttl = 600, int $auto = 0): array
	{
		$provider = self::provider($providerId);
		if ($provider === null) {
			return ['ok' => false, 'msg' => 'DNS 服务商不存在', 'id' => 0];
		}
		$adapter = self::adapter($provider);
		if ($adapter === null) {
			return ['ok' => false, 'msg' => '不支持的 DNS 服务商', 'id' => 0];
		}

		$domain = strtolower(trim($domain));
		$name = trim($name);
		$type = strtoupper(trim($type));
		$value = trim($value);
		if ($domain === '' || $name === '' || $type === '' || $value === '') {
			return ['ok' => false, 'msg' => '参数不能为空', 'id' => 0];
		}

		$remoteId = $adapter->createRecord($domain, $name, $type, $value, $ttl);
		if ($remoteId === false) {
			return ['ok' => false, 'msg' => '远程创建失败：' . $adapter->lastError(), 'id' => 0];
		}

		$ok = Db::execute(
			'INSERT INTO MN_dns_record (user,provider_id,domain,name,type,value,ttl,remote_id,auto,qk,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
			[
				$user,
				$providerId,
				$domain,
				$name,
				$type,
				$value,
				$ttl,
				(string)$remoteId,
				$auto ? 1 : 0,
				'true',
				(string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')),
			]
		);
		if (!$ok) {
			// 本地写入失败，回滚远程，避免出现只能人工清理的孤儿记录
			$adapter->deleteRecord($domain, (string)$remoteId);
			return ['ok' => false, 'msg' => '本地记录写入失败', 'id' => 0];
		}

		$id = (int) Db::instance()->insert_id();
		self::action('dns.record.created', [
			'id' => $id,
			'user' => $user,
			'domain' => $domain,
			'name' => $name,
			'type' => $type,
			'value' => $value,
			'auto' => $auto ? 1 : 0,
		], ['source' => 'core']);
		return ['ok' => true, 'msg' => '创建成功', 'id' => $id];
	}

	/**
	 * 删除记录（远程 + 本地）
	 *
	 * @param string|null $user 传入时校验归属，防止越权删除他人记录
	 * @return array{ok:bool,msg:string}
	 */
	public static function deleteRecord(int $recordId, ?string $user = null): array
	{
		$row = Db::row('SELECT * FROM MN_dns_record WHERE id=? LIMIT 1', [$recordId]);
		if (!is_array($row)) {
			return ['ok' => false, 'msg' => '记录不存在'];
		}
		if ($user !== null && (string)$row['user'] !== $user) {
			return ['ok' => false, 'msg' => '无权操作'];
		}

		$provider = self::provider((int)$row['provider_id']);
		$adapter = $provider === null ? null : self::adapter($provider);
		if ($adapter !== null && (string)$row['remote_id'] !== '') {
			// 远程失败也继续删本地：否则用户会永久卡在一条删不掉的记录上
			$adapter->deleteRecord((string)$row['domain'], (string)$row['remote_id']);
		}

		if (!Db::execute('DELETE FROM MN_dns_record WHERE id=? LIMIT 1', [$recordId])) {
			return ['ok' => false, 'msg' => '本地删除失败'];
		}
		self::action('dns.record.deleted', [
			'id' => $recordId,
			'user' => (string)$row['user'],
			'domain' => (string)$row['domain'],
			'name' => (string)$row['name'],
			'type' => (string)$row['type'],
		], ['source' => 'core']);
		return ['ok' => true, 'msg' => '删除成功'];
	}

	/**
	 * 删除某用户在某主域名下系统自动创建的记录（改前缀 / 解绑时同步清理）
	 *
	 * @return int 删除条数
	 */
	public static function deleteAutoRecords(string $user, string $domain, string $name): int
	{
		$rows = Db::all(
			'SELECT id FROM MN_dns_record WHERE user=? AND domain=? AND name=? AND auto=1',
			[$user, strtolower($domain), $name]
		);
		$deleted = 0;
		foreach ($rows as $row) {
			if (self::deleteRecord((int)$row['id'], $user)['ok']) {
				$deleted++;
			}
		}
		return $deleted;
	}

	/** 某用户的全部记录 */
	public static function recordsByUser(string $user): array
	{
		return Db::all('SELECT * FROM MN_dns_record WHERE user=? ORDER BY id DESC', [$user]);
	}

	/** 全部记录（后台查看用，带服务商显示名） */
	public static function recordsAll(int $limit = 500): array
	{
		$limit = max(1, min(2000, $limit));
		return Db::all(
			'SELECT r.*, p.name AS provider_name, p.slug AS provider_slug'
			. ' FROM MN_dns_record r LEFT JOIN MN_dns_provider p ON p.id=r.provider_id'
			. ' ORDER BY r.id DESC LIMIT ' . $limit
		);
	}

	/** 记录是否已存在（同用户/主域/主机记录/类型/值） */
	public static function recordExists(string $user, string $domain, string $name, string $type, string $value): bool
	{
		$row = Db::row(
			'SELECT id FROM MN_dns_record WHERE user=? AND domain=? AND name=? AND type=? AND value=? LIMIT 1',
			[$user, strtolower($domain), $name, strtoupper($type), $value]
		);
		return is_array($row);
	}

	/**
	 * 主机开通时自动建 A 记录（host.created 钩子）
	 *
	 * 只处理该节点下 channel=dnspod 且已关联服务商的基础域名，A 记录主机名取用户名。
	 *
	 * @param array<string,mixed> $host MN_zj 行
	 * @return array{ok:bool,msg:string}
	 */
	public static function autoCreateForHost(array $host): array
	{
		$user = (string)($host['user'] ?? '');
		$btdh = (string)($host['ssbt'] ?? '');
		if ($user === '' || $btdh === '') {
			return ['ok' => false, 'msg' => '缺少用户或节点'];
		}
		$node = Db::row('SELECT * FROM MN_bt WHERE btdh=? LIMIT 1', [$btdh]);
		if (!is_array($node)) {
			return ['ok' => false, 'msg' => '宝塔节点不存在'];
		}
		$ip = (string)($node['btip'] ?? '');
		if ($ip === '') {
			return ['ok' => false, 'msg' => '节点 IP 为空'];
		}

		$created = 0;
		$failed = 0;
		$skipped = 0;
		foreach (DomainService::products($btdh, true) as $product) {
			if ((string)($product['channel'] ?? '') !== DomainService::CHANNEL_DNSPOD) {
				$skipped++;
				continue;
			}
			$providerId = (int)($product['provider_id'] ?? 0);
			if ($providerId <= 0) {
				$failed++;
				continue;
			}
			$domain = (string)$product['url'];
			if (self::recordExists($user, $domain, $user, 'A', $ip)) {
				continue;
			}
			$r = self::createRecord($user, $providerId, $domain, $user, 'A', $ip, 600, 1);
			if ($r['ok']) {
				$created++;
			} else {
				$failed++;
			}
		}
		return ['ok' => true, 'msg' => "自动创建 {$created} 条，失败 {$failed} 条，跳过 CNAME 通道 {$skipped} 条"];
	}

	/** 触发域名相关动作钩子（插件引擎未加载时静默跳过） */
	public static function action(string $hook, array $payload, array $ctx = []): void
	{
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action($hook, $payload, $ctx);
		}
	}
}
