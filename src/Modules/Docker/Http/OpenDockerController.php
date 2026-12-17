<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\OpenAuth;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Docker\Open\DockerAccountService;
use MNBT\Modules\Docker\Open\DockerOpenContext;
use MNBT\Modules\Docker\Open\DockerQueryService;

/**
 * Docker 开放 API（/v1/open/docker/*，D1-D13）：密钥绑定节点，统一包络。
 */
final class OpenDockerController
{
	private const USERNAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/';

	/** D1 连接验证 */
	public function verify(array $params, array $ctx): Response
	{
		[$context, $error] = $this->bound($ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerAccountService($context))->verify());
	}
	/** D2 开通账户 */
	public function store(array $params, array $ctx): Response
	{
		[$context, $error] = $this->bound($ctx);
		if ($error !== null) {
			return $error;
		}
		$request = $this->request($ctx);
		$errors = [];
		$username = $this->usernameInput($request->input('username', null), $errors);
		$password = $this->passwordInput($request->input('password', null), $errors);
		$rawDate = $request->input('dqtime', '0');
		$dueDate = is_string($rawDate) || is_int($rawDate) ? $this->normalizeDate((string)$rawDate, true) : null;
		if ($dueDate === null) {
			$errors['dqtime'] = '到期时间格式必须为 Y-m-d 或 0';
		}
		[$planId, $planError] = $this->planInput($request->input('plan_id', 0), false);
		if ($planError !== null) {
			$errors['plan_id'] = $planError;
		}
		$emailRaw = $request->input('email', '');
		$email = is_scalar($emailRaw) ? trim((string)$emailRaw) : null;
		if ($email === null || mb_strlen($email) > 128) {
			$errors['email'] = '邮箱格式不正确';
		}
		if ($errors !== []) {
			return Response::validation($errors);
		}
		return $this->respond((new DockerAccountService($context))->provision($username, $password, $dueDate, $planId, $email));
	}
	/** D3 账户与容器状态 */
	public function show(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerQueryService($context))->status($username));
	}
	/** D4 暂停账户 */
	public function suspend(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerAccountService($context))->suspend($username));
	}
	/** D5 恢复账户 */
	public function unsuspend(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerAccountService($context))->unsuspend($username));
	}
	/** D6 删除账户 */
	public function destroy(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerAccountService($context))->remove($username));
	}
	/** D7 续费 */
	public function renew(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$rawDate = $this->request($ctx)->input('setdate', '');
		$newDate = is_string($rawDate) || is_int($rawDate) ? $this->normalizeDate((string)$rawDate, false) : null;
		if ($newDate === null) {
			return Response::validation(['setdate' => '续费日期不能为空，格式必须为 Y-m-d 或 0']);
		}
		return $this->respond((new DockerAccountService($context))->renew($username, $newDate));
	}
	/** D8 变更套餐 */
	public function changePlan(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		[$planId, $planError] = $this->planInput($this->request($ctx)->input('plan_id', null), true);
		if ($planError !== null) {
			return Response::validation(['plan_id' => $planError]);
		}
		return $this->respond((new DockerAccountService($context))->changePlan($username, $planId));
	}
	/** D9 重置密码 */
	public function resetPassword(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$errors = [];
		$password = $this->passwordInput($this->request($ctx)->input('password', null), $errors);
		if ($errors !== []) {
			return Response::validation($errors);
		}
		return $this->respond((new DockerAccountService($context))->resetPassword($username, $password));
	}
	/** D10 磁盘用量 */
	public function usage(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerQueryService($context))->usage($username));
	}
	/** D11 启动容器 */
	public function containerStart(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerQueryService($context))->containerStart($username));
	}
	/** D12 停止容器 */
	public function containerStop(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerQueryService($context))->containerStop($username));
	}
	/** D13 重启容器 */
	public function containerRestart(array $params, array $ctx): Response
	{
		[$context, $error, $username] = $this->accountContext($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return $this->respond((new DockerQueryService($context))->containerRestart($username));
	}

	/**
	 * 路径账号校验 + 密钥绑定节点上下文。
	 *
	 * @return array{0:?DockerOpenContext,1:?Response,2:string}
	 */
	private function accountContext(array $params, array $ctx): array
	{
		[$context, $error] = $this->bound($ctx);
		if ($error !== null) {
			return [null, $error, ''];
		}
		$username = (string)($params['username'] ?? '');
		if (!preg_match(self::USERNAME_PATTERN, $username)) {
			return [null, Response::validation(['username' => '账号格式不正确（需匹配字母数字开头，长度 3-64，仅含 . _ -）']), ''];
		}
		return [$context, null, $username];
	}

	/** 解析密钥绑定上下文：channel=docker、node_ref 为正整数、节点启用且与请求 node 一致 */
	private function bound(array $ctx): array
	{
		$request = $this->request($ctx);
		$credential = OpenAuth::credential($request);
		if ($credential === null) {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '开放 API 密钥鉴权失败')];
		}
		if (strtolower((string)($credential['channel'] ?? '')) !== 'docker') {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '该密钥未绑定 Docker 通道')];
		}
		$nodeRef = trim((string)($credential['node_ref'] ?? ''));
		if (!preg_match('/^[1-9]\d*$/', $nodeRef)) {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '该密钥未绑定 Docker 节点')];
		}
		$nodeId = (int)$nodeRef;
		$node = Db::row('SELECT * FROM MN_docker_node WHERE id=? LIMIT 1', [$nodeId]);
		if (!is_array($node) || ($node['qk'] ?? '') !== 'true') {
			return [null, Response::fail(ErrorCode::FORBIDDEN, '绑定的 Docker 节点不存在或已停用')];
		}
		$nodeInput = $request->input('node', null);
		if ($nodeInput !== null) {
			if (!is_scalar($nodeInput)) {
				return [null, Response::validation(['node' => 'node 参数格式不正确'])];
			}
			if (trim((string)$nodeInput) !== (string)$nodeId) {
				return [null, Response::fail(ErrorCode::FORBIDDEN, '请求节点与密钥绑定节点不一致')];
			}
		}
		return [new DockerOpenContext($nodeId, $node, (string)($credential['key_id'] ?? '')), null];
	}

	private function request(array $ctx): Request
	{
		return ($ctx['request'] ?? null) instanceof Request ? $ctx['request'] : Request::current();
	}

	private function respond(array $result): Response
	{
		$code = (int)($result['code'] ?? ErrorCode::SERVER_ERROR);
		$msg = (string)($result['msg'] ?? '');
		$data = $result['data'] ?? null;
		if ($code === ErrorCode::SUCCESS) {
			return Response::ok($data, $msg !== '' ? $msg : 'ok');
		}
		return Response::fail($code, $msg !== '' ? $msg : null, $data);
	}

	private function usernameInput(mixed $raw, array &$errors): string
	{
		$username = is_scalar($raw) ? trim((string)$raw) : '';
		if (!preg_match(self::USERNAME_PATTERN, $username)) {
			$errors['username'] = '账号格式不正确（需匹配字母数字开头，长度 3-64，仅含 . _ -）';
		}
		return $username;
	}

	private function passwordInput(mixed $raw, array &$errors): string
	{
		$password = is_string($raw) ? $raw : '';
		if (mb_strlen($password) < 6) {
			$errors['password'] = '密码不少于6位';
		}
		return $password;
	}

	/** @return array{0:int,1:?string} */
	private function planInput(mixed $raw, bool $required): array
	{
		if ($raw === null || $raw === '') {
			return $required ? [0, '缺少套餐 ID 参数 plan_id'] : [0, null];
		}
		if (is_int($raw)) {
			$value = $raw;
		} elseif (is_string($raw) && preg_match('/^\d+$/', trim($raw))) {
			$value = (int)trim($raw);
		} else {
			return [0, 'plan_id 必须为正整数'];
		}
		if ($required && $value <= 0) {
			return [0, 'plan_id 必须为正整数'];
		}
		if ($value < 0) {
			return [0, 'plan_id 不能为负数'];
		}
		return [$value, null];
	}

	/** 日期归一化：0/0000-00-00 表示永久；可选日期为空时等价永久，必填时为空返回 null */
	private function normalizeDate(string $raw, bool $allowEmpty): ?string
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
}
