<?php

namespace MNBT\Modules\HostSecurity\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\HostSecurity\Service\WordService;

/** 主机安全：全局词库管理（开源词库快照导入 + 自定义词） */
final class WordController
{
	public function index(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$q = [
			'keyword' => $request->input('keyword', ''), 'level' => $request->input('level', 0),
			'category' => $request->input('category', ''), 'source' => $request->input('source', ''),
			'enabled' => $request->input('enabled', ''), 'page' => $request->input('page', 1),
			'limit' => $request->input('limit', 20),
		];
		return Response::ok(WordService::index($q));
	}

	public function stats(array $params, array $ctx): Response
	{
		return Response::ok(['stats' => WordService::stats(), 'sources' => WordService::SOURCES]);
	}

	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$r = WordService::add(
			(string)$request->input('word', ''),
			(string)$request->input('category', 'custom'),
			(int)$request->input('level', 1),
			'custom',
			''
		);
		if (!$r['ok']) return Response::fail(ErrorCode::VALIDATION_FAILED, $r['msg']);
		return Response::ok($r, '已添加');
	}

	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		$data = [];
		foreach (['word_raw', 'category', 'source_ref'] as $k) {
			if ($request->input($k, null) !== null) $data[$k] = (string)$request->input($k);
		}
		if ($request->input('level', null) !== null) $data['level'] = (int)$request->input('level');
		if ($request->input('enabled', null) !== null) $data['enabled'] = (int)$request->input('enabled');
		if (!$data) return Response::fail(ErrorCode::VALIDATION_FAILED, '没有可更新的字段');
		if (isset($data['word_raw'])) {
			$norm = WordService::normalize($data['word_raw']);
			if ($norm === '') return Response::fail(ErrorCode::VALIDATION_FAILED, '词不能为空');
			Db::execute('UPDATE `MN_hostsec_word` SET `word_norm`=? WHERE `id`=?', [$norm, $id]);
		}
		return WordService::update($id, $data)
			? Response::ok(null, '已保存') : Response::fail(ErrorCode::SERVER_ERROR, '保存失败');
	}

	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		return Db::execute('DELETE FROM `MN_hostsec_word` WHERE `id`=?', [$id])
			? Response::ok(null, '已删除') : Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
	}

	/**
	 * POST /v1/admin/host-security/words/import 导入词库快照
	 * lines: "词" 或 "词,分类,等级"（兼容开源词库一行一词 + 文件名即分类的导入工具）
	 */
	public function import(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$text = (string)$request->input('lines', '');
		$source = (string)$request->input('source', 'custom');
		if (!isset(WordService::SOURCES[$source])) return Response::fail(ErrorCode::VALIDATION_FAILED, '未知词库来源');
		$sourceRef = (string)$request->input('source_ref', $source);
		$category = (string)$request->input('category', '');
		$defaultLevel = (int)$request->input('level', 0);
		$overwrite = (string)$request->input('overwrite', 'true') === 'true';
		$words = [];
		foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
			$line = trim($line);
			if ($line === '' || strpos($line, '#') === 0) continue;
			$parts = array_map('trim', explode(',', $line));
			$word = array_shift($parts);
			$c = isset($parts[0]) && $parts[0] !== '' ? $parts[0] : $category;
			$l = isset($parts[1]) && $parts[1] !== '' ? (int)$parts[1] : ($defaultLevel > 0 ? $defaultLevel : WordService::levelForCategory($c));
			$words[] = ['word' => $word, 'category' => $c, 'level' => $l, 'ref' => $sourceRef];
			if (count($words) >= 20000) break; // 单次导入上限，防止请求体过大
		}
		if (!$words) return Response::fail(ErrorCode::VALIDATION_FAILED, '没有可导入的词');
		$result = WordService::import($words, $source, $sourceRef, $overwrite);
		return Response::ok($result, '导入完成：新增 ' . $result['added'] . '，更新 ' . $result['updated'] . '，跳过 ' . $result['skipped']);
	}
}
