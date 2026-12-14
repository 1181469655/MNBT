<?php
error_reporting(0);
@header('Content-Type: text/html; charset=UTF-8');
define('IN_CRONLITE', true);
include_once __DIR__ . '/../src/Kernel/Version.php';
include_once __DIR__ . '/../src/Support/Response.php';
include_once __DIR__ . '/../src/Database/Migrations.php';

/**
 * 安装向导接口（R23 薄入口）：只做引导、PHP 8.2 硬校验与步骤分发，
 * 全部业务逻辑在 src/Installer/*（环境检测、数据库、Schema、管理员、站点、完成）。
 * 前端契约（action 名与 Res 包络）保持不变。
 */

function Res(int $code, string $msg = '返回信息', ?array $data = null, ?int $redirect = null)
{
    return Response::json($code, $msg, $data, $redirect);
}

// PHP 安全版本检测：分支 => 最低已修补版本的表、EOL 判定与全部文案的唯一来源在 src/Kernel/Version.php 的
// mnbt_php_security_status()。本函数只做"告知"，不做"拒绝"：
// status = ok（已修复）/ warning（分支有补丁但当前构建过旧）/ eol（分支已停更，永不修复）。
function mnbt_php_security_gate()
{
    $sec = mnbt_php_security_status();
    return array('status' => $sec['status'], 'msg' => $sec['msg'], 'text' => $sec['text']);
}

// 操作者是否已明确勾选"已知悉 PHP 未修复 php2shell，风险自负"。
function mnbt_php_risk_acked()
{
    $ack = isset($_POST['php_risk_ack']) ? strtolower(trim((string)$_POST['php_risk_ack'])) : '';
    return in_array($ack, array('1', 'true', 'yes', 'on'), true);
}

// PHP < 8.2 的可读硬校验：必须发生在加载 src/Installer（8.x 语法）之前，
// 旧 PHP 上跑这段入口本身仍是 7.x 兼容语法，退出时给"缺什么、怎么装"级结论。
if (PHP_VERSION_ID < 80200) {
    exit(Res(0, 'MNBT 需要 PHP >= 8.2（当前 ' . PHP_VERSION . '）。请先在服务器上切换/升级 PHP 版本再运行安装向导；本系统不再兼容 PHP 7.4 及以下。'));
}

use MNBT\Installer\AdminStep;
use MNBT\Installer\DatabaseStep;
use MNBT\Installer\EnvironmentCheck;
use MNBT\Installer\FinishStep;
use MNBT\Installer\InstallerState;
use MNBT\Installer\SchemaStep;
use MNBT\Installer\SiteStep;

require_once '../src/Kernel/bootstrap.php'; // PSR-4 自动加载（MNBT\ => src/）

$state = new InstallerState();
$action = isset($_GET['action']) ? $_GET['action'] : 'index';

// 重复安装拦截：install.lock 存在即视为已安装（所有 action 一致，前端据此显示已安装提示）
if ($state->lockExists()) {
    exit(Res(1, '已安装', ['vs' => mnbt_version_num(), 'is_install' => true], 1));
}

switch ($action) {
    case 'index':
        echo Res(1, '基础信息返回', ['vs' => mnbt_version_num()]);
        break;

    case 'system':
        $env = EnvironmentCheck::summary();
        $php_gate = $env['security'];
        // 版本未修复只作为"警示"上报（is_php_warning），不作为阻断项
        echo Res(1, '系统基础环境监测', [
            'vs' => [
                'info' => PHP_VERSION,
                'is_vs_install' => ($php_gate['status'] === 'ok'),
                'php_status' => $php_gate['status'],
                'is_php_warning' => ($php_gate['status'] !== 'ok'),
                'php_text' => $php_gate['text'],
                'tip' => $php_gate['msg'],
            ],
            'curl_exec' => function_exists('curl_exec'),
            'env' => $env,
        ]);
        break;

    case 'database_info_wire':
        $php_gate = mnbt_php_security_gate();
        if ($php_gate['status'] !== 'ok' && !mnbt_php_risk_acked()) {
            exit(Res(0, '当前 PHP 版本未修复 php2shell，请先在「环境监测」步骤勾选「我已知悉当前 PHP 未修复 php2shell，风险自负，继续安装」后再提交。'));
        }
        $r = DatabaseStep::save($state, $_POST);
        exit(Res($r['ok'] ? 1 : 0, $r['msg'], $r['data']));

    case 'check_upgrade':
        $r = SchemaStep::detect($state);
        echo Res(1, '升级检测完成', $r);
        break;

    case 'repair':
        $rep = SchemaStep::repair($state);
        if (!$rep['ok']) {
            exit(Res(0, '修复失败！成功' . $rep['applied'] . '项，失败' . $rep['failed'] . '项，错误信息：' . $rep['error']));
        }
        $lock_err = FinishStep::writeLock($state);
        if ($lock_err !== '') exit(Res(0, $lock_err));
        echo Res(1, '修复完成！成功' . $rep['applied'] . '项，失败' . $rep['failed'] . '项', array('tbl_map' => $rep['tbl_map']));
        break;

    case 'install':
        $php_gate = mnbt_php_security_gate();
        if ($php_gate['status'] !== 'ok' && !mnbt_php_risk_acked()) {
            exit(Res(0, '当前 PHP 版本未修复 php2shell，请先勾选「我已知悉当前 PHP 未修复 php2shell，风险自负，继续安装」后再执行安装。'));
        }
        $admin = AdminStep::validate(
            isset($_POST['admin_user']) ? trim((string)$_POST['admin_user']) : '',
            isset($_POST['admin_pwd']) ? (string)$_POST['admin_pwd'] : ''
        );
        if (!$admin['ok']) exit(Res(0, $admin['msg']));
        $site = SiteStep::validate(
            isset($_POST['site_name']) ? trim((string)$_POST['site_name']) : '',
            isset($_POST['site_qq']) ? trim((string)$_POST['site_qq']) : '',
            isset($_POST['site_gg']) ? trim((string)$_POST['site_gg']) : ''
        );
        if (!$site['ok']) exit(Res(0, $site['msg']));

        $dbconfig = $state->dbconfig();
        if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
            exit(Res(0, '请先填写好数据库并保存后再安装！', null, 1));
        }

        $install_mode = isset($_POST['install_mode']) ? (string)$_POST['install_mode'] : 'install';
        $res = SchemaStep::run($state, $install_mode);
        if (!$res['ok']) {
            exit(Res(0, '安装失败！SQL成功' . $res['applied'] . '句，失败' . $res['failed'] . '句，本系统支持 MySQL 5.6 ~ 8.x，请检查数据库账号是否有建表权限（SQL 报错已列出失败语句），错误信息：' . $res['error']));
        }

        // 站点与管理员写入（含 skip 模式：只更新配置不动表结构）
        try {
            $db = MNBT\Database\Connection::pdo($dbconfig);
            SiteStep::apply($db, $site['data']['site_name'], $site['data']['site_qq'], $site['data']['site_gg'], date('Y-m-d'));
            AdminStep::apply($db, $admin['data']['admin_user'], $admin['data']['admin_pwd']);
        } catch (\RuntimeException $e) {
            exit(Res(0, $e->getMessage()));
        }

        // 生成 config.php（含全新加密密钥；已存在则保护旧密钥不动）与安装锁
        $secret = '';
        $cfg_err = FinishStep::writeConfig($state, $secret);
        if ($cfg_err !== '') exit(Res(0, $cfg_err));
        $lock_err = FinishStep::writeLock($state);
        if ($lock_err !== '') exit(Res(0, $lock_err));
        $state->reset();

        // 安装完成自动校验（游标/管理员），不通过仍然完成安装但把问题带给前端
        $verify = FinishStep::verify($state, $install_mode !== 'skip');

        if ($install_mode === 'upgrade') {
            exit(Res(1, '升级完成！已保留原有数据，成功更新至 ' . mnbt_version(), ['verify' => $verify]));
        }
        if ($install_mode === 'skip') {
            exit(Res(1, '安装完成（保留原表并更新站点/管理员配置）', ['verify' => $verify]));
        }
        exit(Res(1, '安装成功！', ['verify' => $verify]));

    default:
        exit(Res(0, '不存在的action'));
}
