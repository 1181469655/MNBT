<?php

namespace MNBT\Modules\OpenKey\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;

/**
 * 开放 API 密钥管理（K1-K5）：secret 仅创建/轮换时返回一次明文，库内只存密文。
 */
final class OpenKeyController
{
	private const COLUMNS = '`id`,`key_id`,`name`,`channel`,`node_ref`,`status`,`last_used_at`,`created_at`';

	/** K1 密钥列表（不返回 secret） */
	public function index(array $params, array $ctx): Response
	{
		$rows = Db::all('SELECT ' . self::COLUMNS . ' FROM `MN_open_key` ORDER BY `id` DESC');
		foreach ($rows as &$row) {
			$row = $this->present($row);
		}
		unset($row);
		return Response::ok(['total' => count($rows), 'rows' => $rows]);
	}

	/** K2 创建密钥（返回一次性明文 secret） */
	public function store(array $params, array $ctx): Response
	{
		$request = $this->request($ctx);
		$errors = [];
		$name = $this->nameInput($request->input('name', null), $errors);
		$channelRaw = $request->input('channel', '');
		$channel = is_scalar($channelRaw) ? strtolower(trim((string)$channelRaw)) : '';
		if (!in_array($channel, ['host', 'docker'], true)) {
			$errors['channel'] = 'channel 必须为 host 或 docker';
		}
		$nodeRaw = $request->input('node_ref', '');
		$nodeRef = is_scalar($nodeRaw) ? trim((string)$nodeRaw) : '';
		if ($nodeRef === '') {
			$errors['node_ref'] = '缺少绑定节点 node_ref';
		}
		$status = 1;
		if ($request->input('status', null) !== null) {
			$status = $this->statusInput($request->input('status', 1), $errors);
		}
		if ($errors !== []) {
			return Response::validation($errors);
		}
		if (!$this->nodeExists($channel, $nodeRef)) {
			return Response::fail(ErrorCode::NOT_FOUND, '绑定节点不存在');
		}
		try {
			$keyId = $this->generateKeyId();
			$secret = bin2hex(random_bytes(24));
			$cipher = mnbt_secret_encrypt($secret);
		} catch (\Throwable $e) {
			return Response::fail(ErrorCode::SERVER_ERROR, '密钥生成失败');
		}
		$createdAt = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$ok = Db::execute(
			'INSERT INTO `MN_open_key` (`key_id`,`secret_cipher`,`name`,`channel`,`node_ref`,`status`,`last_used_at`,`created_at`) VALUES (?,?,?,?,?,?,NULL,?)',
			[$keyId, $cipher, $name, $channel, $nodeRef, $status, $createdAt]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '创建失败');
		}
		$row = $this->findByKeyId($keyId);
		$data = $row !== null ? $this->present($row) : [
			'id' => 0,
			'key_id' => $keyId,
			'name' => $name,
			'channel' => $channel,
			'node_ref' => $nodeRef,
			'status' => $status,
			'last_used_at' => null,
			'created_at' => $createdAt,
		];
		$data['secret'] = $secret;
		return Response::ok($data, '创建成功');
	}

	/** K3 修改名称/启停 */
	public function update(array $params, array $ctx): Response
	{
		$id = $this->idParam($params);
		if ($id === null) {
			return Response::validation(['id' => '密钥 ID 必须为正整数']);
		}
		$row = $this->findRow($id);
		if ($row === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '密钥不存在');
		}
		$request = $this->request($ctx);
		$errors = [];
		$nameRaw = $request->input('name', null);
		$statusRaw = $request->input('status', null);
		$name = $nameRaw !== null ? $this->nameInput($nameRaw, $errors) : null;
		$status = $statusRaw !== null ? $this->statusInput($statusRaw, $errors) : null;
		if ($errors !== []) {
			return Response::validation($errors);
		}
		if ($name === null && $status === null) {
			return Response::ok($this->present($row), 'ok');
		}
		if ($name !== null && $status !== null) {
			$ok = Db::execute('UPDATE `MN_open_key` SET `name`=?, `status`=? WHERE `id`=? LIMIT 1', [$name, $status, $id]);
		} elseif ($name !== null) {
			$ok = Db::execute('UPDATE `MN_open_key` SET `name`=? WHERE `id`=? LIMIT 1', [$name, $id]);
		} else {
			$ok = Db::execute('UPDATE `MN_open_key` SET `status`=? WHERE `id`=? LIMIT 1', [$status, $id]);
		}
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '编辑失败');
		}
		$updated = $this->findRow($id);
		return Response::ok($updated !== null ? $this->present($updated) : [], '编辑成功');
	}

	/** K4 轮换 secret（旧 secret 立即失效） */
	public function rotate(array $params, array $ctx): Response
	{
		$id = $this->idParam($params);
		if ($id === null) {
			return Response::validation(['id' => '密钥 ID 必须为正整数']);
		}
		$row = $this->findRow($id);
		if ($row === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '密钥不存在');
		}
		try {
			$secret = bin2hex(random_bytes(24));
			$cipher = mnbt_secret_encrypt($secret);
		} catch (\Throwable $e) {
			return Response::fail(ErrorCode::SERVER_ERROR, '密钥生成失败');
		}
		if (!Db::execute('UPDATE `MN_open_key` SET `secret_cipher`=? WHERE `id`=? LIMIT 1', [$cipher, $id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '轮换失败');
		}
		return Response::ok([
			'id' => $id,
			'key_id' => (string)($row['key_id'] ?? ''),
			'secret' => $secret,
			'rotated_at' => (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')),
		], '轮换成功');
	}

	/** K5 删除密钥 */
	public function destroy(array $params, array $ctx): Response
	{
		$id = $this->idParam($params);
		if ($id === null) {
			return Response::validation(['id' => '密钥 ID 必须为正整数']);
		}
		if ($this->findRow($id) === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '密钥不存在');
		}
		if (!Db::execute('DELETE FROM `MN_open_key` WHERE `id`=? LIMIT 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		return Response::ok(['deleted' => true], '删除成功');
	}

	private function request(array $ctx): Request
	{
		return ($ctx['request'] ?? null) instanceof Request ? $ctx['request'] : Request::current();
	}

	private function idParam(array $params): ?int
	{
		$raw = $params['id'] ?? '';
		if (is_int($raw) && $raw > 0) {
			return $raw;
		}
		if (is_string($raw) && preg_match('/^[1-9]\d*$/', $raw)) {
			return (int)$raw;
		}
		return null;
	}

	private function findRow(int $id): ?array
	{
		$row = Db::row('SELECT ' . self::COLUMNS . ' FROM `MN_open_key` WHERE `id`=? LIMIT 1', [$id]);
		return is_array($row) ? $row : null;
	}

	private function findByKeyId(string $keyId): ?array
	{
		$row = Db::row('SELECT ' . self::COLUMNS . ' FROM `MN_open_key` WHERE `key_id`=? LIMIT 1', [$keyId]);
		return is_array($row) ? $row : null;
	}

	/** @return array<string,mixed> */
	private function present(array $row): array
	{
		return [
			'id' => (int)($row['id'] ?? 0),
			'key_id' => (string)($row['key_id'] ?? ''),
			'name' => (string)($row['name'] ?? ''),
			'channel' => (string)($row['channel'] ?? ''),
			'node_ref' => (string)($row['node_ref'] ?? ''),
			'status' => (int)($row['status'] ?? 0),
			'last_used_at' => $row['last_used_at'] ?? null,
			'created_at' => (string)($row['created_at'] ?? ''),
		];
	}

	private function nameInput(mixed $raw, array &$errors): string
	{
		$name = is_scalar($raw) ? trim((string)$raw) : '';
		if ($name === '' || mb_strlen($name) > 120) {
			$errors['name'] = '备注名不能为空且不超过120字';
		}
		return $name;
	}

	private function statusInput(mixed $raw, array &$errors): int
	{
		if (is_bool($raw)) {
			return $raw ? 1 : 0;
		}
		if (is_int($raw) && ($raw === 0 || $raw === 1)) {
			return $raw;
		}
		if (is_string($raw) && ($raw === '0' || $raw === '1')) {
			return (int)$raw;
		}
		$errors['status'] = 'status 只能为 0 或 1';
		return 1;
	}

	private function nodeExists(string $channel, string $nodeRef): bool
	{
		if ($channel === 'host') {
			return is_array(Db::row('SELECT id FROM `MN_bt` WHERE `btdh`=? LIMIT 1', [$nodeRef]));
		}
		if ($channel === 'docker') {
			if (!preg_match('/^[1-9]\d*$/', $nodeRef)) {
				return false;
			}
			return is_array(Db::row('SELECT id FROM `MN_docker_node` WHERE `id`=? LIMIT 1', [(int)$nodeRef]));
		}
		return false;
	}

	private function generateKeyId(): string
	{
		for ($i = 0; $i < 5; $i++) {
			$keyId = 'mnk_' . bin2hex(random_bytes(8));
			if ($this->findByKeyId($keyId) === null) {
				return $keyId;
			}
		}
		throw new \RuntimeException('unable to generate unique key id');
	}
}
