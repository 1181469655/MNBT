<?php
/*
 * 用户端 URL 监控和通知任务
 * 建议每15秒执行一次
 * 访问地址（HMAC 签名，±300 秒有效）：
 *   /jk_monitor.php?t=<unix秒>&sign=<hash_hmac('sha256','jk_monitor|<t>',API密钥)>
 */
include("./src/Kernel/Common.php");
include_once("./src/Support/Monitor.php");
if(!mnbt_cron_auth_check('jk_monitor')) exit('密钥错误');

$runner = new \MNBT\Modules\Ops\Cron\MonitorCron();
$done = $runner->run($DB);

if (function_exists('mnbt_do_action')) {
    mnbt_do_action('cron', ['source' => 'jk_monitor', 'done' => $done]);
}

echo '执行完成，检测任务：'.$done;
