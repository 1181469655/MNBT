<?php

namespace MNBT\Modules\HostSecurity\Service;

use MNBT\Database\Db;

/**
 * 主机安全词库服务
 *
 * 词库来源为开源词库快照（konsheng/Sensitive-lexicon MIT、houbb/sensitive-word-data Apache-2.0）
 * 与管理员自定义词。上游只提供词与分类，危险等级由本系统按分类映射，可在后台逐条修改。
 * 归一化规则必须与节点侧 worker.py 完全一致，否则匹配结果不可复现。
 */
final class WordService
{
	/** 开源词库来源及许可证（仅供后台展示，实际词表由管理员按 NOTICE 放置快照后导入） */
	public const SOURCES = [
		'konsheng' => ['name' => 'Sensitive-lexicon', 'license' => 'MIT', 'url' => 'https://github.com/konsheng/Sensitive-lexicon'],
		'houbb' => ['name' => 'sensitive-word-data', 'license' => 'Apache-2.0', 'url' => 'https://github.com/houbb/sensitive-word-data'],
		'custom' => ['name' => '自定义词库', 'license' => '-', 'url' => ''],
	];

	/** 上游分类 → 默认危险等级（1 低 / 2 中 / 3 高 / 4 严重） */
	public const CATEGORY_LEVEL = [
		'advert' => 1, 'spam' => 1, 'ad' => 1, '营销' => 1, '广告' => 1, '垃圾信息' => 1,
		'abuse' => 2, 'insult' => 2, 'vulgar' => 2, '辱骂' => 2, '低俗' => 2,
		'porn' => 3, 'pornography' => 3, 'gambling' => 3, 'fraud' => 3, '色情' => 3, '赌博' => 3, '诈骗' => 3,
		'violence' => 3, '暴力' => 3,
		'terror' => 4, 'drug' => 4, 'weapon' => 4, 'illegal' => 4, '暴恐' => 4, '毒品' => 4, '违禁品' => 4, '重大违法' => 4,
		'politics' => 3, 'political' => 3, '政治' => 3,
	];

	/** 全角 ASCII → 半角；统一大小写、去空白与控制字符 */
	public static function normalize(string $word): string
	{
		$word = trim($word);
		if ($word === '') return '';
		// 全角 ASCII（U+FF01..U+FF5E）与全角空格转半角，用 json_decode 生成映射，不依赖 mbstring
		static $widthMap = null;
		if ($widthMap === null) {
			$widthMap = ["\u{3000}" => ' '];
			for ($i = 0xFF01; $i <= 0xFF5E; $i++) {
				$ch = json_decode('"\\u' . strtoupper(dechex($i)) . '"');
				if (is_string($ch)) $widthMap[$ch] = chr($i - 0xFEE0);
			}
		}
		$word = strtr($word, $widthMap);
		$word = preg_replace('/[\s\x{200B}-\x{200F}\x{FEFF}]/u', '', $word) ?? $word;
		$word = function_exists('mb_strtolower') ? mb_strtolower($word, 'UTF-8') : strtolower($word);
		return function_exists('mb_substr') ? mb_substr($word, 0, 250) : substr($word, 0, 250);
	}

	public static function levelForCategory(string $category): int
	{
		$key = strtolower(trim($category));
		if ($key === '' || !isset(self::CATEGORY_LEVEL[$key])) return 1;
		return (int)self::CATEGORY_LEVEL[$key];
	}

	/** 列表（分页 + 筛选） */
	public static function index(array $q): array
	{
		$where = 'WHERE 1';
		$bind = [];
		$kw = trim((string)($q['keyword'] ?? ''));
		if ($kw !== '') {
			$where .= ' AND (`word_raw` LIKE ? OR `word_norm` LIKE ?)';
			$like = '%' . $kw . '%';
			$bind[] = $like;
			$bind[] = $like;
		}
		$level = (int)($q['level'] ?? 0);
		if ($level >= 1 && $level <= 4) {
			$where .= ' AND `level`=?';
			$bind[] = $level;
		}
		$category = trim((string)($q['category'] ?? ''));
		if ($category !== '') {
			$where .= ' AND `category`=?';
			$bind[] = $category;
		}
		$source = trim((string)($q['source'] ?? ''));
		if (isset(self::SOURCES[$source])) {
			$where .= ' AND `source`=?';
			$bind[] = $source;
		}
		$enabled = (string)($q['enabled'] ?? '');
		if ($enabled === '1' || $enabled === '0') {
			$where .= ' AND `enabled`=?';
			$bind[] = (int)$enabled;
		}
		$limit = max(1, min(200, (int)($q['limit'] ?? 20)));
		$page = max(1, (int)($q['page'] ?? 1));
		$total = (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_word` ' . $where, $bind);
		$rows = Db::all(
			'SELECT * FROM `MN_hostsec_word` ' . $where . ' ORDER BY `level` DESC, `id` ASC LIMIT '
				. (($page - 1) * $limit) . ',' . $limit,
			$bind
		);
		return ['total' => $total, 'rows' => $rows, 'sources' => self::SOURCES];
	}

	public static function add(string $raw, string $category, int $level, string $source, string $sourceRef): array
	{
		$norm = self::normalize($raw);
		if ($norm === '') return ['ok' => false, 'msg' => '词不能为空'];
		if (mb_strlen($norm, 'UTF-8') < 2 && !preg_match('/[\x{4e00}-\x{9fff}]/u', $norm)) {
			return ['ok' => false, 'msg' => '词太短（至少 2 个字符）'];
		}
		$level = max(1, min(4, $level));
		if (Db::row('SELECT id FROM `MN_hostsec_word` WHERE `word_norm`=? LIMIT 1', [$norm])) {
			return ['ok' => false, 'msg' => '词已存在'];
		}
		Db::execute(
			'INSERT INTO `MN_hostsec_word` (`word_raw`,`word_norm`,`category`,`level`,`source`,`source_ref`,`enabled`,`created_at`) VALUES (?,?,?,?,?,?,1,?)',
			[mb_substr($raw, 0, 250), $norm, mb_substr($category, 0, 64), $level, $source, mb_substr($sourceRef, 0, 255), date('Y-m-d H:i:s')]
		);
		return ['ok' => true, 'word' => $norm, 'level' => $level];
	}

	public static function update(int $id, array $data): bool
	{
		$sets = [];
		$bind = [];
		foreach (['word_raw' => 250, 'category' => 64, 'source_ref' => 255] as $col => $len) {
			if (array_key_exists($col, $data)) {
				$sets[] = "`$col`=?";
				$bind[] = mb_substr((string)$data[$col], 0, $len);
			}
		}
		if (array_key_exists('level', $data)) {
			$sets[] = '`level`=?';
			$bind[] = max(1, min(4, (int)$data['level']));
		}
		if (array_key_exists('enabled', $data)) {
			$sets[] = '`enabled`=?';
			$bind[] = ((int)$data['enabled']) ? 1 : 0;
		}
		if (!$sets) return false;
		$bind[] = $id;
		return Db::execute('UPDATE `MN_hostsec_word` SET ' . implode(',', $sets) . ' WHERE `id`=?', $bind);
	}

	/**
	 * 批量导入（词库快照）。同一 source+source_ref 重复导入时只更新等级/分类，不重复插词。
	 * @param array<int,array{word:string,category:string,level?:int,ref?:string}> $words
	 */
	public static function import(array $words, string $source, string $sourceRef, bool $overwriteLevel): array
	{
		$added = 0;
		$updated = 0;
		$skipped = 0;
		foreach ($words as $item) {
			if (!is_array($item)) continue;
			$norm = self::normalize((string)($item['word'] ?? ''));
			if ($norm === '') { $skipped++; continue; }
			$category = (string)($item['category'] ?? '');
			$level = isset($item['level']) ? max(1, min(4, (int)$item['level'])) : self::levelForCategory($category);
			$ref = mb_substr((string)($item['ref'] ?? $sourceRef), 0, 255);
			$row = Db::row('SELECT id, `level`, `source` FROM `MN_hostsec_word` WHERE `word_norm`=? LIMIT 1', [$norm]);
			if (!$row) {
				Db::execute(
					'INSERT INTO `MN_hostsec_word` (`word_raw`,`word_norm`,`category`,`level`,`source`,`source_ref`,`enabled`,`created_at`) VALUES (?,?,?,?,?,?,1,?)',
					[mb_substr((string)($item['word'] ?? $norm), 0, 250), $norm, mb_substr($category, 0, 64), $level, $source, $ref, date('Y-m-d H:i:s')]
				);
				$added++;
			} elseif ($overwriteLevel) {
				Db::execute(
					'UPDATE `MN_hostsec_word` SET `category`=?, `level`=?, `source`=?, `source_ref`=? WHERE `id`=?',
					[mb_substr($category, 0, 64), $level, $source, $ref, (int)$row['id']]
				);
				$updated++;
			} else {
				$skipped++;
			}
		}
		return ['added' => $added, 'updated' => $updated, 'skipped' => $skipped, 'total' => count($words)];
	}

	/** 节点侧词库：紧凑数组，避免每个任务传全量词表文本 */
	public static function exportForNode(): array
	{
		$rows = Db::all('SELECT `word_norm`,`category`,`level` FROM `MN_hostsec_word` WHERE `enabled`=1 ORDER BY `id` ASC');
		$words = [];
		foreach ($rows as $row) {
			$words[] = [
				'w' => (string)$row['word_norm'],
				'c' => (string)$row['category'],
				'l' => (int)$row['level'],
			];
		}
		return [
			'version' => md5(json_encode($words, JSON_UNESCAPED_UNICODE)),
			'count' => count($words),
			'words' => $words,
		];
	}

	public static function stats(): array
	{
		return [
			'total' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_word`'),
			'enabled' => (int)Db::column('SELECT COUNT(*) FROM `MN_hostsec_word` WHERE `enabled`=1'),
			'by_level' => Db::all('SELECT `level`, COUNT(*) AS n FROM `MN_hostsec_word` GROUP BY `level` ORDER BY `level`'),
			'by_source' => Db::all('SELECT `source`, COUNT(*) AS n FROM `MN_hostsec_word` GROUP BY `source` ORDER BY n DESC'),
		];
	}
}
