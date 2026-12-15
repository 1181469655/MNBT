<?php
/*
 * 网页空间及数据库空间和流量使用情况监控文件
 * 会自动判断是否超出大小以及暂停超出的站点
 * 建议10分钟执行一次（不建议低于1分钟）
 * 访问地址（HMAC 签名，±300 秒有效）：
 *   /jk.php?t=<unix秒>&sign=<hash_hmac('sha256','jk|<t>',API密钥)>&gn=需要监控的功能(wq为数据库空间和网页，fh为流量监控)
 * 2022©梦奈
 */
include("./src/Kernel/Common.php");
if(\MNBT\Support\SiteConfig::get('xf.qk', 0))
{
    exit('由于更新后必须进行一次系统修复，暂时无法使用这功能！');
}
if(!mnbt_cron_auth_check('jk'))
{
    exit('密钥错误');
}
require_once ROOT . 'src/Support/BtApi.php';

$gn = (string)($_GET['gn'] ?? '');
$runner = new \MNBT\Modules\Ops\Cron\HostUsageCron($DB, $conf, $date);
$out = $runner->run($gn);
if ($out === null) {
    exit('该功能不存在！');
}
echo $out;
