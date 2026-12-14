<?php
/**
 * mobile_bridge - 旧核心 gn 到 v1 控制器的内部桥接
 *
 * 旧 user/api/*.php 已迁入 src/Modules/User/Http；这里用静态映射把 legacy (coreFile, gn)
 * 转成 HTTP 方法 + 路由 + 控制器方法，构造合成 Request 直接调用，不走网络/会话/CSRF/幂等中间件。
 * 控制器返回的 Response 再转成旧核心响应形态，交给 adapter 的归一化与各 action reshape。
 */
if (!defined('IN_CRONLITE')) exit;

if (!class_exists('MnbtAppV1Abort')) {
	/** 控制器经 NodeContext::message() 中止时抛出，由桥接转换为旧失败响应 */
	class MnbtAppV1Abort extends \RuntimeException
	{
	}
}

if (!function_exists('mnbt_app_v1_map')) {
	/**
	 * legacy (coreFile:gn) => [HTTP method, route template, controller class, method]
	 *
	 * @return array<string,array{0:string,1:string,2:string,3:string}>
	 */
	function mnbt_app_v1_map()
	{
		static $map = null;
		if ($map !== null) return $map;
		$panel = \MNBT\Modules\User\Http\PanelController::class;
		$monitor = \MNBT\Modules\User\Http\MonitorController::class;
		$deploy = \MNBT\Modules\User\Http\AppDeployController::class;
		$catalog = \MNBT\Modules\User\Http\AppCatalogController::class;
		$file = \MNBT\Modules\User\Http\FileController::class;
		$archive = \MNBT\Modules\User\Http\FileArchiveController::class;
		$transfer = \MNBT\Modules\User\Http\FileTransferController::class;
		$database = \MNBT\Modules\User\Http\DatabaseController::class;
		$site = \MNBT\Modules\User\Http\SiteController::class;
		$usage = \MNBT\Modules\User\Http\SiteUsageController::class;
		$ssl = \MNBT\Modules\User\Http\SslController::class;
		$siteCfg = \MNBT\Modules\User\Http\SiteConfigController::class;
		$cache = \MNBT\Modules\User\Http\CacheController::class;
		$init = \MNBT\Modules\User\Http\PanelInitController::class;
		$map = [
			// panel.php
			'panel.php:monitor_list' => ['GET', '/v1/user/monitor/tasks', $panel, 'monitorTasks'],
			'panel.php:monitor_log_list' => ['GET', '/v1/user/monitor/logs', $panel, 'monitorLogs'],
			'panel.php:notice_list' => ['GET', '/v1/user/notices', $panel, 'notices'],
			'panel.php:backup_list' => ['GET', '/v1/user/site/database/backups', $panel, 'backups'],
			'panel.php:deploy_list' => ['GET', '/v1/user/apps', $catalog, 'deployable'],
			'panel.php:pass_list' => ['GET', '/v1/user/site/password-dirs', $catalog, 'passwordDirs'],
			'panel.php:set_init' => ['GET', '/v1/user/panel/init', $init, 'init'],
			// monitor.php
			'monitor.php:monitor_save' => ['POST', '/v1/user/monitor/tasks', $monitor, 'save'],
			'monitor.php:monitor_del' => ['DELETE', '/v1/user/monitor/tasks/{id}', $monitor, 'destroy'],
			'monitor.php:monitor_toggle' => ['POST', '/v1/user/monitor/tasks/{id}/toggle', $monitor, 'toggle'],
			'monitor.php:notice_read' => ['POST', '/v1/user/notices/read', $monitor, 'readNotice'],
			// deploy.php
			'deploy.php:yjbsform' => ['GET', '/v1/user/apps/deploy/form', $deploy, 'form'],
			'deploy.php:yjbs' => ['POST', '/v1/user/apps/deploy', $deploy, 'deploy'],
			// file.php（upload/upload_prepare/read/copy/delete_batch 仍由 actions_file 自实现）
			'file.php:file_list' => ['GET', '/v1/user/files', $file, 'index'],
			'file.php:file_save' => ['PUT', '/v1/user/files/content', $file, 'save'],
			'file.php:file_create' => ['POST', '/v1/user/files', $file, 'create'],
			'file.php:file_delete' => ['DELETE', '/v1/user/files', $file, 'destroy'],
			'file.php:file_rename' => ['PUT', '/v1/user/files/name', $file, 'rename'],
			'file.php:file_compress' => ['POST', '/v1/user/files/archive', $archive, 'compress'],
			'file.php:file_unzip' => ['POST', '/v1/user/files/extract', $archive, 'extract'],
			'file.php:file_size' => ['GET', '/v1/user/files/size', $archive, 'size'],
			'file.php:file_download' => ['GET', '/v1/user/files/download', $transfer, 'download'],
			'file.php:file_access' => ['GET', '/v1/user/files/access', $archive, 'access'],
			'file.php:file_access_set' => ['PUT', '/v1/user/files/access', $archive, 'setAccess'],
			// database.php
			'database.php:databaseadd' => ['POST', '/v1/user/site/database/backups', $database, 'backup'],
			'database.php:databasedel' => ['DELETE', '/v1/user/site/database/backups/{id}', $database, 'destroyBackup'],
			'database.php:Delalldatabase' => ['DELETE', '/v1/user/site/database/tables', $database, 'truncateAll'],
			'database.php:databasedownload' => ['GET', '/v1/user/site/database/backups/download', $database, 'download'],
			'database.php:databaserestore' => ['POST', '/v1/user/site/database/backups/restore', $database, 'restore'],
			'database.php:databaseaq1' => ['PUT', '/v1/user/site/database/access', $database, 'access'],
			// site.php
			'site.php:phpxg' => ['PUT', '/v1/user/site/php', $site, 'php'],
			'site.php:sqldr' => ['POST', '/v1/user/site/import-sql', $usage, 'importSql'],
			'site.php:scmmfw' => ['DELETE', '/v1/user/site/password-protection', $site, 'deletePasswordDir'],
			'site.php:tjmmfw' => ['POST', '/v1/user/site/password-protection', $site, 'addPasswordDir'],
			'site.php:xgmrwd' => ['PUT', '/v1/user/site/default-doc', $site, 'defaultDoc'],
			'site.php:hqjt' => ['GET', '/v1/user/site/rewrite', $site, 'rewrite'],
			'site.php:setwjt' => ['PUT', '/v1/user/site/rewrite', $site, 'saveRewrite'],
			'site.php:xgpass' => ['PUT', '/v1/user/profile/passwords', $site, 'passwords'],
			'site.php:setyxml' => ['PUT', '/v1/user/site/run-path', $site, 'runPath'],
			'site.php:sxsyxx' => ['POST', '/v1/user/site/refresh-usage', $usage, 'refreshUsage'],
			'site.php:setgzip' => ['PUT', '/v1/user/site/gzip', $usage, 'gzip'],
			// ssl.php
			'ssl.php:getssl' => ['GET', '/v1/user/site/ssl', $ssl, 'show'],
			'ssl.php:setssl' => ['PUT', '/v1/user/site/ssl', $ssl, 'save'],
			'ssl.php:clossl' => ['DELETE', '/v1/user/site/ssl', $ssl, 'destroy'],
			'ssl.php:httpsqz' => ['PUT', '/v1/user/site/force-https', $ssl, 'forceHttps'],
			'ssl.php:sqssl' => ['POST', '/v1/user/site/ssl/apply', $ssl, 'apply'],
			// other.php
			'other.php:getfdl' => ['GET', '/v1/user/site/anti-leech', $siteCfg, 'hotlink'],
			'other.php:fdlkg' => ['PUT', '/v1/user/site/anti-leech', $siteCfg, 'saveHotlink'],
			// cache.php
			'cache.php:cacheadd' => ['PUT', '/v1/user/site/cache', $cache, 'save'],
			'cache.php:cacheedit' => ['PUT', '/v1/user/site/cache', $cache, 'save'],
			'cache.php:cachedel' => ['DELETE', '/v1/user/site/cache', $cache, 'destroy'],
		];
		return $map;
	}
}

if (!function_exists('mnbt_app_v1_raw')) {
	/** 生成旧核心形态 1 响应 JSON（success/code/msg/data），不携带 v1 meta */
	function mnbt_app_v1_raw($success, $code, $msg, $data)
	{
		$json = json_encode([
			'success' => (bool)$success,
			'code' => (int)$code,
			'msg' => (string)$msg,
			'data' => is_array($data) ? $data : [],
		], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		return is_string($json) ? $json : '';
	}
}

if (!function_exists('mnbt_app_v1_run')) {
	/**
	 * 进程内执行 legacy (coreFile, gn)。
	 *
	 * @param string $coreFile 旧核心文件名（仅映射键，不读取物理文件）
	 * @param string $gn       旧核心操作名
	 * @param array  $params   legacy $_POST 字段
	 * @return string|false 旧核心响应原文；无映射返回 false
	 */
	function mnbt_app_v1_run($coreFile, $gn, $params)
	{
		$GLOBALS['mnbt_app_resolved_gn'] = $gn;
		$map = mnbt_app_v1_map();
		$key = $coreFile . ':' . $gn;
		if (!isset($map[$key])) return false;

		[$method, $route, $class, $action] = $map[$key];
		$post = is_array($params) ? $params : [];
		$routeParams = [];
		$path = preg_replace_callback('/\{([A-Za-z0-9_]+)\}/', function ($m) use ($post, &$routeParams) {
			$name = $m[1];
			$value = isset($post[$name]) && is_scalar($post[$name]) ? (string)$post[$name] : '';
			$routeParams[$name] = $value;
			return rawurlencode($value);
		}, $route);
		$path = is_string($path) ? $path : $route;

		$request = new \MNBT\Http\Request([
			'REQUEST_METHOD' => $method,
			'REQUEST_URI' => $path,
			'SCRIPT_NAME' => '/index.php',
			'REMOTE_ADDR' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
		], [], $post, [], '');
		$ctx = [
			'path' => $path,
			'method' => $method,
			'base' => '',
			'route' => $route,
			'scope' => 'user',
			'request' => $request,
		];

		$previousHandler = \MNBT\Modules\User\NodeContext::messageHandler();
		\MNBT\Modules\User\NodeContext::setMessageHandler(static function ($message, $code = 0) {
			throw new MnbtAppV1Abort((string)$message !== '' ? (string)$message : '操作失败');
		});
		try {
			$result = \MNBT\Http\Request::withCurrent($request, static function () use ($class, $action, $routeParams, $ctx) {
				$controller = new $class();
				return $controller->$action($routeParams, $ctx);
			});
		} catch (MnbtAppV1Abort $e) {
			$msg = $e->getMessage() !== '' ? $e->getMessage() : '操作失败';
			return mnbt_app_v1_raw(false, mnbt_app_code_from_text($msg), $msg, []);
		} finally {
			\MNBT\Modules\User\NodeContext::setMessageHandler($previousHandler);
		}

		if ($result instanceof \MNBT\Http\Response) {
			$arr = $result->toArray();
			$success = (bool)($arr['success'] ?? false);
			$msg = isset($arr['msg']) && is_scalar($arr['msg']) ? (string)$arr['msg'] : '';
			if (!$success && $msg === '') $msg = '操作失败';
			$code = $success ? 0 : mnbt_app_code_from_text($msg);
			return mnbt_app_v1_raw($success, $code, $msg, isset($arr['data']) && is_array($arr['data']) ? $arr['data'] : []);
		}
		if (is_array($result)) return mnbt_app_v1_raw(true, 0, 'ok', $result);
		if (is_string($result)) return $result;
		if (is_int($result) || is_float($result)) return (string)$result;
		return '';
	}
}
