<?php
if (!defined('IN_CRONLITE')) exit('Access Denied');

if($egn=='xtxf') {
	include("./class.php");
	// xx 为动作数组，xe 为更新开关；两者都可能未传
	$xf_xx = isset($_POST['xx']) ? json_decode((string)$_POST['xx'], true) : null;
	if (!is_array($xf_xx)) $xf_xx = [];
	foreach($xf_xx as $val) {
		if($val=='1') {
			$all_bt=$DB->get_all_prepare("SELECT * FROM MN_bt where `qk`<>'false'");
			if (!is_array($all_bt)) $all_bt = [];
			foreach ($all_bt as $res) {
				//修复网站/修复FTP/数据库ID
                $bt_dh=$res['btdh'];
                $btipe=($res['ptl']=='true'?'https':'http').'://'.$res['btip'].':'.$res['btdk'];
                $btkeye=$res['btmy'];
                $api = new bt_api($btipe,$btkeye);
                $r_sites = $api->sjlist('sites');
                $r_ftps = $api->sjlist('ftps');
                $r_databases = $api->sjlist('databases');

                // 站点名/FTP 名/库名来自宝塔接口，属外部数据：一律参数化，不再拼字符串
                $sites = (is_array($r_sites) && isset($r_sites['data']) && is_array($r_sites['data'])) ? $r_sites['data'] : [];
                foreach($sites as $v) {
                    if (!is_array($v) || !isset($v['id'], $v['name'])) continue;
                    $DB->query_prepare("update `MN_zj` set `btid` =? where `sqldz`=? and `ssbt`=?", [(string)$v['id'], (string)$v['name'], (string)$res['btdh']]);
                }

                $ftps = (is_array($r_ftps) && isset($r_ftps['data']) && is_array($r_ftps['data'])) ? $r_ftps['data'] : [];
                foreach($ftps as $v) {
                    if (!is_array($v) || !isset($v['id'], $v['name'])) continue;
                    $DB->query_prepare("update `MN_zj` set `ftpid` =? where `user`=? and `ssbt`=?", [(string)$v['id'], (string)$v['name'], (string)$res['btdh']]);
                }

                $dbs = (is_array($r_databases) && isset($r_databases['data']) && is_array($r_databases['data'])) ? $r_databases['data'] : [];
                foreach($dbs as $v) {
                    if (!is_array($v) || !isset($v['id'], $v['name'])) continue;
                    $DB->query_prepare("update `MN_zj` set `hxd` =? where `user`=? and `ssbt`=?", [(string)$v['id'], (string)$v['name'], (string)$res['btdh']]);
                }
			}
		} elseif($val=='3') {
			if(file_exists('../user/cs.php') || file_exists('../user/mysql/qadmin.php')) {
				@unlink('../user/cs.php');
				//无用文件删除
				@unlink('../user/mysql/qadmin.php');
				//旧的数据库操作文件删除
				@rmdir('../user/mysql');
				//旧的数据库操作文件删除
				@unlink('../xy.php');
				//协议文件名已经从V1.6版本后改名为xy.html
				@unlink('./log.php');
				//log日志列表文件删除，因为日志功能已暂时废弃
			}
		}
	}
	//程序配置文件修改
	include("../cf_up.php");
	if(isset($_POST['xe']) && isset($mn_conf['xf']['gne']) && $_POST['xe']==$mn_conf['xf']['gne']) {
		$mn_conf['xf']['qk']=0;
		$kr_sxy=ary_asd($mn_conf);
		file_put_contents("../cf_up.php",'<?php $mn_conf=array('.$kr_sxy.');?>');
	}
	json_exit('修复完成');
}
return;
