<?php
include("../MPHX/common.php");
@header('Content-Type: text/html; charset=UTF-8');

// gn 可能未传：显式取值，避免 PHP 8 未定义变量告警
$egn = isset($_REQUEST['gn']) ? (string)$_REQUEST['gn'] : '';

if($conf['yzme']=='true')exit("<script language='javascript'>alert('后台已经开启控制面板验证码登陆无法进行一键登录！');window.location.href='./login.php';</script>");

if($egn=='logine'){
if(isset($_REQUEST['username']) && isset($_REQUEST['password'])){
	$user=daddslashes($_REQUEST['username']);
	$pass=daddslashes($_REQUEST['password']);
	$ip=mnbt_client_ip();
	// 一键登录是可直接 GET 的入口，必须与主登录同一套防爆破，否则等于绕过验证码与限流
	if (mnbt_throttle_exceeded('login_idcdl', $ip, 10, 600)) {
		exit('{"code":"失败次数过多，请 10 分钟后再试！"}');
	}
	if(strpos($user,'"') || strpos($user,"'") || strpos($user,',') || strpos($user,'/') || strpos($user,"\\"))exit('{"code":"账号不能包含危险字符！"}');
	$wedsv=$DB->get_row_prepare("SELECT * FROM MN_zj WHERE user=? limit 1", [$user]);
	$stored_pass=is_array($wedsv) ? mnbt_secret_decrypt($wedsv['pass'] ?? '') : '';
	if(is_array($wedsv) && hash_equals((string)$wedsv['user'], (string)$user) && hash_equals((string)$stored_pass, (string)$pass)) {
		mnbt_throttle_clear('login_idcdl', $ip);
		// session 用库里的值算，与 MPHX/member.php 的校验口径完全一致
		$session=md5($wedsv['user'].$stored_pass.$password_hash);
		$token=authcode("{$user}\t{$session}", 'ENCODE', SYS_KEY);
		mnbt_rotate_login_session();
		mnbt_set_auth_cookie("user_token", $token, time() + 604800);
		header("Location:index.php");
		exit;
	}else{
		mnbt_throttle_hit('login_idcdl', $ip, 600);
		exit('用户名或密码错误！');
	}
}
}elseif($egn=='xz'){
	// 显式退出登录：只有走到这里才清除 cookie，避免"登录失败顺带被登出"
	mnbt_set_auth_cookie("user_token", "", time() - 604800);
	header("Location:login.php");
	exit;
}else{
exit('错误代码-404');}
?>
