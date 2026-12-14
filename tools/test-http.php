<?php
/**
 * HTTP 基础设施自检（R5/R6/R21）
 *
 * 用法（需 PHP >= 8.2）：php tools/test-http.php
 * 覆盖：错误码映射、统一包络、请求路径解析、路由注册/优先级/通道隔离。
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('IN_CRONLITE', true); // 核心路由文件入口守卫
require_once $root . '/mail/vendor/autoload.php';

use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Http\Router;
use MNBT\Http\ScopeGateway;

$passed = 0;
$failed = 0;
$failures = [];

function check(string $name, bool $condition, string $detail = ''): void
{
	if ($condition) {
		$GLOBALS['passed']++;
		return;
	}
	$GLOBALS['failed']++;
	$GLOBALS['failures'][] = $detail === '' ? $name : $name . '（' . $detail . '）';
}

// ---- 错误码命名空间（§4.6.4）----
check('成功码映射 200', ErrorCode::httpStatus(ErrorCode::SUCCESS) === 200);
check('1000 映射 401', ErrorCode::httpStatus(1000) === 401);
check('1100 映射 403', ErrorCode::httpStatus(1100) === 403);
check('2000 映射 400', ErrorCode::httpStatus(2000) === 400);
check('2100 映射 422', ErrorCode::httpStatus(2100) === 422);
check('3000 映射 404', ErrorCode::httpStatus(3000) === 404);
check('3100 映射 409', ErrorCode::httpStatus(3100) === 409);
check('4000 映射 409', ErrorCode::httpStatus(4000) === 409);
check('5000 映射 500', ErrorCode::httpStatus(5000) === 500);
check('5100 映射 502', ErrorCode::httpStatus(5100) === 502);
check('9000 映射 400', ErrorCode::httpStatus(9000) === 400);
check('命名空间校验', ErrorCode::isValid(0) && ErrorCode::isValid(1000) && ErrorCode::isValid(9999) && !ErrorCode::isValid(700));

// ---- 统一包络（§4.6.3）----
$ok = Response::ok(['id' => 1])->toArray();
check('包络字段固定', array_keys($ok) === ['success', 'code', 'msg', 'data', 'meta']);
check('成功标志与数据', $ok['success'] === true && $ok['code'] === 0 && $ok['data']['id'] === 1);
check('meta 含 request_id 与 ts', is_string($ok['meta']['request_id']) && $ok['meta']['request_id'] !== '' && is_int($ok['meta']['ts']));

$err = Response::fail(ErrorCode::UNAUTHENTICATED)->toArray();
check('失败标志与默认文案', $err['success'] === false && $err['code'] === 1000 && $err['msg'] === '请先登录');
check('data 无内容为 null', array_key_exists('data', $err) && $err['data'] === null);

$json = Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误')->toJson();
$decoded = json_decode($json, true);
check('JSON 可解析', is_array($decoded) && $decoded['code'] === 2000);
check('中文不转义', str_contains($json, '参数错误'));

// ---- 请求路径解析 ----
$req = new Request(
	['SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => '/v1/admin/hosts?page=1', 'REQUEST_METHOD' => 'post', 'REMOTE_ADDR' => '1.2.3.4'],
	[],
	['gn' => 'x'],
	[]
);
check('路径去掉查询串', $req->path() === '/v1/admin/hosts', $req->path());
check('方法统一大写', $req->method() === 'POST');
check('根部署基址为空', $req->basePath() === '');
check('表单入参可读', $req->input('gn') === 'x');

$sub = new Request(['SCRIPT_NAME' => '/mnbt/index.php', 'REQUEST_URI' => '/mnbt/v1/user/sites', 'REQUEST_METHOD' => 'GET']);
check('子目录部署基址', $sub->basePath() === '/mnbt', $sub->basePath());
check('子目录路径去前缀', $sub->path() === '/v1/user/sites', $sub->path());

$rewriteFree = new Request(['SCRIPT_NAME' => '/mnbt/index.php', 'REQUEST_METHOD' => 'GET'], ['_r' => '/v1/public/captcha']);
check('_r 形态路径', $rewriteFree->path() === '/v1/public/captcha', $rewriteFree->path());
check('_r 形态基址', $rewriteFree->basePath() === '/mnbt', $rewriteFree->basePath());

$jsonReq = new Request(
	['SCRIPT_NAME' => '/index.php', 'REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json'],
	[],
	[],
	[],
	'{"page":2}'
);
check('JSON 入参可读', $jsonReq->input('page') === 2);
check('JSON 请求识别', $jsonReq->isJson() === true);

// ---- 路由表 ----
Router::registerPluginRoute('GET', '/t/sample/{id}', function () {}, 10, 'demo');
$matched = Router::match('GET', '/t/sample/7', 'plugin');
check('命名参数匹配', $matched !== null && ($matched['params']['id'] ?? '') === '7');
check('方法不匹配返回 null', Router::match('POST', '/t/sample/7', 'plugin') === null);
check('尾斜杠可选', Router::match('GET', '/t/sample/7/', 'plugin') !== null);

Router::registerPluginRoute('*', '/t/any', function () {}, 11, 'demo');
check('通配方法生效', Router::match('DELETE', '/t/any', 'plugin') !== null);

Router::registerPluginRoute('GET', '/t/prio', function () {}, 20, 'demo');
Router::registerPluginRoute('GET', '/t/prio', function () {}, 5, 'demo');
$prio = Router::match('GET', '/t/prio', 'plugin');
check('优先级小者先匹配', $prio !== null && (int)$prio['route']['priority'] === 5);

check('通道隔离', Router::match('GET', '/t/sample/7', 'core') === null);

Router::add('GET', '/v1/public/ping', fn () => Response::ok(['pong' => true]), ['scope' => 'public']);
$core = Router::match('GET', '/v1/public/ping');
check('核心路由可匹配', $core !== null && $core['route']['channel'] === 'core');
check('核心路由按通道可见', Router::match('GET', '/t/sample/7', null) !== null);

// ---- 核心路由文件：公开验证码（P1-3）----
require_once $root . '/src/Http/routes.php';
$captchaRoute = Router::match('POST', '/v1/public/captcha');
check(
	'验证码公开路由已登记',
	$captchaRoute !== null && $captchaRoute['route']['scope'] === 'public' && $captchaRoute['route']['csrf_exempt'] === true
);
check('验证码路由支持 GET 取码', Router::match('GET', '/v1/public/captcha') !== null);

$captchaReq = new Request(
	['SCRIPT_NAME' => '/index.php', 'REQUEST_METHOD' => 'GET'],
	['_r' => '/v1/public/captcha', 'action' => 'get']
);
check('验证码 _r 形态路径不被参数污染', $captchaReq->path() === '/v1/public/captcha', $captchaReq->path());
check('验证码 action 从查询串读取', $captchaReq->input('action') === 'get');
check('API 路径识别', Router::isApiPath('/v1') && Router::isApiPath('/v1/admin/hosts') && !Router::isApiPath('/v2') && !Router::isApiPath('/user'));

// ---- 模块路由：操作日志（P1-5）----
require_once $root . '/src/Modules/routes.php';
check('日志列表路由', Router::match('GET', '/v1/admin/logs') !== null);
$clearRoute = Router::match('DELETE', '/v1/admin/logs/all');
check('日志清空路由优先于单条', $clearRoute !== null && $clearRoute['route']['path'] === '/v1/admin/logs/all');
check('日志单条删除路由', Router::match('DELETE', '/v1/admin/logs/12') !== null);
$batchRoute = Router::match('DELETE', '/v1/admin/logs');
check('日志批量删除路由', $batchRoute !== null && $batchRoute['route']['path'] === '/v1/admin/logs');

// ---- 模块路由：系统更新（P1-5）----
$upSave = Router::match('POST', '/v1/admin/update/config');
check('更新配置保存路由', $upSave !== null && $upSave['route']['auth'] === 'admin');
check('更新检查路由', Router::match('GET', '/v1/admin/update/check') !== null);
check('更新进度路由', Router::match('GET', '/v1/admin/update/progress') !== null);

// ---- 模块路由：订单（P1-5）----
check('订单列表路由', Router::match('GET', '/v1/admin/orders') !== null);
$orderDel = Router::match('DELETE', '/v1/admin/orders/12');
check('订单单条删除路由', $orderDel !== null && $orderDel['params']['id'] === '12');
$orderBatch = Router::match('DELETE', '/v1/admin/orders');
check('订单批量删除路由', $orderBatch !== null && $orderBatch['route']['path'] === '/v1/admin/orders');

// ---- 模块路由：插件管理（P1-5）----
check('插件列表路由', Router::match('GET', '/v1/admin/plugins') !== null);
$pluginEnable = Router::match('POST', '/v1/admin/plugins/demo/enable');
check('插件启用路由带 slug', $pluginEnable !== null && $pluginEnable['params']['slug'] === 'demo');
check('插件安装路由', Router::match('POST', '/v1/admin/plugins/demo/install') !== null);
$pluginDel = Router::match('DELETE', '/v1/admin/plugins/demo');
check('插件卸载路由', $pluginDel !== null && $pluginDel['params']['slug'] === 'demo');

// ---- 模块路由：系统设置（P1-5）----
check('网站设置路由', Router::match('POST', '/v1/admin/settings/site') !== null);
check('API 设置路由', Router::match('POST', '/v1/admin/settings/api') !== null);
check('控制面板设置路由', Router::match('POST', '/v1/admin/settings/panel') !== null);
$panelTls = Router::match('GET', '/v1/admin/settings/panel-tls');
check('面板 TLS 回显路由', $panelTls !== null && $panelTls['route']['method'] === 'GET');
check('付款方式保存路由', Router::match('POST', '/v1/admin/settings/payment-methods') !== null);
check('管理账号路由', Router::match('POST', '/v1/admin/settings/admin-account') !== null);
check('邮箱设置路由', Router::match('POST', '/v1/admin/settings/mail') !== null);
check('监控设置路由', Router::match('POST', '/v1/admin/settings/monitor') !== null);
check('主题切换路由', Router::match('POST', '/v1/admin/settings/theme') !== null);

// ---- 模块路由：管理端登录态（P1-5）----
$loginRoute = Router::match('POST', '/v1/admin/session');
check('登录路由免登录', $loginRoute !== null && $loginRoute['route']['auth'] === 'none');
$logoutRoute = Router::match('DELETE', '/v1/admin/session');
check('注销路由', $logoutRoute !== null && $logoutRoute['route']['method'] === 'DELETE');

// ---- 模块路由：宝塔节点（P1-5）----
check('宝塔列表路由', Router::match('GET', '/v1/admin/bt-nodes') !== null);
check('宝塔新增路由', Router::match('POST', '/v1/admin/bt-nodes') !== null);
$btDetail = Router::match('GET', '/v1/admin/bt-nodes/7');
check('宝塔详情路由', $btDetail !== null && $btDetail['params']['id'] === '7');
check('宝塔修改路由', Router::match('PUT', '/v1/admin/bt-nodes/7') !== null);
check('宝塔删除路由', Router::match('DELETE', '/v1/admin/bt-nodes/7') !== null);
$btStatus = Router::match('GET', '/v1/admin/bt-nodes/7/status');
check('宝塔连通检测路由', $btStatus !== null && $btStatus['params']['id'] === '7');
$btPhp = Router::match('GET', '/v1/admin/bt-nodes/php-versions');
check('节点 PHP 版本路由优先于详情', $btPhp !== null && $btPhp['route']['path'] === '/v1/admin/bt-nodes/php-versions');
check('节点 PHP 自动检测路由', Router::match('POST', '/v1/admin/bt-nodes/php-versions/auto-detect') !== null);
check('节点 PHP 设置路由', Router::match('POST', '/v1/admin/bt-nodes/php-versions') !== null);
check('版本摘要路由', Router::match('GET', '/v1/admin/update/summary') !== null);

// ---- 模块路由：主机（P1-5）----
check('主机列表路由', Router::match('GET', '/v1/admin/hosts') !== null);
check('主机开通路由', Router::match('POST', '/v1/admin/hosts') !== null);
$hostUpdate = Router::match('PUT', '/v1/admin/hosts/9');
check('主机修改路由', $hostUpdate !== null && $hostUpdate['params']['id'] === '9');
$hostDel = Router::match('DELETE', '/v1/admin/hosts/9');
check('主机删除路由', $hostDel !== null && $hostDel['params']['id'] === '9');
$hostBatch = Router::match('DELETE', '/v1/admin/hosts');
check('主机批量删除路由', $hostBatch !== null && $hostBatch['route']['path'] === '/v1/admin/hosts');

// ---- 模块路由：系统修复（P1-5）----
$repairRoute = Router::match('POST', '/v1/admin/repair');
check('系统修复路由', $repairRoute !== null && $repairRoute['route']['auth'] === 'admin');

// ---- 模块路由：仪表盘与在线更新执行（P1-5）----
check('系统信息路由', Router::match('GET', '/v1/admin/dashboard/system-info') !== null);
check('公告列表路由', Router::match('GET', '/v1/admin/dashboard/ads') !== null);
$updateRun = Router::match('POST', '/v1/admin/update/run');
check('在线更新执行路由', $updateRun !== null && $updateRun['route']['auth'] === 'admin');

// ---- 模块路由：Docker 管理（P1-5）----
check('Docker 节点列表路由', Router::match('GET', '/v1/admin/docker/nodes') !== null);
check('Docker 节点新增路由', Router::match('POST', '/v1/admin/docker/nodes') !== null);
check('Docker 节点修改路由', Router::match('PUT', '/v1/admin/docker/nodes/3') !== null);
$dockerCfg = Router::match('GET', '/v1/admin/docker/nodes/3/config');
check('Docker 节点配置路由', $dockerCfg !== null && $dockerCfg['params']['id'] === '3');
check('Docker 节点容器路由', Router::match('GET', '/v1/admin/docker/nodes/3/containers') !== null);
check('Docker 用户列表路由', Router::match('GET', '/v1/admin/docker/users') !== null);
check('Docker 用户删除路由', Router::match('DELETE', '/v1/admin/docker/users/5') !== null);
$dockerPwd = Router::match('POST', '/v1/admin/docker/users/5/password');
check('Docker 用户重置密码路由', $dockerPwd !== null && $dockerPwd['route']['path'] === '/v1/admin/docker/users/{id}/password');
check('Docker 用户暂停路由', Router::match('POST', '/v1/admin/docker/users/5/pause') !== null);
check('Docker 用户恢复路由', Router::match('POST', '/v1/admin/docker/users/5/resume') !== null);
check('Docker 套餐列表路由', Router::match('GET', '/v1/admin/docker/plans') !== null);
check('Docker 套餐修改路由', Router::match('PUT', '/v1/admin/docker/plans/2') !== null);
check('Docker 选项路由', Router::match('GET', '/v1/admin/docker/options') !== null);

// ---- 模块路由：一键部署程序（P1-5）----
check('程序列表路由', Router::match('GET', '/v1/admin/programs') !== null);
check('程序新增路由', Router::match('POST', '/v1/admin/programs') !== null);
$programUpdate = Router::match('PUT', '/v1/admin/programs/7');
check('程序修改路由', $programUpdate !== null && $programUpdate['params']['id'] === '7');
check('程序删除路由', Router::match('DELETE', '/v1/admin/programs/7') !== null);
check('程序批量删除路由', Router::match('DELETE', '/v1/admin/programs') !== null);
$programExport = Router::match('POST', '/v1/admin/programs/export');
check('程序导出路由优先于新增', $programExport !== null && $programExport['route']['path'] === '/v1/admin/programs/export');
check('程序导入路由', Router::match('POST', '/v1/admin/programs/import') !== null);

// ---- 模块路由：节点代理（P1-5）----
check('节点列表路由', Router::match('GET', '/v1/admin/nodes') !== null);
check('节点新增路由', Router::match('POST', '/v1/admin/nodes') !== null);
$nodeDel = Router::match('DELETE', '/v1/admin/nodes/4');
check('节点删除路由', $nodeDel !== null && $nodeDel['params']['id'] === '4');
$nodeStats = Router::match('GET', '/v1/admin/nodes/stats');
check('节点统计路由优先于通配', $nodeStats !== null && $nodeStats['route']['path'] === '/v1/admin/nodes/stats');
$nodeScans = Router::match('DELETE', '/v1/admin/nodes/scans');
check('节点扫描清理路由优先于删除节点', $nodeScans !== null && $nodeScans['route']['path'] === '/v1/admin/nodes/scans');
check('节点任务路由', Router::match('GET', '/v1/admin/nodes/tasks') !== null);
check('节点扫描记录路由', Router::match('GET', '/v1/admin/nodes/scans') !== null);
check('节点命中记录路由', Router::match('GET', '/v1/admin/nodes/scan-matches') !== null);
check('节点关键字路由', Router::match('GET', '/v1/admin/nodes/keywords') !== null);
check('节点扫描配置路由', Router::match('PUT', '/v1/admin/nodes/scan-config') !== null);
$nodePing = Router::match('POST', '/v1/admin/nodes/4/ping');
check('节点 Ping 路由', $nodePing !== null && $nodePing['params']['id'] === '4');
check('节点配置路由', Router::match('GET', '/v1/admin/nodes/4/config') !== null);
check('节点状态路由', Router::match('POST', '/v1/admin/nodes/4/status') !== null);
check('节点扫描下发路由', Router::match('POST', '/v1/admin/nodes/4/scan') !== null);
check('节点日志列表路由', Router::match('GET', '/v1/admin/nodes/logs') !== null);
check('节点日志内容路由', Router::match('GET', '/v1/admin/nodes/logs/content') !== null);
check('节点日志清空路由', Router::match('DELETE', '/v1/admin/nodes/logs') !== null);
check('节点日志级别读取路由', Router::match('GET', '/v1/admin/nodes/log-level') !== null);
check('节点日志级别设置路由', Router::match('PUT', '/v1/admin/nodes/log-level') !== null);
check('节点日志统计路由', Router::match('GET', '/v1/admin/nodes/log-stats') !== null);
check('站点统计重置路由', Router::match('POST', '/v1/admin/nodes/site-stats/reset') !== null);

// ---- 模块路由：用户端登录态（P1-6）----
$userLogin = Router::match('POST', '/v1/user/session');
check('用户登录路由免登录', $userLogin !== null && $userLogin['route']['auth'] === 'none' && $userLogin['route']['scope'] === 'user');
check('用户注销路由', Router::match('DELETE', '/v1/user/session') !== null);
check('用户域名列表路由', Router::match('GET', '/v1/user/domains') !== null);
$userResolve = Router::match('GET', '/v1/user/domains/resolve');
check('域名解析路由优先于列表', $userResolve !== null && $userResolve['route']['path'] === '/v1/user/domains/resolve');
check('站点统计路由', Router::match('GET', '/v1/user/site/stats') !== null);
check('缓存规则保存路由', Router::match('PUT', '/v1/user/site/cache') !== null);
check('缓存规则删除路由', Router::match('DELETE', '/v1/user/site/cache') !== null);
check('首页概况路由', Router::match('GET', '/v1/user/overview') !== null);
$sslApply = Router::match('POST', '/v1/user/site/ssl/apply');
check('SSL 申请路由优先于证书保存', $sslApply !== null && $sslApply['route']['path'] === '/v1/user/site/ssl/apply');
check('SSL 回显路由', Router::match('GET', '/v1/user/site/ssl') !== null);
check('SSL 保存路由', Router::match('PUT', '/v1/user/site/ssl') !== null);
check('SSL 关闭路由', Router::match('DELETE', '/v1/user/site/ssl') !== null);
check('强制 HTTPS 路由', Router::match('PUT', '/v1/user/site/force-https') !== null);
check('防盗链读取路由', Router::match('GET', '/v1/user/site/anti-leech') !== null);
check('防盗链保存路由', Router::match('PUT', '/v1/user/site/anti-leech') !== null);
check('访问日志路由', Router::match('POST', '/v1/user/site/access-log') !== null);
check('通知邮箱绑定路由', Router::match('PUT', '/v1/user/profile/mail') !== null);
check('监控任务保存路由', Router::match('POST', '/v1/user/monitor/tasks') !== null);
$monitorToggle = Router::match('POST', '/v1/user/monitor/tasks/3/toggle');
check('监控任务开关路由', $monitorToggle !== null && $monitorToggle['params']['id'] === '3');
check('监控任务删除路由', Router::match('DELETE', '/v1/user/monitor/tasks/3') !== null);
check('通知已读路由', Router::match('POST', '/v1/user/notices/read') !== null);
check('数据库备份创建路由', Router::match('POST', '/v1/user/site/database/backups') !== null);
$dbDownload = Router::match('GET', '/v1/user/site/database/backups/download');
check('数据库备份下载路由优先于列表', $dbDownload !== null && $dbDownload['route']['path'] === '/v1/user/site/database/backups/download');
check('数据库还原路由', Router::match('POST', '/v1/user/site/database/backups/restore') !== null);
check('数据库备份删除路由', Router::match('DELETE', '/v1/user/site/database/backups/9') !== null);
check('数据库权限路由', Router::match('PUT', '/v1/user/site/database/access') !== null);
check('清空数据库路由', Router::match('DELETE', '/v1/user/site/database/tables') !== null);
check('计划任务列表路由', Router::match('GET', '/v1/user/site/crontabs') !== null);
check('计划任务新增路由', Router::match('POST', '/v1/user/site/crontabs') !== null);
$cronRun = Router::match('POST', '/v1/user/site/crontabs/6/run');
check('计划任务执行路由', $cronRun !== null && $cronRun['params']['id'] === '6');
check('计划任务日志路由', Router::match('GET', '/v1/user/site/crontabs/6/logs') !== null);
check('计划任务修改路由', Router::match('PUT', '/v1/user/site/crontabs/6') !== null);
check('计划任务删除路由', Router::match('DELETE', '/v1/user/site/crontabs/6') !== null);
check('PHP 版本切换路由', Router::match('PUT', '/v1/user/site/php') !== null);
check('密码目录新增路由', Router::match('POST', '/v1/user/site/password-protection') !== null);
check('密码目录删除路由', Router::match('DELETE', '/v1/user/site/password-protection') !== null);
check('默认文档路由', Router::match('PUT', '/v1/user/site/default-doc') !== null);
check('伪静态读取路由', Router::match('GET', '/v1/user/site/rewrite') !== null);
check('伪静态保存路由', Router::match('PUT', '/v1/user/site/rewrite') !== null);
check('运行目录路由', Router::match('PUT', '/v1/user/site/run-path') !== null);
check('FTP/SQL 密码路由', Router::match('PUT', '/v1/user/profile/passwords') !== null);
check('SQL 导入路由', Router::match('POST', '/v1/user/site/import-sql') !== null);
check('用量刷新路由', Router::match('POST', '/v1/user/site/refresh-usage') !== null);
check('Gzip 配置路由', Router::match('PUT', '/v1/user/site/gzip') !== null);
check('部署表单路由', Router::match('GET', '/v1/user/apps/deploy/form') !== null);
check('执行部署路由', Router::match('POST', '/v1/user/apps/deploy') !== null);
check('监控任务列表路由', Router::match('GET', '/v1/user/monitor/tasks') !== null);
check('监控日志列表路由', Router::match('GET', '/v1/user/monitor/logs') !== null);
check('通知列表路由', Router::match('GET', '/v1/user/notices') !== null);
check('备份列表路由', Router::match('GET', '/v1/user/site/database/backups') !== null);
check('可部署程序列表路由', Router::match('GET', '/v1/user/apps') !== null);
check('密码目录列表路由', Router::match('GET', '/v1/user/site/password-dirs') !== null);
check('面板初始化路由', Router::match('GET', '/v1/user/panel/init') !== null);
check('文件列表路由', Router::match('GET', '/v1/user/files') !== null);
check('文件新建路由', Router::match('POST', '/v1/user/files') !== null);
check('文件删除路由', Router::match('DELETE', '/v1/user/files') !== null);
check('文件批量删除路由', Router::match('DELETE', '/v1/user/files/batch') !== null);
check('文件内容读取路由', Router::match('GET', '/v1/user/files/content') !== null);
check('文件内容保存路由', Router::match('PUT', '/v1/user/files/content') !== null);
check('文件重命名路由', Router::match('PUT', '/v1/user/files/name') !== null);
check('文件复制路由', Router::match('POST', '/v1/user/files/copy') !== null);
check('文件压缩路由', Router::match('POST', '/v1/user/files/archive') !== null);
check('文件解压路由', Router::match('POST', '/v1/user/files/extract') !== null);
check('文件大小路由', Router::match('GET', '/v1/user/files/size') !== null);
check('文件权限读取路由', Router::match('GET', '/v1/user/files/access') !== null);
check('文件权限设置路由', Router::match('PUT', '/v1/user/files/access') !== null);
$uploadPrepare = Router::match('POST', '/v1/user/files/upload/prepare');
check('上传续传查询路由优先于上传', $uploadPrepare !== null && $uploadPrepare['route']['path'] === '/v1/user/files/upload/prepare');
check('分片上传路由', Router::match('POST', '/v1/user/files/upload') !== null);
check('文件下载路由', Router::match('GET', '/v1/user/files/download') !== null);

// ---- 模块路由：插件 AJAX 通道（P1-8）----
$adminAjax = Router::match('POST', '/v1/admin/ajax');
check('管理端插件 AJAX 路由', $adminAjax !== null && $adminAjax['route']['auth'] === 'admin');
$userAjax = Router::match('POST', '/v1/user/ajax');
check('用户端插件 AJAX 路由', $userAjax !== null && $userAjax['route']['scope'] === 'user');

// ---- Scope 网关与基址（R21）----
$subBase = ScopeGateway::computeBase(
	['DOCUMENT_ROOT' => '/var/www', 'SCRIPT_NAME' => '/sub/index.php', 'HTTP_HOST' => 'a.com', 'SERVER_PORT' => '80'],
	'/var/www/sub',
	'/var/www'
);
check('子目录部署 path', $subBase['path'] === '/sub', $subBase['path']);
check('子目录部署 url', $subBase['url'] === 'http://a.com/sub/', $subBase['url']);
check('子目录安装地址', $subBase['install_url'] === 'http://a.com/sub/install', $subBase['install_url']);

$rootBase = ScopeGateway::computeBase(
	['DOCUMENT_ROOT' => '/var/www', 'SCRIPT_NAME' => '/index.php', 'HTTP_HOST' => 'a.com', 'HTTPS' => 'on'],
	'/var/www',
	'/var/www'
);
check('根部署 path 为空', $rootBase['path'] === '', $rootBase['path']);
check('HTTPS 识别', $rootBase['url'] === 'https://a.com/', $rootBase['url']);
check('根部署 web_root', $rootBase['web_root'] === '/');

$fallbackBase = ScopeGateway::computeBase(
	['DOCUMENT_ROOT' => '/other', 'SCRIPT_NAME' => '/sub/admin/index.php', 'HTTP_HOST' => 'b.com'],
	'/var/www/sub'
);
check('DOCUMENT_ROOT 不可信时回退入口目录', $fallbackBase['path'] === '/sub/admin', $fallbackBase['path']);

foreach ([
	'/v1/admin/hosts' => 'admin',
	'/v1/user/panel' => 'user',
	'/v1/docker/containers' => 'docker',
	'/v1/open/orders' => 'open',
	'/v1/public/captcha' => 'public',
	'/app/v1/ping' => 'mobile',
	'/admin/index.php' => 'admin',
	'/user/set.php' => 'user',
	'/account' => 'public',
] as $path => $expected) {
	check('scope 推断 ' . $path, ScopeGateway::fromPath($path) === $expected, ScopeGateway::fromPath($path));
}

check('公开通道放行', ScopeGateway::check(null) === true && ScopeGateway::check('public') === true);
check('后台未登录拒绝', ScopeGateway::check('admin') === false);
check('base_url 默认站点根', ScopeGateway::baseUrl('') === rtrim(ScopeGateway::siteUrl(), '/') . '/');
check('base_url(admin) 走 _r 形态', ScopeGateway::baseUrl('admin') === rtrim(ScopeGateway::siteUrl(), '/') . '/index.php?_r=/v1/admin');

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

// ---- 汇总 ----
$total = $passed + $failed;
echo "HTTP 自检：{$passed}/{$total} 通过\n";
foreach ($failures as $failure) {
	echo "FAIL: {$failure}\n";
}
exit($failed === 0 ? 0 : 1);
