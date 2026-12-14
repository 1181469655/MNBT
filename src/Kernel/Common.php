<?php
if (defined('MNBT_COMMON_BOOTSTRAPPED')) return;
define('MNBT_COMMON_BOOTSTRAPPED', true);
if (!defined('IN_CRONLITE')) define('IN_CRONLITE', true);
define('ROOT', dirname(__DIR__, 2).'/');

// 生产环境：页面不显示错误，但写入本地错误日志，便于排查问题。
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
$runtimeLogDir = ROOT . 'runtime/logs';
if (!is_dir($runtimeLogDir)) {
	@mkdir($runtimeLogDir, 0755, true);
}
$errorLogPath = getenv('MNBT_ERROR_LOG');
if (!$errorLogPath) {
	$errorLogPath = $runtimeLogDir . '/php-error.log';
}
ini_set('error_log', $errorLogPath);
error_reporting(E_ALL);

// 未捕获异常兜底：细节只进日志，页面/AJAX 拿到的是一句话。
// 例外是密钥类错误（MNBT_SecretException）——它的消息就是运维的恢复步骤，必须原文回显。
// 没有这层兜底时 display_errors=0 会直接吐空白 500，运维看不到任何原因。
set_exception_handler(function ($e) {
	error_log('[MNBT] 未捕获异常 ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	if (headers_sent()) return;
	$msg = ($e instanceof MNBT_SecretException)
		? $e->getMessage()
		: '服务器内部错误，请稍后重试；持续出现请查看 runtime/logs/php-error.log';
	$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_POST['gn']) || !empty($_GET['gn']) || !empty($_REQUEST['egn']);
	http_response_code(500);
	if ($is_ajax) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['success' => false, 'qk' => 4, 'code' => $msg, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
	} else {
		echo '<!doctype html><meta charset="utf-8"><title>服务器错误</title><p>' . htmlspecialchars($msg) . '</p>';
	}
});

define('SYS_KEY', 'MNBT');
define('CC_Defender', 1); //防CC攻击开关(1为session模式)
date_default_timezone_set("PRC");
$date = date("Y-m-d H:i:s");
require_once __DIR__ . '/bootstrap.php'; // 自动加载：MNBT\ PSR-4 + 两棵 vendor 树（R2）
include_once(__DIR__ . '/Functions.php');
$sessionSecure = mnbt_request_is_secure();
@ini_set('session.use_strict_mode', '1');
@ini_set('session.cookie_httponly', '1');
@ini_set('session.cookie_samesite', 'Lax');
// php2shell缓解(CVE-2026-109618/CVE-2026-109619)：关闭会话上传进度，仅缓解，仍需升级PHP
@ini_set('session.upload_progress.enabled', '0');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $sessionSecure, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
// 提前初始化 CSRF token 并下发双提交 Cookie，确保即使页面未注入 meta 也能通过 cookie 兜底校验
mnbt_csrf_token();
// R21：基址由 ScopeGateway 统一计算，与入口文件无关（支持 index.php?_r= 与子目录部署）
$mnbtBase = \MNBT\Http\ScopeGateway::computeBase($_SERVER, ROOT);
$sitepath = $mnbtBase['path'];
$siteurl = $mnbtBase['url'];
$siteWebRoot = $mnbtBase['web_root'];
$install_url = $mnbtBase['install_url'];
if(is_file(__DIR__ . '/../Security/Webscan.php')){//360网站卫士
require_once(__DIR__ . '/../Security/Webscan.php');
}
if (!is_file(ROOT.'config.php')) {
	header("Location: " . $install_url);
	exit();
}
require ROOT.'config.php';
if(!defined('SQLITE') && (!$dbconfig['user']||!$dbconfig['pwd']||!$dbconfig['dbname']))//检测安装
{
header("Location: " . $install_url);
exit();
}
//连接数据库
include_once(__DIR__ . '/../Database/Database.php');
$DB=new DB($dbconfig['host'],$dbconfig['user'],$dbconfig['pwd'],$dbconfig['dbname'],$dbconfig['port']);
if(!$DB->get_all_prepare("select * from MN_config where 1"))//检测安装2
{
header("Location: " . $install_url);
exit();
}
	
$siteid=1;
$conf=$DB->get_row_prepare("SELECT * FROM MN_config WHERE id=? limit 1", [$siteid]);//获取系统配置
$password_hash='!@#%!s!0';
include_once(__DIR__ . '/../Security/Secret.php');
$conf['mailpassword']=mnbt_secret_decrypt($conf['mailpassword'] ?? '');//库内邮箱授权码为密文，读入统一还原
	include_once(__DIR__ . '/../Support/Response.php');
include_once(__DIR__ . '/Functions.php');
include_once(__DIR__ . '/../Security/Member.php');
include_once(__DIR__ . '/../Support/Theme.php');
include_once(__DIR__ . '/../Support/Plugin.php');
require_once(__DIR__ . '/../Support/Payment.php');
mnbt_plugins_boot();
?>