<?php

namespace MNBT\Http;

/**
 * 错误码命名空间（R6/S9）
 *
 * 新通道只允许数值错误码，区段含义固定；业务代码禁止用文本充当 code。
 * 区段划分与 HTTP 状态映射见 PRD §4.6.4。
 */
final class ErrorCode
{
	public const SUCCESS = 0;

	/** 未认证 / 无权限 */
	public const UNAUTHENTICATED = 1000;
	public const FORBIDDEN = 1100;

	/** 参数校验失败 */
	public const VALIDATION_FAILED = 2000;
	public const UNPROCESSABLE = 2100;

	/** 资源不存在 / 冲突 */
	public const NOT_FOUND = 3000;
	public const CONFLICT = 3100;

	/** 业务规则拒绝 */
	public const BUSINESS_REJECTED = 4000;

	/** 服务端或依赖异常 */
	public const SERVER_ERROR = 5000;
	public const UPSTREAM_ERROR = 5100;

	/** 插件自定义（须在插件文档登记） */
	public const PLUGIN_ERROR = 9000;

	/**
	 * 错误码对应的 HTTP 状态码。
	 *
	 * 同一区段内再按 100 分段区分语义（如 2000 校验失败 400、2100 无法处理 422），
	 * 避免把不同失败原因压成同一个状态码。
	 */
	public static function httpStatus(int $code): int
	{
		if ($code === self::SUCCESS) {
			return 200;
		}
		if ($code >= 9000 && $code <= 9999) {
			return 400;
		}
		if ($code >= 5000 && $code <= 5099) {
			return 500;
		}
		if ($code >= 5100 && $code <= 5999) {
			return 502;
		}
		if ($code >= 4000 && $code <= 4999) {
			return 409;
		}
		if ($code >= 3000 && $code <= 3099) {
			return 404;
		}
		if ($code >= 3100 && $code <= 3999) {
			return 409;
		}
		if ($code >= 2000 && $code <= 2099) {
			return 400;
		}
		if ($code >= 2100 && $code <= 2999) {
			return 422;
		}
		if ($code >= 1000 && $code <= 1099) {
			return 401;
		}
		if ($code >= 1100 && $code <= 1999) {
			return 403;
		}
		return 500;
	}

	/** 错误码是否落在已登记命名空间内 */
	public static function isValid(int $code): bool
	{
		return $code === self::SUCCESS || ($code >= 1000 && $code <= 5999) || ($code >= 9000 && $code <= 9999);
	}

	/** 通用文案：未指定 msg 时的兜底，业务可覆盖 */
	public static function defaultMessage(int $code): string
	{
		return match ($code) {
			self::SUCCESS => 'ok',
			self::UNAUTHENTICATED => '请先登录',
			self::FORBIDDEN => '权限不足',
			self::VALIDATION_FAILED => '参数校验失败',
			self::UNPROCESSABLE => '参数无法处理',
			self::NOT_FOUND => '资源不存在',
			self::CONFLICT => '资源冲突',
			self::BUSINESS_REJECTED => '业务规则拒绝',
			self::SERVER_ERROR => '服务器内部错误',
			self::UPSTREAM_ERROR => '上游服务异常',
			self::PLUGIN_ERROR => '插件错误',
			default => '请求失败',
		};
	}
}
