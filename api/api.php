<?php
/**
 * A1 外部主机 API：固定保留 MNBT 1.81 的 8 个动作与响应契约。
 * 鉴权与参数校验在本文件完成，业务行为映射到 HostProvisionService。
 */
@header('Content-Type: application/json; charset=UTF-8');
include("../src/Kernel/Common.php");
include("../src/Kernel/Version.php");

function api_json_exit($code, $msg, $extra = []) {
    $result = array_merge([
        'success' => ((int)$code === 200),
        'code' => $code,
        'msg' => $msg,
    ], $extra);
    exit(json_encode($result, JSON_UNESCAPED_UNICODE));
}

if($conf['apiqk']=='false')api_json_exit(100, '错误！APi已关闭！开启方法：系统后台的系统设置->api密钥处开启即可');
$gn=$_GET['gn'] ?? '';
$bh=$_POST['mn_bh'] ?? '';
$key=$_POST['mn_key'] ?? '';
$keye=$_POST['mn_keye'] ?? '';
$mn_vser=$_POST['mn_vs'] ?? 0;
$user=$_POST['username'] ?? '';
if($mn_vser<15)api_json_exit(300, '您的版插件本不支持当前MNBT版本！当前MNBT版本：'.intval($WEBQB/100).'，插件所支持的版本'.$mn_vser);
if(empty($gn) || empty($bh) || empty($key) || empty($keye) || empty($user))api_json_exit(100, '错误！表单填写不完整！');
if($key!=$conf['api']){
    mnbt_log('外部API','API鉴权','API-'.$bh.' '.$user.' 系统密钥错误','鉴权失败',$DB);
    api_json_exit(100, '错误！您的密钥与网站APi密钥不匹配！请您仔细核对后再试！');
}
$cert=$DB->get_row_prepare("SELECT * FROM MN_bt WHERE btdh=? limit 1", [$bh]);
$et_zj=$DB->get_row_prepare("SELECT * FROM MN_zj WHERE user=? limit 1", [$user]);
if(!is_array($cert) || ($cert['qk'] ?? '')=='false')api_json_exit(100, '错误！该宝塔不存在或该宝塔已经被关闭');
$mdjm=md5(mnbt_secret_decrypt($cert['ktmy']).mnbt_secret_decrypt($cert['qmk']));
if($keye!=$mdjm){
    mnbt_log('外部API','API鉴权','API-'.$bh.' '.$user.' 宝塔调用密钥错误','鉴权失败',$DB);
    api_json_exit(100, '错误！您所传输的宝塔调用密钥与该宝塔的调用密钥不匹配！');
}

if($gn=='cfif'){
    api_json_exit(200, '连接验证成功！');
}

$service = new \MNBT\Modules\Host\Open\HostProvisionService($cert, is_array($conf) ? $conf : [], (string)$date);
if($gn=='kt'){
    $res = $service->provision($user, $_POST, is_array($et_zj) ? $et_zj : null);
    api_json_exit($res['code'], $res['msg']);
}

$actions = [
    'zt' => 'pause',
    'xf' => 'renew',
    'jc' => 'unpause',
    'tz' => 'terminate',
    'czmm' => 'resetPassword',
    'zjmode' => 'changeQuota',
];
if(!isset($actions[$gn]))api_json_exit(100, '此功能不存在！请仔细核对开发文档！');
if(!is_array($et_zj))api_json_exit(100, '不存在主机用户名');

$method = $actions[$gn];
if(in_array($gn, ['zt','jc','tz'], true)){
    $res = $service->$method($user, $et_zj);
}else{
    $res = $service->$method($user, $_POST, $et_zj);
}
api_json_exit($res['code'], $res['msg']);
