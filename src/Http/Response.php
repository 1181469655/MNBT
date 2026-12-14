<?php

namespace MNBT\Http;

/**
 * 统一响应包络（R6/R13）
 *
 * 新通道只有一种结构：success / code / msg / data / meta。
 * A 类通道（api/api.php、/app/v1、插件既有路由）由适配器还原旧形状，不在此处双写。
 */
final class Response
{
	private int $code;
	private string $message;
	private mixed $data;
	private ?int $status;
	private int $timestamp;

	private function __construct(int $code, string $message, mixed $data = null, ?int $status = null)
	{
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
		$this->status = $status;
		$this->timestamp = time();
	}

	public static function ok(mixed $data = null, string $message = 'ok'): self
	{
		return new self(ErrorCode::SUCCESS, $message, $data);
	}

	public static function fail(int $code, ?string $message = null, mixed $data = null): self
	{
		return new self($code, $message ?? ErrorCode::defaultMessage($code), $data);
	}

	/**
	 * 参数校验失败快捷构造：字段级错误放在 data.errors（PRD §4.6.3）。
	 *
	 * @param array<string,mixed>|array<int,mixed> $errors
	 */
	public static function validation(array $errors, ?string $message = null, int $code = ErrorCode::VALIDATION_FAILED): self
	{
		return new self($code, $message ?? ErrorCode::defaultMessage($code), ['errors' => $errors]);
	}

	public function code(): int
	{
		return $this->code;
	}

	public function status(): int
	{
		return $this->status ?? ErrorCode::httpStatus($this->code);
	}

	/**
	 * 包络数组；request_id 与 ts 放在 meta，便于日志串联。
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array
	{
		return [
			'success' => $this->code === ErrorCode::SUCCESS,
			'code' => $this->code,
			'msg' => $this->message,
			'data' => $this->data,
			'meta' => [
				'request_id' => Request::current()->requestId(),
				'ts' => $this->timestamp,
			],
		];
	}

	public function toJson(): string
	{
		$json = json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($json === false) {
			return '{"success":false,"code":5000,"msg":"JSON 编码失败","data":null,"meta":{"request_id":"","ts":0}}';
		}
		return $json;
	}

	/** 输出响应（不终止请求，终止由调用方决定） */
	public function send(): void
	{
		if (!headers_sent()) {
			http_response_code($this->status());
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo $this->toJson();
	}
}
