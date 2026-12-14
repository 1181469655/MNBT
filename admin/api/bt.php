<?php
if (!defined('IN_CRONLITE')) exit('Access Denied');

if($egn=='addbt') {
	$ip=daddslashes($_POST['ip']);
	$dk=daddslashes($_POST['dk']);
	$key=daddslashes($_POST['key']);
	$bh=trim(daddslashes($_POST['bh']));
	$btos=daddslashes($_POST['btos']);
	$urlla=daddslashes($_POST['urlla']);
	$ftpdz=daddslashes($_POST['ftpdz']);
	$xieyi=daddslashes($_POST['xieyi']);
	$kg=daddslashes($_POST['kg']);
	// 宝塔编号(btdh)是节点寻址标识：PHP 版本管理、主机(MN_zj.ssbt)关联等都按它查询，
	// 空编号或重复编号会导致节点解析错乱，必须强制唯一
	if($bh==='') json_exit('宝塔编号不能为空！PHP版本管理等功能依赖编号定位宝塔');
	if($DB->get_row_prepare("SELECT id FROM MN_bt WHERE btdh=? LIMIT 1", [$bh])) json_exit('宝塔编号已存在，请更换一个编号');
	$rowe=$DB->get_row_prepare("SELECT * FROM MN_bt WHERE 1 order by id desc limit 1");
	$id=$rowe['id']+1;
	$dati='ikj'.$date.mt_rand(100,10000).mt_rand(10,99999).'sql';
	$kiterw=mt_rand(1,100);
	$ktmy=md5($dati);
	$qmk=md5($kiterw);
	logjl($user,'添加宝塔','添加了一个编号为'.$bh.'的宝塔','添加成功',$DB);
	if($DB->query_prepare("INSERT INTO `MN_bt` (`id`, `btip`, `btdk`, `btmy`, `date`, `ktmy`, `qmk`, `btdh`, `qk`, `btos`, `als`, `ptl`, `ftpdz`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", [$id, $ip, $dk, mnbt_secret_encrypt($key), $date, mnbt_secret_encrypt($ktmy), mnbt_secret_encrypt($qmk), $bh, $kg, $btos, $urlla, $xieyi, $ftpdz])) {
		// 添加成功后自动检测并设置默认 PHP 版本（非阻塞）
		if (is_file(SYSTEM_ROOT . 'bt_php.function.php')) {
			require_once SYSTEM_ROOT . 'bt_php.function.php';
			mnbt_node_auto_detect_php($bh);
		}
		json_exit('添加成功');
	} else {
		json_exit('添加失败'.$DB->error());
	}
	return;
}
if($egn=='btsc') {
	$id=$_POST['id'];
	logjl($user,'删除宝塔','删除了ID为'.$id.'的宝塔','删除成功',$DB);
	$cres=$DB->get_row_prepare("SELECT * FROM MN_bt WHERE id=? limit 1", [$id]);
	$ssbt=$cres['btdh'];
	if($DB->query_prepare("DELETE FROM MN_bt WHERE id=? limit 1", [$id])) {
		$rs=$DB->get_all_prepare("SELECT * FROM MN_zj WHERE ssbt=? order by id desc limit 9999", [$ssbt]);
		if (is_array($rs)) {
			foreach($rs as $res) {
				$bjyr=$res['id'];
				$DB->query_prepare("DELETE FROM MN_zj WHERE id=? limit 1", [$bjyr]);
			}
		}
		json_exit('删除成功');
	} else {
		json_exit('删除失败'.$DB->error());
	}
	return;
}
if($egn=='btsj') {
	$id=$_POST['id'];
	$cres=$DB->get_row_prepare("SELECT * FROM MN_bt WHERE id=? limit 1", [$id]);
	exit('{"code":"1","ip":"'.$cres['btip'].'","dk":"'.$cres['btdk'].'","my":"'.mnbt_secret_decrypt($cres['btmy']).'","kg":"'.$cres['qk'].'","btos":"'.$cres['btos'].'"}');
	return;
}
if($egn=='xgjl') {
	$id=daddslashes($_POST['id']);
	$ip=daddslashes($_POST['ip']);
	$dk=daddslashes($_POST['dk']);
	$key=daddslashes($_POST['key']);
	$kg=daddslashes($_POST['kg']);
	$btos=daddslashes($_POST['btos']);
	$urlla=daddslashes($_POST['urlla']);
	$ftpdz=daddslashes($_POST['ftpdz']);
	$xieyi=daddslashes($_POST['xieyi']);
	// 密钥解密失败时编辑表单回填为空，直接保存会把空字符串写进 btmy 覆盖掉原密文（永久失去节点密钥）。
	// 提交为空且库里现存的是解不开的 enc1: 密文时，保留原密文不动。
	$stored=$DB->get_row_prepare("SELECT btmy FROM MN_bt WHERE id=? limit 1", [$id]);
	$btmy_field=mnbt_secret_keep_unreadable($key, is_array($stored)?$stored['btmy']:'');
	logjl($user,'修改宝塔','对ID为'.$id.'的宝塔进行了修改','修改成功',$DB);
	if($DB->query_prepare("update `MN_bt` set `btip` =?,`btdk` =?,`btmy` =?,`qk` =?,`btos` =?,`als` =?,`ptl` =?,`ftpdz` =? where `id`=?", [$ip,$dk,$btmy_field,$kg,$btos,$urlla,$xieyi,$ftpdz,$id]))json_exit('修改成功'); else json_exit('修改失败'.$DB->error());
	return;
}
if($egn=='mnbt') {
	include("../MPHX/BL.php");
	include_once("../MPHX/github_updater.php");
	// 只走 GitHub Release 检查更新，不再回连自建服务器，也不再校验 authcode
	$content = mnbt_updater_check();
	$total = mnbt_version();
	if($content['ok']!=1) {
		$cl='mdi-cloud-off';
		$gx='暂时无法检查更新：'.$content['error'];
	} elseif($content['can_update']==1) {
		$cl='mdi-arrow-up-bold-circle';
		$gx='已经有新版本推出！请前往系统管理->系统更新处进行更新';
	} else {
		$cl='mdi-bookmark-check';
		$gx='您使用的已是最新版本！';
	}
	exit(json_encode([
		'cl'=>$cl,
		'gx'=>$gx,
		'vs'=>$total,
		'gg'=>'',
		'newver'=>$content['latest'],
		'cver'=>$content['current'],
		'canupdate'=>$content['can_update'],
	],256));
}
if($egn=='listbt') {
	//宝塔列表
	$sorting=strtoupper($_POST['sortOrder']??'')==='DESC'?'DESC':'ASC';
	$paixu=preg_replace('/[^a-zA-Z0-9_]/','',$_POST['sort']??'id')?:'id';
	$pagesize=intval($_POST['limit']);
	$pageu=(intval($_POST['page'])-1) * $pagesize;
	$countdata=$DB->count_prepare("SELECT count(*) from MN_bt WHERE 1");
	$data=["total"=>$countdata];
	$rows=$DB->get_all_prepare("SELECT * FROM MN_bt order by $paixu $sorting limit $pageu,$pagesize");
	// 计算调用密钥 dymy = md5(ktmy.qmk)，前端直接用不需要算 md5;btmy 解密供编辑表单回填
	// sec_unreadable=1 表示库里是解不开的 enc1: 密文(config.php 缺原密钥)。此时密钥/调用密钥一律留空，
	// 由前端显式提示"密钥不可用"，不能拿 md5('') 冒充一个看起来正常的调用密钥
	foreach($rows as &$r){
		$r['sec_unreadable'] = (mnbt_secret_is_unreadable($r['btmy']) || mnbt_secret_is_unreadable($r['ktmy']) || mnbt_secret_is_unreadable($r['qmk'])) ? 1 : 0;
		$r['btmy'] = mnbt_secret_decrypt($r['btmy']);
		$r['ktmy'] = mnbt_secret_decrypt($r['ktmy']);
		$r['qmk'] = mnbt_secret_decrypt($r['qmk']);
		$r['dymy'] = $r['sec_unreadable'] ? '' : md5($r['ktmy'].$r['qmk']);
	}
	unset($r);
	$data["rows"]=$rows;
	exit(json_encode($data));
	return;
}
if($egn=='btztjc') {
	$btid = intval($_POST['btid']);
	$cert = $DB->get_row_prepare("SELECT * FROM MN_bt WHERE id=? limit 1", [$btid]);
	if(!$cert) {
		exit(json_encode(['qk'=>0,'code'=>'宝塔不存在','titco'=>'text-danger']));
	}
	// 密钥解不开时请求一定会被宝塔判成"密钥校验失败"，这一步先说清楚是本机密钥丢了，别去查白名单
	if (mnbt_secret_is_unreadable($cert['btmy'])) {
		exit(json_encode(['qk'=>0,'code'=>'宝塔接口密钥无法解密：config.php 里缺少（或已换掉）当初的加密密钥 $mnbt_secret_key。请从备份恢复原 config.php，或在宝塔列表重新录入该节点的接口密钥；这与宝塔 API 白名单无关。','titco'=>'text-danger'], JSON_UNESCAPED_UNICODE));
	}
	include_once(SYSTEM_ROOT."bt_api.php");
	$protocol = $cert['ptl']=='true'?'https':'http';
	$bt_url = $protocol.'://'.$cert['btip'].':'.$cert['btdk'];
	$api = new bt_api($bt_url, $cert['btmy']);
	// 宝塔在 API 未开启、调用 IP 未加白名单时返回 status=false，统一引导用户检查白名单
	$ip_hint = '请登录宝塔面板，进入 面板设置 → API接口，确认接口已开启并将本系统服务器IP加入白名单后重试';
	try {
		$result = $api->btapi_version();
		if(is_array($result) && isset($result['status']) && ($result['status'] === false || $result['status'] === 0 || $result['status'] === '0')) {
			$msg = (string)($result['msg'] ?? '面板返回错误');
			exit(json_encode(['qk'=>0,'code'=>'拉取宝塔版本失败：'.$msg.'。'.$ip_hint,'titco'=>'text-danger'], JSON_UNESCAPED_UNICODE));
		}
		if(is_array($result)) {
			$version = '';
			foreach (['version', 'panel_version', 'btversion'] as $vk) {
				if (!empty($result[$vk]) && is_scalar($result[$vk])) { $version = (string)$result[$vk]; break; }
			}
			exit(json_encode([
				'qk' => 1,
				'code' => '通信正常'.($version !== '' ? '，宝塔版本 '.$version : ''),
				'version' => $version,
				'titco' => 'text-success',
			], JSON_UNESCAPED_UNICODE));
		}
		// 非数组响应：多为宝塔返回了非 JSON 内容（如安全入口拦截页）
		$raw = is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
		$detail = ($raw && $raw !== 'null') ? '：'.mb_substr($raw, 0, 120) : '';
		exit(json_encode(['qk'=>0,'code'=>'无法拉取宝塔版本'.$detail.'。'.$ip_hint,'titco'=>'text-danger'], JSON_UNESCAPED_UNICODE));
	} catch (Throwable $e) {
		exit(json_encode(['qk'=>0,'code'=>'连接失败：'.$e->getMessage().'。'.$ip_hint,'titco'=>'text-danger'], JSON_UNESCAPED_UNICODE));
	}
}

// ====== 节点 PHP 版本管理（系统底层，独立于插件） ======

if ($egn === 'list_node_php') {
	$btdh = trim((string)($_POST['btdh'] ?? ''));
	if ($btdh === '') {
		exit(json_encode(['qk' => 0, 'msg' => '请指定节点']));
	}
	require_once SYSTEM_ROOT . 'bt_php.function.php';
	$result = mnbt_node_php_list($btdh);
	if (!$result['ok']) {
		exit(json_encode(['qk' => 0, 'msg' => $result['msg'], 'raw' => $result['raw'] ?? null], JSON_UNESCAPED_UNICODE));
	}
	$currentDefault = mnbt_node_get_php($btdh);
	exit(json_encode(['qk' => 1, 'versions' => $result['versions'], 'latest' => $result['latest'], 'current_default' => $currentDefault]));
}

if ($egn === 'auto_detect_node_php') {
	$btdh = trim((string)($_POST['btdh'] ?? ''));
	if ($btdh === '') {
		exit(json_encode(['qk' => 0, 'msg' => '请指定节点']));
	}
	require_once SYSTEM_ROOT . 'bt_php.function.php';
	$result = mnbt_node_auto_detect_php($btdh);
	if (!$result['ok']) {
		exit(json_encode(['qk' => 0, 'msg' => $result['msg']]));
	}
	exit(json_encode(['qk' => 1, 'version' => $result['version'], 'msg' => $result['msg']]));
}

if ($egn === 'set_node_php') {
	$btdh = trim((string)($_POST['btdh'] ?? ''));
	$version = trim((string)($_POST['version'] ?? ''));
	if ($btdh === '' || $version === '') {
		exit(json_encode(['qk' => 0, 'msg' => '参数不完整']));
	}
	require_once SYSTEM_ROOT . 'bt_php.function.php';
	if (!mnbt_node_set_php($btdh, $version)) {
		exit(json_encode(['qk' => 0, 'msg' => '保存失败']));
	}
	exit(json_encode(['qk' => 1, 'msg' => '已设置节点 ' . htmlspecialchars($btdh) . ' 的默认 PHP 版本为 ' . $version]));
}

return;
