<?php

namespace MNBT\Modules\Node;

use MNBT\Database\Db;
use MNBT\Security\CurrentUser;

/**
 * 节点（MN_node 运维代理）公共访问（R7：原 admin/api/node.php 的重复片段）
 *
 * 节点表与能力函数来自 MPHX/node.function.php；本类只做读取、字段规整与统一退出，
 * 不持有连接、不缓存行，保证与原实现一致的每次请求现查现用。
 */
final class NodeRepository
{
	/** 加载节点能力函数并确保相关表存在（与原实现一致，命中动作时才建表） */
	public static function boot(): void
	{
		require_once ROOT . 'MPHX/node.function.php';
		mnbt_node_ensure_tables(Db::instance());
	}

	/** 按 MN_node.id 取节点行 */
	public static function byId(int $id): ?array
	{
		$row = Db::row('SELECT * FROM `MN_node` WHERE `id`=? LIMIT 1', [$id]);
		return is_array($row) ? $row : null;
	}

	/** 按 node_id（节点标识）取节点行 */
	public static function byNodeId(string $nodeId): ?array
	{
		$row = Db::row('SELECT * FROM `MN_node` WHERE `node_id`=? LIMIT 1', [$nodeId]);
		return is_array($row) ? $row : null;
	}

	/** 节点绑定的宝塔记录 */
	public static function bt(array $node): ?array
	{
		$row = Db::row('SELECT * FROM `MN_bt` WHERE `id`=? LIMIT 1', [(int)($node['bt_id'] ?? 0)]);
		return is_array($row) ? $row : null;
	}

	/** 排序字段白名单求值 */
	public static function sortKey(mixed $sort, array $allowed, string $default): string
	{
		$key = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$sort);
		return $allowed[$key] ?? $allowed[$default];
	}

	/** 排序方向 */
	public static function order(mixed $order): string
	{
		return strtoupper((string)$order) === 'DESC' ? 'DESC' : 'ASC';
	}

	/** 站点地址：请求可覆盖，缺省用节点默认基址 */
	public static function siteUrl(mixed $input): string
	{
		$url = trim((string)$input);
		return $url === '' ? mnbt_node_default_base_url() : rtrim($url, '/');
	}

	/** 违禁词文本拆分为去重关键词列表 */
	public static function keywords(mixed $text): array
	{
		$text = str_replace(["\r\n", "\r", ";", "\xEF\xBC\x9B", "\xEF\xBC\x8C"], "\n", (string)$text);
		$keywords = [];
		foreach (preg_split('/[\n,]+/', $text) ?: [] as $part) {
			$part = trim($part);
			if ($part !== '' && !in_array($part, $keywords, true)) {
				$keywords[] = $part;
			}
		}
		return $keywords;
	}

	/** 全局违禁词配置文本（每行一条，# 开头为注释） */
	public static function keywordsFromConfig(mixed $content): array
	{
		$keywords = [];
		foreach (preg_split('/[\r\n]+/', (string)$content) ?: [] as $line) {
			$line = trim($line);
			if ($line !== '' && strpos($line, '#') !== 0) {
				$keywords[] = $line;
			}
		}
		return $keywords;
	}

	/** 任务/扫描行的 JSON 字段转文本 */
	public static function jsonText(mixed $value): string
	{
		return (string)json_encode(mnbt_node_normalize_json($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	/** 记录操作日志（节点管理类动作统一"操作成功"） */
	public static function log(string $title, string $content): void
	{
		logjl(CurrentUser::username() ?? '', $title, $content, '操作成功', Db::instance());
	}

	/**
	 * 节点相关接口的旧响应形状：{success, code, msg, ...extra}，输出后终止请求。
	 */
	public static function finish(bool $success, string $msg, array $extra = []): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		exit(json_encode(array_merge([
			'success' => $success,
			'code' => $success ? 1 : 0,
			'msg' => $msg,
		], $extra), JSON_UNESCAPED_UNICODE));
	}
}
