<?php

namespace MNBT\Modules\Host\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Response;
use MNBT\Modules\Host\Open\HostOpenContext;
use MNBT\Modules\Host\Open\HostProvisionService;

/**
 * 虚拟主机开放 API（/v1/open/hosts/*，H1-H11）：密钥绑定节点，统一包络。
 * 业务实现与 A1 外部接口共用 HostProvisionService。
 */
final class OpenHostController
{
	/** H1 连接验证 */
	public function verify(array $params, array $ctx): Response
	{
		[$context, $error] = HostOpenContext::fromCtx($ctx);
		if ($error !== null) {
			return $error;
		}
		return Response::ok(['connected' => true, 'node' => $context->nodeRef()], '连接验证成功！');
	}

	/** H2 开通主机 */
	public function store(array $params, array $ctx): Response
	{
		[$context, $error] = HostOpenContext::fromCtx($ctx);
		if ($error !== null) {
			return $error;
		}
		$request = $context->request();
		$errors = [];
		$username = HostOpenContext::usernameInput($request->input('username', null), $errors);
		$password = HostOpenContext::passwordInput($request->input('password', null), $errors);
		$rawDate = $request->input('dqtime', '0');
		$dueDate = is_string($rawDate) || is_int($rawDate) ? HostOpenContext::normalizeDate((string)$rawDate, true) : null;
		if ($dueDate === null) {
			$errors['dqtime'] = '到期时间格式必须为 Y-m-d 或 0';
		}
		$webdx = HostOpenContext::quotaInput($request->input('webdx', 0), 'webdx', $errors);
		$sqldx = HostOpenContext::quotaInput($request->input('sqldx', 0), 'sqldx', $errors);
		$sizemax = HostOpenContext::quotaInput($request->input('sizemax', 0), 'sizemax', $errors);
		$ymbds = HostOpenContext::quotaInput($request->input('ymbds', 0), 'ymbds', $errors);
		if ($errors !== []) {
			return Response::validation($errors);
		}
		if (Db::row('SELECT id FROM MN_zj WHERE user=? LIMIT 1', [$username])) {
			return Response::fail(ErrorCode::CONFLICT, '错误！该主机已经存在，请重新开通！');
		}
		$input = [
			'password' => $password,
			'dqtime' => $dueDate === '0000-00-00' ? '0' : $dueDate,
			'webdx' => $webdx,
			'sqldx' => $sqldx,
			'sizemax' => $sizemax,
			'ymbds' => $ymbds,
		];
		$result = $context->service()->provision($username, $input, null);
		if ((int)($result['code'] ?? 100) === 200) {
			return Response::ok(['username' => $username], (string)($result['msg'] ?? '主机开通成功！'));
		}
		return $this->serviceFailure($context->service(), $result);
	}

	/** H3 主机状态与配额 */
	public function show(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		return Response::ok($context->service()->status($host), 'ok');
	}

	/** H4 暂停主机 */
	public function suspend(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$result = $context->service()->pause((string)$host['user'], $host);
		return $this->operationResult($context->service(), $result, ['status' => 'suspended']);
	}

	/** H5 恢复主机 */
	public function unsuspend(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$result = $context->service()->unpause((string)$host['user'], $host);
		return $this->operationResult($context->service(), $result, ['status' => 'active']);
	}

	/** H6 删除主机 */
	public function destroy(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$result = $context->service()->terminate((string)$host['user'], $host);
		return $this->operationResult($context->service(), $result, ['deleted' => true]);
	}

	/** H7 续费主机 */
	public function renew(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$rawDate = $context->request()->input('setdate', '');
		$newDate = is_string($rawDate) || is_int($rawDate) ? HostOpenContext::normalizeDate((string)$rawDate, false) : null;
		if ($newDate === null) {
			return Response::validation(['setdate' => '续费日期不能为空，格式必须为 Y-m-d 或 0']);
		}
		$inputDate = $newDate === '0000-00-00' ? '0' : $newDate;
		$result = $context->service()->renew((string)$host['user'], ['setdate' => $inputDate], $host);
		return $this->operationResult($context->service(), $result, ['datae' => $newDate]);
	}

	/** H8 修改配额（可选字段缺省不覆盖） */
	public function quota(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$request = $context->request();
		$errors = [];
		$web = HostOpenContext::optionalQuotaInput($request->input('websize', null), 'websize', $errors);
		$sql = HostOpenContext::optionalQuotaInput($request->input('sqlsize', null), 'sqlsize', $errors);
		$ll = HostOpenContext::optionalQuotaInput($request->input('ll', null), 'll', $errors);
		if ($errors !== []) {
			return Response::validation($errors);
		}
		if ($web === null && $sql === null && $ll === null) {
			return Response::ok(['updated' => true], '主机修改成功');
		}
		$webQuota = json_decode((string)($host['hxa'] ?? ''), true);
		$webQuota = is_array($webQuota) ? $webQuota : [];
		$sqlQuota = json_decode((string)($host['hxb'] ?? ''), true);
		$sqlQuota = is_array($sqlQuota) ? $sqlQuota : [];
		$flowQuota = json_decode((string)($host['llmax'] ?? ''), true);
		$flowQuota = is_array($flowQuota) ? $flowQuota : [];
		$input = [
			'websize' => $web !== null ? $web : (int)($webQuota['max'] ?? 0),
			'sqlsize' => $sql !== null ? $sql : (int)($sqlQuota['max'] ?? 0),
			'll' => $ll !== null ? $ll : (int)($flowQuota['max'] ?? 0),
		];
		$result = $context->service()->changeQuota((string)$host['user'], $input, $host);
		return $this->operationResult($context->service(), $result, ['updated' => true]);
	}

	/** H9 重置密码 */
	public function resetPassword(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$errors = [];
		$password = HostOpenContext::passwordInput($context->request()->input('password', null), $errors);
		if ($errors !== []) {
			return Response::validation($errors);
		}
		$result = $context->service()->resetPassword((string)$host['user'], ['password' => $password], $host);
		return $this->operationResult($context->service(), $result, ['updated' => true]);
	}

	/** H10 启动站点 */
	public function start(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$result = $context->service()->siteStart((string)$host['user'], $host);
		return $this->operationResult($context->service(), $result, ['running' => true]);
	}

	/** H11 停止站点 */
	public function stop(array $params, array $ctx): Response
	{
		[$context, $host, $error] = $this->host($params, $ctx);
		if ($error !== null) {
			return $error;
		}
		$result = $context->service()->siteStop((string)$host['user'], $host);
		return $this->operationResult($context->service(), $result, ['running' => false]);
	}

	/**
	 * @return array{0:?HostOpenContext,1:?array,2:?Response}
	 */
	private function host(array $params, array $ctx): array
	{
		[$context, $error] = HostOpenContext::fromCtx($ctx);
		if ($error !== null) {
			return [null, null, $error];
		}
		[$host, $error] = $context->scopedHost((string)($params['username'] ?? ''));
		if ($error !== null) {
			return [null, null, $error];
		}
		return [$context, $host, null];
	}

	private function operationResult(HostProvisionService $service, array $result, array $data): Response
	{
		if ((int)($result['code'] ?? 100) === 200) {
			return Response::ok($data, (string)($result['msg'] ?? 'ok'));
		}
		return $this->serviceFailure($service, $result);
	}

	private function serviceFailure(HostProvisionService $service, array $result): Response
	{
		$raw = (string)($result['msg'] ?? '');
		$msg = $service->redact($raw);
		if (str_contains($raw, '已经存在') || str_contains($raw, '账号已存在')) {
			return Response::fail(ErrorCode::CONFLICT, $msg !== '' ? $msg : null);
		}
		if (str_contains($raw, 'PHP 版本') || str_contains($raw, '网站创建失败') || str_contains($raw, '到期时间设置失败') || str_contains($raw, '主机删除失败') || str_contains($raw, '站点启动失败') || str_contains($raw, '站点停止失败')) {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, $msg !== '' ? $msg : null);
		}
		return Response::fail(ErrorCode::SERVER_ERROR, $msg !== '' ? $msg : null);
	}
}
