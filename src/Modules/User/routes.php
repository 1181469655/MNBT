<?php
/**
 * 用户端模块路由（原 user/ajax.php 分发）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtUserSessionController = new \MNBT\Modules\User\Http\SessionController();
$mnbtUserDomainController = new \MNBT\Modules\User\Http\DomainController();
$mnbtUserCacheController = new \MNBT\Modules\User\Http\CacheController();
$mnbtUserSiteStatsController = new \MNBT\Modules\User\Http\SiteStatsController();
$mnbtUserSslController = new \MNBT\Modules\User\Http\SslController();
$mnbtUserSiteConfigController = new \MNBT\Modules\User\Http\SiteConfigController();
$mnbtUserMonitorController = new \MNBT\Modules\User\Http\MonitorController();
$mnbtUserDatabaseController = new \MNBT\Modules\User\Http\DatabaseController();
$mnbtUserCrontabController = new \MNBT\Modules\User\Http\CrontabController();
$mnbtUserSiteController = new \MNBT\Modules\User\Http\SiteController();
$mnbtUserSiteUsageController = new \MNBT\Modules\User\Http\SiteUsageController();
$mnbtUserAppDeployController = new \MNBT\Modules\User\Http\AppDeployController();
$mnbtUserPanelController = new \MNBT\Modules\User\Http\PanelController();
$mnbtUserPanelInitController = new \MNBT\Modules\User\Http\PanelInitController();
$mnbtUserAppCatalogController = new \MNBT\Modules\User\Http\AppCatalogController();
$mnbtUserFileController = new \MNBT\Modules\User\Http\FileController();
$mnbtUserFileArchiveController = new \MNBT\Modules\User\Http\FileArchiveController();
$mnbtUserFileTransferController = new \MNBT\Modules\User\Http\FileTransferController();
$mnbtUserFileCopyController = new \MNBT\Modules\User\Http\FileCopyController();

// 登录/注销不要求登录态（注销本身要能清掉过期 Cookie）
\MNBT\Http\Router::add('POST', '/v1/user/session', [$mnbtUserSessionController, 'login'], ['scope' => 'user', 'auth' => 'none']);
\MNBT\Http\Router::add('DELETE', '/v1/user/session', [$mnbtUserSessionController, 'logout'], ['scope' => 'user', 'auth' => 'none']);

// 域名与站点统计
\MNBT\Http\Router::add('GET', '/v1/user/domains', [$mnbtUserDomainController, 'index'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/domains/resolve', [$mnbtUserDomainController, 'resolve'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/site/stats', [$mnbtUserSiteStatsController, 'index'], ['scope' => 'user', 'auth' => 'user']);

// 静态缓存规则
\MNBT\Http\Router::add('PUT', '/v1/user/site/cache', [$mnbtUserCacheController, 'save'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/cache', [$mnbtUserCacheController, 'destroy'], ['scope' => 'user', 'auth' => 'user']);

// 首页概况
\MNBT\Http\Router::add('GET', '/v1/user/overview', [$mnbtUserSiteConfigController, 'overview'], ['scope' => 'user', 'auth' => 'user']);

// SSL 与强制 HTTPS
\MNBT\Http\Router::add('POST', '/v1/user/site/ssl/apply', [$mnbtUserSslController, 'apply'], ['scope' => 'user', 'auth' => 'user', 'priority' => 5]);
\MNBT\Http\Router::add('GET', '/v1/user/site/ssl', [$mnbtUserSslController, 'show'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/ssl', [$mnbtUserSslController, 'save'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/ssl', [$mnbtUserSslController, 'destroy'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/force-https', [$mnbtUserSslController, 'forceHttps'], ['scope' => 'user', 'auth' => 'user']);

// 防盗链 / 访问日志 / 通知邮箱
\MNBT\Http\Router::add('GET', '/v1/user/site/anti-leech', [$mnbtUserSiteConfigController, 'hotlink'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/anti-leech', [$mnbtUserSiteConfigController, 'saveHotlink'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/site/access-log', [$mnbtUserSiteConfigController, 'accessLog'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/profile/mail', [$mnbtUserSiteConfigController, 'bindMail'], ['scope' => 'user', 'auth' => 'user']);

// 监控任务与通知
\MNBT\Http\Router::add('POST', '/v1/user/monitor/tasks', [$mnbtUserMonitorController, 'save'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/monitor/tasks/{id}', [$mnbtUserMonitorController, 'destroy'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/monitor/tasks/{id}/toggle', [$mnbtUserMonitorController, 'toggle'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/notices/read', [$mnbtUserMonitorController, 'readNotice'], ['scope' => 'user', 'auth' => 'user']);

// 数据库备份与权限（备份列表仍在 panel.php）
\MNBT\Http\Router::add('GET', '/v1/user/site/database/backups/download', [$mnbtUserDatabaseController, 'download'], ['scope' => 'user', 'auth' => 'user', 'priority' => 5]);
\MNBT\Http\Router::add('POST', '/v1/user/site/database/backups/restore', [$mnbtUserDatabaseController, 'restore'], ['scope' => 'user', 'auth' => 'user', 'priority' => 5]);
\MNBT\Http\Router::add('POST', '/v1/user/site/database/backups', [$mnbtUserDatabaseController, 'backup'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/database/backups/{id}', [$mnbtUserDatabaseController, 'destroyBackup'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/database/access', [$mnbtUserDatabaseController, 'access'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/database/tables', [$mnbtUserDatabaseController, 'truncateAll'], ['scope' => 'user', 'auth' => 'user']);

// 计划任务（租户隔离由 MN_cron_task 登记保证）
\MNBT\Http\Router::add('GET', '/v1/user/site/crontabs', [$mnbtUserCrontabController, 'index'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/site/crontabs', [$mnbtUserCrontabController, 'store'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/crontabs/{id}', [$mnbtUserCrontabController, 'update'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/crontabs/{id}', [$mnbtUserCrontabController, 'destroy'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/site/crontabs/{id}/toggle', [$mnbtUserCrontabController, 'toggle'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/site/crontabs/{id}/run', [$mnbtUserCrontabController, 'execute'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/site/crontabs/{id}/logs', [$mnbtUserCrontabController, 'logs'], ['scope' => 'user', 'auth' => 'user']);

// 站点基础操作
\MNBT\Http\Router::add('PUT', '/v1/user/site/php', [$mnbtUserSiteController, 'php'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/site/password-protection', [$mnbtUserSiteController, 'addPasswordDir'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/password-protection', [$mnbtUserSiteController, 'deletePasswordDir'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/default-doc', [$mnbtUserSiteController, 'defaultDoc'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/site/rewrite', [$mnbtUserSiteController, 'rewrite'], ['scope' => 'user', 'auth' => 'user', 'response' => 'text']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/rewrite', [$mnbtUserSiteController, 'saveRewrite'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/run-path', [$mnbtUserSiteController, 'runPath'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/profile/passwords', [$mnbtUserSiteController, 'passwords'], ['scope' => 'user', 'auth' => 'user']);

// 站点用量与增强
\MNBT\Http\Router::add('POST', '/v1/user/site/import-sql', [$mnbtUserSiteUsageController, 'importSql'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/site/refresh-usage', [$mnbtUserSiteUsageController, 'refreshUsage'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/site/gzip', [$mnbtUserSiteUsageController, 'gzip'], ['scope' => 'user', 'auth' => 'user']);

// 一键部署
\MNBT\Http\Router::add('GET', '/v1/user/apps/deploy/form', [$mnbtUserAppDeployController, 'form'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/apps/deploy', [$mnbtUserAppDeployController, 'deploy'], ['scope' => 'user', 'auth' => 'user']);

// 面板列表与初始化数据
\MNBT\Http\Router::add('GET', '/v1/user/monitor/tasks', [$mnbtUserPanelController, 'monitorTasks'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/monitor/logs', [$mnbtUserPanelController, 'monitorLogs'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/notices', [$mnbtUserPanelController, 'notices'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/site/database/backups', [$mnbtUserPanelController, 'backups'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/apps', [$mnbtUserAppCatalogController, 'deployable'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/site/password-dirs', [$mnbtUserAppCatalogController, 'passwordDirs'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/panel/init', [$mnbtUserPanelInitController, 'init'], ['scope' => 'user', 'auth' => 'user']);

// 在线文件管理（路径一律站点相对路径，规范化在 FileGuard）
\MNBT\Http\Router::add('POST', '/v1/user/files/upload/prepare', [$mnbtUserFileTransferController, 'prepare'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/files/upload', [$mnbtUserFileTransferController, 'upload'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/files/download', [$mnbtUserFileTransferController, 'download'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/files/archive', [$mnbtUserFileArchiveController, 'compress'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/files/extract', [$mnbtUserFileArchiveController, 'extract'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/files/size', [$mnbtUserFileArchiveController, 'size'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/files/access', [$mnbtUserFileArchiveController, 'access'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/files/access', [$mnbtUserFileArchiveController, 'setAccess'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/files/batch', [$mnbtUserFileController, 'destroyBatch'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/files/content', [$mnbtUserFileController, 'read'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/files/content', [$mnbtUserFileController, 'save'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('PUT', '/v1/user/files/name', [$mnbtUserFileController, 'rename'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/files/copy', [$mnbtUserFileCopyController, 'copy'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('GET', '/v1/user/files', [$mnbtUserFileController, 'index'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('POST', '/v1/user/files', [$mnbtUserFileController, 'create'], ['scope' => 'user', 'auth' => 'user']);
\MNBT\Http\Router::add('DELETE', '/v1/user/files', [$mnbtUserFileController, 'destroy'], ['scope' => 'user', 'auth' => 'user']);
