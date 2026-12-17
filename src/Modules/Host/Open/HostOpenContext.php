<?php

namespace MNBT\Modules\Host\Open;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\OpenAuth;
use MNBT\Http\Request;
use MNBT\Http\Response;

/**
 * Host open 上下文：密钥绑定主机节点、账号归属与入参校验辅助。
 */
final class HostOpenContext
{
	public const USERNAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{5,63}$/';
	public const USERNAME_ERROR = '账号格式不正确（需匹配字母数字开头，长度 6-64，仅含 . _ -）';

	private Request $request;
	private HostProvisionService $service;
	private string $nodeRef;

	private function __construct(Request $request, HostProvisionService $service, string $nodeRef)
	{
		$this->request = $request;
		$this->service = $service;
		$this->nodeRef = $nodeRef;
	}

	/**
	 * @return array{0:?self,1:?Response}
	 */
	public static function fromCtx(array $ctx): array
	{
		$request = ($ctx['request'] ?? null) instanceof Request ? $ctx['request'] : Request::current();
		$credential = OpenAuth::credential($request);
		if ($credential === null) {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '开放 API 密钥鉴权失败')];
		}
		if (strtolower((string)($credential['channel'] ?? '')) !== 'host') {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '该密钥未绑定主机通道')];
		}
		$nodeRef = trim((string)($credential['node_ref'] ?? ''));
		if ($nodeRef === '') {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '该密钥未绑定主机节点')];
		}
		$node = Db::row('SELECT * FROM MN_bt WHERE btdh=? LIMIT 1', [$nodeRef]);
		if (!is_array($node) || (string)($node['qk'] ?? '') === 'false') {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '绑定的主机节点不存在或已停用')];
		}
		$nodeInput = $request->input('node', null);
		if ($nodeInput !== null) {
			if (!is_scalar($nodeInput)) {
				return [null, Response::validation(['node' => 'node 参数格式不正确'])];
			}
			if (trim((string)$nodeInput) !== $nodeRef) {
				return [null, Response::fail(ErrorCode::FORBIDDEN, '请求节点与密钥绑定节点不一致')];
			}
		}
		$conf = $GLOBALS['conf'] ?? [];
		$conf = is_array($conf) ? $conf : [];
		$date = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$service = new HostProvisionService($node, $conf, $date, 'open');
		return [new self($request, $service, $nodeRef), null];
	}

	public function request(): Request
	{
		return $this->request;
	}

	public function service(): HostProvisionService
	{
		return $this->service;
	}

	public function nodeRef(): string
	{
		return $this->nodeRef;
	}

	/**
	 * 当前密钥绑定节点下的主机：格式错误 2000、不存在 3000、跨节点 1100。
	 *
	 * @return array{0:?array,1:?Response,2:string}
	 */
	public function scopedHost(string $username): array
	{
		if (!preg_match(self::USERNAME_PATTERN, $username)) {
			return [null, Response::validation(['username' => self::USERNAME_ERROR]), ''];
		}
		$host = Db::row('SELECT * FROM MN_zj WHERE user=? LIMIT 1', [$username]);
		if (!is_array($host)) {
			return [null, Response::fail(ErrorCode::NOT_FOUND, '该主机不存在'), ''];
		}
		if ((string)($host['ssbt'] ?? '') !== $this->nodeRef) {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '无权操作其他节点的账号'), ''];
		}
		return [$host, null, $username];
	}

	public static function usernameInput(mixed $raw, array &$errors): string
	{
		$username = is_scalar($raw) ? trim((string)$raw) : '';
		if (!preg_match(self::USERNAME_PATTERN, $username)) {
			$errors['username'] = self::USERNAME_ERROR;
		}
		return $username;
	}

	public static function passwordInput(mixed $raw, array &$errors): string
	{
		$password = is_string($raw) ? $raw : '';
		if (mb_strlen($password) < 6) {
			$errors['password'] = '密码不少于6位';
		}
		return $password;
	}

	public static function quotaInput(mixed $raw, string $field, array &$errors): int
	{
		$value = self::parseQuota($raw);
		if ($value === null) {
			$errors[$field] = $field . ' 必须为非负整数';
			return 0;
		}
		return $value;
	}

	public static function optionalQuotaInput(mixed $raw, string $field, array &$errors): ?int
	{
		if ($raw === null || $raw === '') {
			return null;
		}
		$value = self::parseQuota($raw);
		if ($value === null) {
			$errors[$field] = $field . ' 必须为非负整数';
		}
		return $value;
	}

	/** 日期归一化：0/0000-00-00 表示永久；可选日期为空时等价永久，必填时为空返回 null */
	public static function normalizeDate(string $raw, bool $allowEmpty): ?string
	{
		$value = trim($raw);
		if ($value === '' || $value === '0' || $value === '0000-00-00') {
			return ($value === '' && !$allowEmpty) ? null : '0000-00-00';
		}
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
			return null;
		}
		if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return null;
		}
		return $value;
	}

	private static function parseQuota(mixed $raw): ?int
	{
		if (is_int($raw)) {
			return $raw >= 0 ? $raw : null;
		}
		if (is_string($raw) && preg_match('/^\d+$/', trim($raw))) {
			return (int)trim($raw);
		}
		return null;
	}
}
