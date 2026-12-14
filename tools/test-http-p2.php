<?php
/**
 * HTTP 基础设施自检（P2-1 扩展）：参数校验快捷构造、路由元数据、非 JSON 通道分发
 *
 * 由 tools/test-http.php 引入执行；复用其 check() 与全局计数变量。
 */

declare(strict_types=1);

use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Http\Router;

// ---- 统一响应扩展：参数校验快捷构造（P2-1）----
$validation = Response::validation(['name' => '必填'])->toArray();
check('校验失败形状与默认文案', $validation['success'] === false
	&& $validation['code'] === ErrorCode::VALIDATION_FAILED
	&& $validation['msg'] === '参数校验失败'
	&& $validation['data'] === ['errors' => ['name' => '必填']]);
check('校验失败默认 HTTP 400', Response::validation([])->status() === 400);
$validationCustom = Response::validation(['email' => '格式错误'], '字段有误', ErrorCode::UNPROCESSABLE);
check('校验失败可定制文案与错误码', $validationCustom->code() === 2100
	&& $validationCustom->status() === 422
	&& $validationCustom->toArray()['msg'] === '字段有误'
	&& $validationCustom->toArray()['data']['errors']['email'] === '格式错误');

// ---- 路由元数据（P2-1）----
$pluginMeta = Router::match('GET', '/t/sample/7', 'plugin');
check('插件路由元数据默认值', $pluginMeta !== null
	&& $pluginMeta['route']['response'] === 'plugin'
	&& $pluginMeta['route']['summary'] === ''
	&& $pluginMeta['route']['tags'] === []
	&& $pluginMeta['route']['errors'] === []
	&& $pluginMeta['route']['idempotent'] === false);

Router::add('GET', '/v1/public/meta-default', fn () => Response::ok(), ['scope' => 'public']);
$metaDefault = Router::match('GET', '/v1/public/meta-default');
check('核心路由元数据默认值', $metaDefault !== null
	&& $metaDefault['route']['summary'] === ''
	&& $metaDefault['route']['response'] === 'json'
	&& $metaDefault['route']['tags'] === []
	&& $metaDefault['route']['errors'] === []
	&& $metaDefault['route']['idempotent'] === false);

Router::add('GET', '/v1/public/meta-custom', fn () => 'ok', [
	'scope' => 'public',
	'summary' => '示例接口',
	'response' => 'text',
	'tags' => ['public', 'demo'],
	'errors' => [ErrorCode::NOT_FOUND, ErrorCode::VALIDATION_FAILED],
	'idempotent' => true,
]);
$metaCustom = Router::match('GET', '/v1/public/meta-custom');
check('核心路由元数据写入', $metaCustom !== null
	&& $metaCustom['route']['summary'] === '示例接口'
	&& $metaCustom['route']['response'] === 'text'
	&& $metaCustom['route']['tags'] === ['public', 'demo']
	&& $metaCustom['route']['errors'] === [ErrorCode::NOT_FOUND, ErrorCode::VALIDATION_FAILED]
	&& $metaCustom['route']['idempotent'] === true);

Router::add('GET', '/v1/public/meta-unknown', fn () => Response::ok(), ['scope' => 'public', 'response' => 'xml']);
$metaUnknown = Router::match('GET', '/v1/public/meta-unknown');
check('未知 response 类型回退 json', $metaUnknown !== null && $metaUnknown['route']['response'] === 'json');

$captchaMeta = Router::match('GET', '/v1/public/captcha');
check('验证码路由带摘要元数据且保持 json 声明', $captchaMeta !== null
	&& $captchaMeta['route']['summary'] !== ''
	&& $captchaMeta['route']['response'] === 'json'
	&& $captchaMeta['route']['tags'] === ['public', 'captcha']
	&& $captchaMeta['route']['idempotent'] === false);

// ---- 非 JSON 通道分发（P2-1）----
$dispatchRequest = static function (string $path): Request {
	return new Request(['SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => $path, 'REQUEST_METHOD' => 'GET']);
};

Router::add('GET', '/v1/public/dispatch-json', fn () => ['pong' => true], ['scope' => 'public']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-json'));
$out = ob_get_clean();
$decodedOut = json_decode($out, true);
check('json 路由数组仍套统一包络', $handled === true && is_array($decodedOut)
	&& $decodedOut['success'] === true
	&& $decodedOut['code'] === ErrorCode::SUCCESS
	&& $decodedOut['data'] === ['pong' => true]);

Router::add('GET', '/v1/public/dispatch-text', fn () => "line1\nline2", ['scope' => 'public', 'response' => 'text']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-text'));
$out = ob_get_clean();
check('text 路由字符串原样输出不包络', $handled === true && $out === "line1\nline2" && json_decode($out, true) === null);

Router::add('GET', '/v1/public/dispatch-html', fn () => '<p>ok</p>', ['scope' => 'public', 'response' => 'html']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-html'));
$out = ob_get_clean();
check('html 路由字符串原样输出', $handled === true && $out === '<p>ok</p>');

Router::add('GET', '/v1/public/dispatch-text-array', fn () => ['a' => 1], ['scope' => 'public', 'response' => 'text']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-text-array'));
$out = ob_get_clean();
$decodedOut = json_decode($out, true);
check('非 json 路由数组不套包络', $handled === true && is_array($decodedOut)
	&& !array_key_exists('success', $decodedOut)
	&& $decodedOut['a'] === 1);

Router::add('GET', '/v1/public/dispatch-file', fn () => 'file-bytes', ['scope' => 'public', 'response' => 'file']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-file'));
$out = ob_get_clean();
check('file 路由输出不被吞', $handled === true && $out === 'file-bytes');

Router::add('GET', '/v1/public/dispatch-boom', static function (): string {
	throw new RuntimeException('boom');
}, ['scope' => 'public', 'response' => 'text']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-boom'));
$out = ob_get_clean();
check('非 json 路由异常返回 500 非 JSON 包络', $handled === true && $out === 'Internal Server Error' && json_decode($out, true) === null);

Router::add('GET', '/v1/public/dispatch-boom-json', static function (): string {
	throw new RuntimeException('boom');
}, ['scope' => 'public']);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-boom-json'));
$out = ob_get_clean();
$decodedOut = json_decode($out, true);
check('json 路由异常仍返回统一包络', $handled === true && is_array($decodedOut)
	&& $decodedOut['success'] === false
	&& $decodedOut['code'] === ErrorCode::SERVER_ERROR);

Router::add('GET', '/v1/public/dispatch-skip', fn () => false, ['scope' => 'public', 'priority' => 10]);
Router::add('GET', '/v1/public/dispatch-skip', fn () => Response::ok(['second' => true]), ['scope' => 'public', 'priority' => 20]);
ob_start();
$handled = Router::dispatch($dispatchRequest('/v1/public/dispatch-skip'));
$out = ob_get_clean();
$decodedOut = json_decode($out, true);
check('返回 false 继续匹配下一条路由', $handled === true && is_array($decodedOut)
	&& $decodedOut['data'] === ['second' => true]);
