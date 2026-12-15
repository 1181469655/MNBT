<?php
/*
 * Docker 到期软删与物理清理定时任务
 * 建议每 30 分钟执行一次
 * 访问地址（HMAC 签名，±300 秒有效）：
 *   /docker_cron.php?t=<unix秒>&sign=<hash_hmac('sha256','docker_cron|<t>',API密钥)>
 *
 * 流程：
 *   1) active 但已到期 → qk=expired, expired_at=到期时间
 *   2) expired 满 7 天 → 删除节点容器，qk=pruned, prune_due=当天
 *   3) pruned 满 7 天 → 物理删除用户行
 */
include("./src/Kernel/Common.php");
include_once ROOT . 'src/Support/BtDocker.php';
if (!mnbt_cron_auth_check('docker_cron')) exit('密钥错误');
@header('Content-Type: text/plain; charset=UTF-8');

$runner = new \MNBT\Modules\Ops\Cron\DockerCron();
$log = $runner->run($DB);

echo 'docker_cron done @ ' . date('Y-m-d H:i:s') . PHP_EOL;
echo implode(PHP_EOL, $log);
