<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;

/**
 * Docker open 业务上下文：绑定节点、上游客户端、日志与结果/脱敏辅助。
 *
 * 节点由 open 密钥绑定信息确定，不再从请求体读取旧鉴权字段。
 */
final class DockerOpenContext
{
	private int $nodeId;
	private array $node;
	private string $keyId;

	public function __construct(int $nodeId, array $node, string $keyId = '')
	{
		$this->nodeId = $nodeId;
		$this->node = $node;
		$this->keyId = $keyId;
	}

	public function nodeId(): int
	{
		return $this->nodeId;
	}

	public function node(): array
	{
		return $this->node;
	}

	public function keyId(): string
	{
		return $this->keyId;
	}

	/** 当前时间（沿用全局 $date，避免同一请求内时间漂移） */
	public function now(): string
	{
		$now = $GLOBALS['date'] ?? null;
		return is_string($now) && $now !== '' ? $now : date('Y-m-d H:i:s');
	}

	/** 绑定节点的宝塔 Docker 客户端 */
	public function api(): object
	{
		require_once dirname(__DIR__, 4) . '/src/Support/BtDocker.php';
		$protocol = ($this->node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_docker(
			$protocol . '://' . ($this->node['btip'] ?? '') . ':' . ($this->node['btdk'] ?? ''),
			(string)($this->node['btmy'] ?? '')
		);
	}

	/** 上游调用是否成功 */
	public function upstreamOk($result): bool
	{
		if (!is_array($result)) {
			return false;
		}
		if (array_key_exists('status', $result)) {
			$status = $result['status'];
			return $status === true || $status === 1 || $status === '1' || $status === 'true';
		}
		if (array_key_exists('code', $result)) {
			return (int)$result['code'] === 0;
		}
		return false;
	}

	/** 上游失败消息（已脱敏、截断） */
	public function upstreamMessage($result, string $fallback = '上游服务返回失败'): string
	{
		$msg = '';
		if (is_array($result)) {
			$raw = $result['msg'] ?? ($result['message'] ?? '');
			if (is_string($raw) || is_int($raw) || is_float($raw)) {
				$msg = (string)$raw;
			}
		}
		return $this->sanitize($msg, $fallback);
	}

	/** 脱敏：替换已知密钥、敏感键值对与长十六进制串，限制长度 */
	public function sanitize(string $text, string $fallback = ''): string
	{
		$text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';
		foreach ($this->knownSecrets() as $secret) {
			$text = str_replace($secret, '***', $text);
		}
		$text = preg_replace('/((?:password|passwd|pwd|secret|token|api[_-]?key|authorization|request_token)["\']?\s*[:=]\s*["\']?)[^\s,;"\'}]+/i', '$1***', $text) ?? $text;
		$text = preg_replace('/\b[0-9a-fA-F]{32,}\b/', '***', $text) ?? $text;
		$text = trim($text);
		if (mb_strlen($text) > 300) {
			$text = mb_substr($text, 0, 300) . '...';
		}
		return $text === '' ? $fallback : $text;
	}

	/** 生命周期操作日志（保持 DockerAPI-<节点> 前缀便于对接方排障） */
	public function lifecycle(string $type, string $content, string $status = '记录'): void
	{
		mnbt_log('外部API', $type, 'DockerAPI-' . $this->nodeId . ' ' . $this->sanitize($content), $status, Db::instance());
	}

	/** 触发业务钩子 */
	public function action(string $hook, $payload, array $context): void
	{
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action($hook, $payload, $context);
		}
	}

	/** @return array{code:int,msg:string,data:mixed} */
	public function ok(string $msg, $data = null): array
	{
		return ['code' => ErrorCode::SUCCESS, 'msg' => $msg, 'data' => $data];
	}

	/** @return array{code:int,msg:string,data:mixed} */
	public function fail(int $code, string $msg, $data = null): array
	{
		return ['code' => $code, 'msg' => $msg, 'data' => $data];
	}

	/** @return array<int,string> */
	private function knownSecrets(): array
	{
		$list = [];
		$conf = $GLOBALS['conf'] ?? ($GLOBALS['config'] ?? []);
		if (is_array($conf)) {
			foreach (['api', 'mnbt_secret_key'] as $key) {
				if (is_string($conf[$key] ?? null) && $conf[$key] !== '') {
					$list[] = $conf[$key];
				}
			}
		}
		foreach (['btmy', 'ktmy', 'qmk'] as $field) {
			$raw = (string)($this->node[$field] ?? '');
			if ($raw === '') {
				continue;
			}
			$list[] = $raw;
			if (function_exists('mnbt_secret_decrypt')) {
				$plain = mnbt_secret_decrypt($raw);
				if (is_string($plain) && $plain !== '') {
					$list[] = $plain;
				}
			}
		}
		$out = [];
		foreach ($list as $item) {
			if (strlen($item) >= 4) {
				$out[] = $item;
			}
		}
		return array_values(array_unique($out));
	}
}
