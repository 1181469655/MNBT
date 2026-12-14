<?php

namespace MNBT\Modules\Docker\Open;

use MNBT\Database\Db;

/**
 * Docker 外部开通 API 的请求上下文（R7：原 api/docker.php 顶部的鉴权与公共出口）
 *
 * 响应形状固定为 {success, code, msg, ...extra}，字段文案冻结（对接方按 code/msg 分支）。
 */
final class OpenContext
{
	public function __construct(
		public readonly int $nodeId,
		public readonly array $node,
		public readonly string $username,
		public readonly array $post
	) {
	}

	/** 取表单字段 */
	public function field(string $key, mixed $default = null): mixed
	{
		return $this->post[$key] ?? $default;
	}

	/** 节点 bt_docker 客户端（按需加载类文件） */
	public function api(): object
	{
		require_once dirname(__DIR__, 4) . '/src/Support/BtDocker.php';
		$protocol = ($this->node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_docker(
			$protocol . '://' . ($this->node['btip'] ?? '') . ':' . ($this->node['btdk'] ?? ''),
			(string)($this->node['btmy'] ?? '')
		);
	}

	/** 生命周期操作日志（对接方排障依赖这条记录，格式保持 DockerAPI-<节点> <内容>） */
	public function lifecycle(string $type, string $content, string $status = '记录'): void
	{
		mnbt_log('外部API', $type, 'DockerAPI-' . $this->nodeId . ' ' . $content, $status, Db::instance());
	}

	/** 输出并终止请求 */
	public function respond(int $code, string $msg, array $extra = []): void
	{
		self::emit($code, $msg, $extra);
	}

	/** 鉴权阶段失败出口（无上下文时使用） */
	public static function fail(int $code, string $msg, array $extra = []): void
	{
		self::emit($code, $msg, $extra);
	}

	private static function emit(int $code, string $msg, array $extra): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		exit(json_encode(array_merge([
			'success' => $code === 200,
			'code' => $code,
			'msg' => $msg,
		], $extra), JSON_UNESCAPED_UNICODE));
	}
}
