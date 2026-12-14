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
\MNBT\Http\Router::add('POST', '/v1/user/session', [$mnbtUserSessionController, 'login'], ['scope' => 'user', 'auth' => 'none', 'summary' => '用户登录（含验证码与失败限流）', 'tags' => ['user', 'auth'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/session', [$mnbtUserSessionController, 'logout'], ['scope' => 'user', 'auth' => 'none', 'summary' => '用户注销', 'tags' => ['user', 'auth'], 'errors' => [1100], 'idempotent' => true]);

// 域名与站点统计
\MNBT\Http\Router::add('GET', '/v1/user/domains', [$mnbtUserDomainController, 'index'], ['scope' => 'user', 'auth' => 'user', 'summary' => '已绑定域名列表', 'tags' => ['user', 'domains'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/domains/resolve', [$mnbtUserDomainController, 'resolve'], ['scope' => 'user', 'auth' => 'user', 'summary' => '子目录域名解析列表', 'tags' => ['user', 'domains'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/site/stats', [$mnbtUserSiteStatsController, 'index'], ['scope' => 'user', 'auth' => 'user', 'summary' => '站点访问统计', 'tags' => ['user', 'site'], 'errors' => [1000, 2000, 4000, 5100]]);

// 静态缓存规则
\MNBT\Http\Router::add('PUT', '/v1/user/site/cache', [$mnbtUserCacheController, 'save'], ['scope' => 'user', 'auth' => 'user', 'summary' => '新增或修改静态缓存规则', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/cache', [$mnbtUserCacheController, 'destroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除静态缓存规则', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);

// 首页概况
\MNBT\Http\Router::add('GET', '/v1/user/overview', [$mnbtUserSiteConfigController, 'overview'], ['scope' => 'user', 'auth' => 'user', 'summary' => '首页概况（空间/PHP/FTP/SQL）', 'tags' => ['user', 'site'], 'errors' => [1000]]);

// SSL 与强制 HTTPS
\MNBT\Http\Router::add('POST', '/v1/user/site/ssl/apply', [$mnbtUserSslController, 'apply'], ['scope' => 'user', 'auth' => 'user', 'priority' => 5, 'summary' => '申请或续签 Let\'s Encrypt 证书', 'tags' => ['user', 'ssl'], 'errors' => [1000, 1100, 2000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/site/ssl', [$mnbtUserSslController, 'show'], ['scope' => 'user', 'auth' => 'user', 'summary' => '证书配置回显', 'tags' => ['user', 'ssl'], 'errors' => [1000]]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/ssl', [$mnbtUserSslController, 'save'], ['scope' => 'user', 'auth' => 'user', 'summary' => '手动上传证书与私钥', 'tags' => ['user', 'ssl'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/ssl', [$mnbtUserSslController, 'destroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '关闭 SSL', 'tags' => ['user', 'ssl'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/force-https', [$mnbtUserSslController, 'forceHttps'], ['scope' => 'user', 'auth' => 'user', 'summary' => '开启或关闭强制 HTTPS', 'tags' => ['user', 'ssl'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);

// 防盗链 / 访问日志 / 通知邮箱
\MNBT\Http\Router::add('GET', '/v1/user/site/anti-leech', [$mnbtUserSiteConfigController, 'hotlink'], ['scope' => 'user', 'auth' => 'user', 'summary' => '防盗链配置回显', 'tags' => ['user', 'site'], 'errors' => [1000]]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/anti-leech', [$mnbtUserSiteConfigController, 'saveHotlink'], ['scope' => 'user', 'auth' => 'user', 'summary' => '保存防盗链配置', 'tags' => ['user', 'site'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/site/access-log', [$mnbtUserSiteConfigController, 'accessLog'], ['scope' => 'user', 'auth' => 'user', 'summary' => '生成或刷新站点访问日志', 'tags' => ['user', 'site'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/profile/mail', [$mnbtUserSiteConfigController, 'bindMail'], ['scope' => 'user', 'auth' => 'user', 'summary' => '绑定通知邮箱', 'tags' => ['user', 'profile'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);

// 监控任务与通知
\MNBT\Http\Router::add('POST', '/v1/user/monitor/tasks', [$mnbtUserMonitorController, 'save'], ['scope' => 'user', 'auth' => 'user', 'summary' => '新增或修改监控任务', 'tags' => ['user', 'monitor'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/monitor/tasks/{id}', [$mnbtUserMonitorController, 'destroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除监控任务', 'tags' => ['user', 'monitor'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/monitor/tasks/{id}/toggle', [$mnbtUserMonitorController, 'toggle'], ['scope' => 'user', 'auth' => 'user', 'summary' => '切换监控任务开关', 'tags' => ['user', 'monitor'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/notices/read', [$mnbtUserMonitorController, 'readNotice'], ['scope' => 'user', 'auth' => 'user', 'summary' => '标记通知已读', 'tags' => ['user', 'notices'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);

// 数据库备份与权限（备份列表仍在 panel.php）
\MNBT\Http\Router::add('GET', '/v1/user/site/database/backups/download', [$mnbtUserDatabaseController, 'download'], ['scope' => 'user', 'auth' => 'user', 'priority' => 5, 'summary' => '生成数据库备份下载链接', 'tags' => ['user', 'database'], 'errors' => [1000, 2000, 3000, 5000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/user/site/database/backups/restore', [$mnbtUserDatabaseController, 'restore'], ['scope' => 'user', 'auth' => 'user', 'priority' => 5, 'summary' => '还原数据库备份', 'tags' => ['user', 'database'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/site/database/backups', [$mnbtUserDatabaseController, 'backup'], ['scope' => 'user', 'auth' => 'user', 'summary' => '创建数据库备份', 'tags' => ['user', 'database'], 'errors' => [1000, 1100, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/database/backups/{id}', [$mnbtUserDatabaseController, 'destroyBackup'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除数据库备份并回退已用次数', 'tags' => ['user', 'database'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/database/access', [$mnbtUserDatabaseController, 'access'], ['scope' => 'user', 'auth' => 'user', 'summary' => '设置数据库访问权限', 'tags' => ['user', 'database'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/database/tables', [$mnbtUserDatabaseController, 'truncateAll'], ['scope' => 'user', 'auth' => 'user', 'summary' => '清空数据库所有表', 'tags' => ['user', 'database'], 'errors' => [1000, 1100, 5000], 'idempotent' => true]);

// 计划任务（租户隔离由 MN_cron_task 登记保证）
\MNBT\Http\Router::add('GET', '/v1/user/site/crontabs', [$mnbtUserCrontabController, 'index'], ['scope' => 'user', 'auth' => 'user', 'summary' => '计划任务列表', 'tags' => ['user', 'crontabs'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/user/site/crontabs', [$mnbtUserCrontabController, 'store'], ['scope' => 'user', 'auth' => 'user', 'summary' => '新建计划任务', 'tags' => ['user', 'crontabs'], 'errors' => [1000, 1100, 2000, 4000, 5000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/crontabs/{id}', [$mnbtUserCrontabController, 'update'], ['scope' => 'user', 'auth' => 'user', 'summary' => '编辑计划任务', 'tags' => ['user', 'crontabs'], 'errors' => [1000, 1100, 2000, 3000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/crontabs/{id}', [$mnbtUserCrontabController, 'destroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除计划任务', 'tags' => ['user', 'crontabs'], 'errors' => [1000, 1100, 3000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/site/crontabs/{id}/toggle', [$mnbtUserCrontabController, 'toggle'], ['scope' => 'user', 'auth' => 'user', 'summary' => '启用或暂停计划任务', 'tags' => ['user', 'crontabs'], 'errors' => [1000, 1100, 3000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/site/crontabs/{id}/run', [$mnbtUserCrontabController, 'execute'], ['scope' => 'user', 'auth' => 'user', 'summary' => '立即执行计划任务', 'tags' => ['user', 'crontabs'], 'errors' => [1000, 1100, 3000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/site/crontabs/{id}/logs', [$mnbtUserCrontabController, 'logs'], ['scope' => 'user', 'auth' => 'user', 'summary' => '计划任务执行日志', 'tags' => ['user', 'crontabs'], 'errors' => [1000, 3000, 5100]]);

// 站点基础操作
\MNBT\Http\Router::add('PUT', '/v1/user/site/php', [$mnbtUserSiteController, 'php'], ['scope' => 'user', 'auth' => 'user', 'summary' => '切换站点 PHP 版本', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/site/password-protection', [$mnbtUserSiteController, 'addPasswordDir'], ['scope' => 'user', 'auth' => 'user', 'summary' => '添加密码访问目录', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/site/password-protection', [$mnbtUserSiteController, 'deletePasswordDir'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除密码访问目录', 'tags' => ['user', 'site'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/default-doc', [$mnbtUserSiteController, 'defaultDoc'], ['scope' => 'user', 'auth' => 'user', 'summary' => '修改默认文档', 'tags' => ['user', 'site'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/site/rewrite', [$mnbtUserSiteController, 'rewrite'], ['scope' => 'user', 'auth' => 'user', 'response' => 'text', 'summary' => '读取伪静态规则（纯文本）', 'tags' => ['user', 'site'], 'errors' => [1000]]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/rewrite', [$mnbtUserSiteController, 'saveRewrite'], ['scope' => 'user', 'auth' => 'user', 'summary' => '写入伪静态规则', 'tags' => ['user', 'site'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/run-path', [$mnbtUserSiteController, 'runPath'], ['scope' => 'user', 'auth' => 'user', 'summary' => '设置站点运行目录', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/profile/passwords', [$mnbtUserSiteController, 'passwords'], ['scope' => 'user', 'auth' => 'user', 'summary' => '修改 FTP 与数据库密码', 'tags' => ['user', 'profile'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);

// 站点用量与增强
\MNBT\Http\Router::add('POST', '/v1/user/site/import-sql', [$mnbtUserSiteUsageController, 'importSql'], ['scope' => 'user', 'auth' => 'user', 'summary' => '导入站点目录下的 SQL 文件', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 2000, 3000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/site/refresh-usage', [$mnbtUserSiteUsageController, 'refreshUsage'], ['scope' => 'user', 'auth' => 'user', 'summary' => '刷新站点空间与流量用量', 'tags' => ['user', 'site'], 'errors' => [1000, 1100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/site/gzip', [$mnbtUserSiteUsageController, 'gzip'], ['scope' => 'user', 'auth' => 'user', 'summary' => '开启或关闭 Gzip 压缩', 'tags' => ['user', 'site'], 'errors' => [1000, 1100, 5100], 'idempotent' => true]);

// 一键部署
\MNBT\Http\Router::add('GET', '/v1/user/apps/deploy/form', [$mnbtUserAppDeployController, 'form'], ['scope' => 'user', 'auth' => 'user', 'summary' => '部署前校验并返回安装表单配置', 'tags' => ['user', 'apps'], 'errors' => [1000]]);
\MNBT\Http\Router::add('POST', '/v1/user/apps/deploy', [$mnbtUserAppDeployController, 'deploy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '执行一键部署', 'tags' => ['user', 'apps'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);

// 面板列表与初始化数据
\MNBT\Http\Router::add('GET', '/v1/user/monitor/tasks', [$mnbtUserPanelController, 'monitorTasks'], ['scope' => 'user', 'auth' => 'user', 'summary' => '监控任务列表', 'tags' => ['user', 'monitor'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/monitor/logs', [$mnbtUserPanelController, 'monitorLogs'], ['scope' => 'user', 'auth' => 'user', 'summary' => '监控日志列表', 'tags' => ['user', 'monitor'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/notices', [$mnbtUserPanelController, 'notices'], ['scope' => 'user', 'auth' => 'user', 'summary' => '通知列表', 'tags' => ['user', 'notices'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/site/database/backups', [$mnbtUserPanelController, 'backups'], ['scope' => 'user', 'auth' => 'user', 'summary' => '数据库备份列表', 'tags' => ['user', 'database'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/apps', [$mnbtUserAppCatalogController, 'deployable'], ['scope' => 'user', 'auth' => 'user', 'summary' => '可部署程序列表', 'tags' => ['user', 'apps'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/site/password-dirs', [$mnbtUserAppCatalogController, 'passwordDirs'], ['scope' => 'user', 'auth' => 'user', 'summary' => '密码访问目录列表', 'tags' => ['user', 'site'], 'errors' => [1000]]);
\MNBT\Http\Router::add('GET', '/v1/user/panel/init', [$mnbtUserPanelInitController, 'init'], ['scope' => 'user', 'auth' => 'user', 'summary' => '面板初始化数据', 'tags' => ['user', 'panel'], 'errors' => [1000]]);

// 在线文件管理（路径一律站点相对路径，规范化在 FileGuard）
\MNBT\Http\Router::add('POST', '/v1/user/files/upload/prepare', [$mnbtUserFileTransferController, 'prepare'], ['scope' => 'user', 'auth' => 'user', 'summary' => '查询分片上传已接收字节数', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/files/upload', [$mnbtUserFileTransferController, 'upload'], ['scope' => 'user', 'auth' => 'user', 'summary' => '上传文件分片', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 4000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/files/download', [$mnbtUserFileTransferController, 'download'], ['scope' => 'user', 'auth' => 'user', 'summary' => '生成文件下载链接', 'tags' => ['user', 'files'], 'errors' => [1000, 2000, 3000, 5100]]);
\MNBT\Http\Router::add('POST', '/v1/user/files/archive', [$mnbtUserFileArchiveController, 'compress'], ['scope' => 'user', 'auth' => 'user', 'summary' => '压缩选中文件', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/files/extract', [$mnbtUserFileArchiveController, 'extract'], ['scope' => 'user', 'auth' => 'user', 'summary' => '解压压缩包', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/files/size', [$mnbtUserFileArchiveController, 'size'], ['scope' => 'user', 'auth' => 'user', 'summary' => '统计文件或目录大小', 'tags' => ['user', 'files'], 'errors' => [1000, 2000]]);
\MNBT\Http\Router::add('GET', '/v1/user/files/access', [$mnbtUserFileArchiveController, 'access'], ['scope' => 'user', 'auth' => 'user', 'summary' => '读取文件权限', 'tags' => ['user', 'files'], 'errors' => [1000, 2000, 5100]]);
\MNBT\Http\Router::add('PUT', '/v1/user/files/access', [$mnbtUserFileArchiveController, 'setAccess'], ['scope' => 'user', 'auth' => 'user', 'summary' => '设置文件权限', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/files/batch', [$mnbtUserFileController, 'destroyBatch'], ['scope' => 'user', 'auth' => 'user', 'summary' => '批量删除文件', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/files/content', [$mnbtUserFileController, 'read'], ['scope' => 'user', 'auth' => 'user', 'summary' => '读取文件内容', 'tags' => ['user', 'files'], 'errors' => [1000, 3000, 5100]]);
\MNBT\Http\Router::add('PUT', '/v1/user/files/content', [$mnbtUserFileController, 'save'], ['scope' => 'user', 'auth' => 'user', 'summary' => '保存文件内容', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 3000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('PUT', '/v1/user/files/name', [$mnbtUserFileController, 'rename'], ['scope' => 'user', 'auth' => 'user', 'summary' => '重命名文件或目录', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('POST', '/v1/user/files/copy', [$mnbtUserFileCopyController, 'copy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '复制或剪切文件', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('GET', '/v1/user/files', [$mnbtUserFileController, 'index'], ['scope' => 'user', 'auth' => 'user', 'summary' => '目录浏览', 'tags' => ['user', 'files'], 'errors' => [1000, 2000]]);
\MNBT\Http\Router::add('POST', '/v1/user/files', [$mnbtUserFileController, 'create'], ['scope' => 'user', 'auth' => 'user', 'summary' => '新建文件或目录', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/user/files', [$mnbtUserFileController, 'destroy'], ['scope' => 'user', 'auth' => 'user', 'summary' => '删除单个文件或目录', 'tags' => ['user', 'files'], 'errors' => [1000, 1100, 2000, 5100], 'idempotent' => true]);
