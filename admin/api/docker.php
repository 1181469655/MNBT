<?php
if (!defined('IN_CRONLITE')) exit('Access Denied');

/**
 * Docker 管理 AJAX 模块（admin/ajax.php 分发）
 * 指令前缀：docker_*
 * 依赖：bt_docker（节点容器/配置查询）、docker.member（密码哈希）
 * 节点独立于 MN_bt，存于 MN_docker_node
 */
include_once SYSTEM_ROOT . 'bt_docker.php';
include_once SYSTEM_ROOT . 'docker.member.php';

/** 根据 MN_docker_node.id 构造 bt_docker 实例 */
function docker_admin_node_instance($nodeId)
{
	global $DB;
	$node = $DB->get_row_prepare("SELECT * FROM MN_docker_node WHERE id=? limit 1", [(int)$nodeId]);
	if (!$node) return [null, null];
	$url = ($node['ptl'] === 'true' ? 'https' : 'http') . '://' . $node['btip'] . ':' . $node['btdk'];
	return [new bt_docker($url, $node['btmy']), $node];
}

// ========================================================================
//  Docker 节点管理（独立于 MN_bt）
// ========================================================================

// ===== 节点列表 =====
if ($egn === 'docker_node_list') {
	$rows = $DB->get_all_prepare("SELECT * FROM MN_docker_node ORDER BY id DESC") ?: [];
	// btmy/ktmy/qmk 解密：btmy 供编辑表单回填，ktmy/qmk 回填防误清空（列表页只显示"已设置"标记）
	// sec_unreadable=1：库里是解不开的 enc1: 密文（config.php 缺原密钥），密钥一律为空，前端据此提示不可用
	foreach ($rows as &$r) {
		$r['sec_unreadable'] = (mnbt_secret_is_unreadable($r['btmy']) || mnbt_secret_is_unreadable($r['ktmy']) || mnbt_secret_is_unreadable($r['qmk'])) ? 1 : 0;
		$r['btmy'] = mnbt_secret_decrypt($r['btmy']);
		$r['ktmy'] = mnbt_secret_decrypt($r['ktmy']);
		$r['qmk'] = mnbt_secret_decrypt($r['qmk']);
	}
	unset($r);
	exit(json_encode(['code' => 0, 'msg' => '', 'count' => count($rows), 'data' => $rows], JSON_UNESCAPED_UNICODE));
}

// ===== 添加节点 =====
if ($egn === 'docker_node_add') {
	$name = daddslashes($_POST['name'] ?? '');
	$btip = daddslashes($_POST['btip'] ?? '');
	$btdk = daddslashes($_POST['btdk'] ?? '8888');
	$ptl = daddslashes($_POST['ptl'] ?? 'false');
	$btmy = daddslashes($_POST['btmy'] ?? '');
	$ktmy = daddslashes($_POST['ktmy'] ?? '');
	$qmk = daddslashes($_POST['qmk'] ?? '');
	$qk = daddslashes($_POST['qk'] ?? 'true');
	if ($name === '' || $btip === '' || $btmy === '') json_exit('节点名、面板地址、接口密钥不能为空');
	if ($DB->query_prepare("INSERT INTO MN_docker_node (name,btip,btdk,ptl,btmy,ktmy,qmk,qk,date) VALUES (?,?,?,?,?,?,?,?,?)", [$name, $btip, $btdk, $ptl, mnbt_secret_encrypt($btmy), mnbt_secret_encrypt($ktmy), mnbt_secret_encrypt($qmk), $qk, $date])) {
		mnbt_log($user, 'Docker节点', '添加节点 ' . $name, '添加成功', $DB);
		json_exit('添加成功');
	}
	json_exit('添加失败：' . $DB->error());
}

// ===== 编辑节点 =====
if ($egn === 'docker_node_edit') {
	$id = (int)($_POST['id'] ?? 0);
	$name = daddslashes($_POST['name'] ?? '');
	$btip = daddslashes($_POST['btip'] ?? '');
	$btdk = daddslashes($_POST['btdk'] ?? '8888');
	$ptl = daddslashes($_POST['ptl'] ?? 'false');
	$btmy = daddslashes($_POST['btmy'] ?? '');
	$ktmy = daddslashes($_POST['ktmy'] ?? '');
	$qmk = daddslashes($_POST['qmk'] ?? '');
	$qk = daddslashes($_POST['qk'] ?? 'true');
	if ($id <= 0) json_exit('参数错误');
	// 密钥解密失败时表单回填为空，直接保存会把空字符串写进 btmy/ktmy/qmk 覆盖掉原密文。
	// 提交为空且库里现存的是解不开的 enc1: 密文时，保留原密文不动（接口密钥本身仍要求有值或可保留）。
	$stored = $DB->get_row_prepare("SELECT btmy,ktmy,qmk FROM MN_docker_node WHERE id=? limit 1", [$id]);
	if (!$stored) json_exit('节点不存在');
	$btmy_field = mnbt_secret_keep_unreadable($btmy, $stored['btmy']);
	$ktmy_field = mnbt_secret_keep_unreadable($ktmy, $stored['ktmy']);
	$qmk_field  = mnbt_secret_keep_unreadable($qmk, $stored['qmk']);
	if ($name === '' || $btip === '' || $btmy_field === '') json_exit('节点名、面板地址、接口密钥不能为空');
	if ($DB->query_prepare("UPDATE MN_docker_node SET name=?,btip=?,btdk=?,ptl=?,btmy=?,ktmy=?,qmk=?,qk=? WHERE id=?", [$name, $btip, $btdk, $ptl, $btmy_field, $ktmy_field, $qmk_field, $qk, $id])) {
		mnbt_log($user, 'Docker节点', '编辑节点 ID' . $id, '编辑成功', $DB);
		json_exit('编辑成功');
	}
	json_exit('编辑失败：' . $DB->error());
}

// ===== 删除节点 =====
if ($egn === 'docker_node_del') {
	$id = (int)($_POST['id'] ?? 0);
	$inUse = $DB->get_row_prepare("SELECT id FROM MN_docker_user WHERE ssbt=? limit 1", [$id]);
	if ($inUse) json_exit('该节点下存在用户，无法删除');
	if ($DB->query_prepare("DELETE FROM MN_docker_node WHERE id=? limit 1", [$id])) {
		mnbt_log($user, 'Docker节点', '删除节点 ID' . $id, '删除成功', $DB);
		json_exit('删除成功');
	}
	json_exit('删除失败');
}

// ===== 节点 Docker 配置（检测安装状态）=====
if ($egn === 'docker_node_config') {
	$nodeId = (int)($_POST['node_id'] ?? 0);
	list($bt, $node) = docker_admin_node_instance($nodeId);
	if (!$bt) json_exit('节点不存在');
	// 密钥解不开时节点一定会回"密钥校验失败"，先把原因说清楚，别让人去查 API 白名单
	if (mnbt_secret_is_unreadable($node['btmy'])) {
		json_exit_error('节点接口密钥无法解密：config.php 里缺少（或已换掉）当初的加密密钥 $mnbt_secret_key。请恢复原 config.php 或重新录入该节点的接口密钥，这与宝塔 API 白名单无关。');
	}
	$r = $bt->get_config();
	exit(json_encode(['code' => 0, 'data' => $r], JSON_UNESCAPED_UNICODE));
}

// ===== 节点容器列表 =====
if ($egn === 'docker_node_containers') {
	$nodeId = (int)($_POST['node_id'] ?? 0);
	list($bt, ) = docker_admin_node_instance($nodeId);
	if (!$bt) json_exit('节点不存在');
	$r = $bt->container_list();
	exit(json_encode(['code' => 0, 'data' => $r], JSON_UNESCAPED_UNICODE));
}

// ========================================================================
//  Docker 用户管理
// ========================================================================

// ===== 用户列表（JOIN 节点名 + 套餐名）=====
if ($egn === 'docker_user_list') {
	$rows = $DB->get_all_prepare("SELECT u.*, p.name AS plan_name, n.name AS node_name FROM MN_docker_user u LEFT JOIN MN_docker_plan p ON u.plan_id=p.id LEFT JOIN MN_docker_node n ON u.ssbt=n.id ORDER BY u.id DESC");
	$list = [];
	if ($rows) foreach ($rows as $r) {
		$r['password_hash'] = null;
		$list[] = $r;
	}
	exit(json_encode(['code' => 0, 'msg' => '', 'count' => count($list), 'data' => $list], JSON_UNESCAPED_UNICODE));
}

// ===== 添加用户 =====
if ($egn === 'docker_user_add') {
	$username = daddslashes($_POST['username'] ?? '');
	$password = (string)($_POST['password'] ?? '');
	$email = daddslashes($_POST['email'] ?? '');
	$ssbt = (int)($_POST['ssbt'] ?? 0);
	$plan_id = (int)($_POST['plan_id'] ?? 0);
	$datae = daddslashes($_POST['datae'] ?? '0000-00-00');
	if ($username === '' || $password === '') json_exit('账号和密码不能为空');
	if ($ssbt <= 0) json_exit('请选择 Docker 节点');
	$addNode = $DB->get_row_prepare("SELECT id,qk FROM MN_docker_node WHERE id=? limit 1", [$ssbt]);
	if (!$addNode || $addNode['qk'] !== 'true') json_exit('所选节点不存在或已停用');
	if ($DB->get_row_prepare("SELECT id FROM MN_docker_user WHERE username=? limit 1", [$username])) json_exit('账号已存在');
	$hash = docker_auth_password_hash($password);
	$plan_id = $plan_id > 0 ? $plan_id : null;
	if ($DB->query_prepare("INSERT INTO MN_docker_user (username,password_hash,email,ssbt,data,datae,qk,plan_id,container_status,created_at) VALUES (?,?,?,?,?,?, 'active',?, 'none',?)", [$username, $hash, $email, $ssbt, $date, $datae, $plan_id, $date])) {
		mnbt_log($user, 'Docker用户', '添加 Docker 用户 ' . $username, '添加成功', $DB);
		json_exit('添加成功');
	}
	json_exit('添加失败：' . $DB->error());
}

// ===== 编辑用户 =====
if ($egn === 'docker_user_edit') {
	$id = (int)($_POST['id'] ?? 0);
	$email = daddslashes($_POST['email'] ?? '');
	$ssbt = (int)($_POST['ssbt'] ?? 0);
	$plan_id = (int)($_POST['plan_id'] ?? 0);
	$datae = daddslashes($_POST['datae'] ?? '0000-00-00');
	$qk = daddslashes($_POST['qk'] ?? 'active');
	// qk 枚举白名单（install.sql MN_docker_user.qk 注释：active/expired/paused/pruned）
	if (!in_array($qk, ['active', 'paused', 'expired', 'pruned'], true)) json_exit('状态值非法');
	// 注意：username 与节点侧容器 service_name/容器命名前缀强绑定，本接口禁止修改（改了会导致容器关联断裂）
	// 注意：ssbt（所属节点）修改仅转移账户归属，节点上的容器不会自动迁移，修改后需管理员自行在节点间迁移容器
	if ($id <= 0) json_exit('参数错误');
	if ($ssbt <= 0) json_exit('请选择 Docker 节点');
	$plan_id = $plan_id > 0 ? $plan_id : null;
	if ($DB->query_prepare("UPDATE MN_docker_user SET email=?,ssbt=?,plan_id=?,datae=?,qk=? WHERE id=?", [$email, $ssbt, $plan_id, $datae, $qk, $id])) {
		mnbt_log($user, 'Docker用户', '编辑 Docker 用户 ID' . $id, '编辑成功', $DB);
		json_exit('编辑成功');
	}
	json_exit('编辑失败：' . $DB->error());
}

// ===== 删除用户 =====
if ($egn === 'docker_user_del') {
	$id = (int)($_POST['id'] ?? 0);
	$row = $DB->get_row_prepare("SELECT * FROM MN_docker_user WHERE id=? limit 1", [$id]);
	if (!$row) json_exit('用户不存在');
	if ($DB->query_prepare("DELETE FROM MN_docker_user WHERE id=? limit 1", [$id])) {
		mnbt_log($user, 'Docker用户', '删除 Docker 用户 ' . ($row['username'] ?? $id), '删除成功', $DB);
		json_exit('删除成功');
	}
	json_exit('删除失败');
}

// ===== 重置密码 =====
if ($egn === 'docker_user_reset') {
	$id = (int)($_POST['id'] ?? 0);
	$password = (string)($_POST['password'] ?? '');
	if ($id <= 0 || $password === '') json_exit('参数错误');
	$hash = docker_auth_password_hash($password);
	if ($DB->query_prepare("UPDATE MN_docker_user SET password_hash=? WHERE id=?", [$hash, $id])) {
		mnbt_log($user, 'Docker用户', '重置 Docker 用户 ID' . $id . ' 密码', '重置成功', $DB);
		json_exit('重置成功');
	}
	json_exit('重置失败');
}

// ===== 暂停 / 恢复 =====
if ($egn === 'docker_user_pause' || $egn === 'docker_user_resume') {
	$id = (int)($_POST['id'] ?? 0);
	$qk = $egn === 'docker_user_pause' ? 'paused' : 'active';
	if ($DB->query_prepare("UPDATE MN_docker_user SET qk=? WHERE id=?", [$qk, $id])) {
		mnbt_log($user, 'Docker用户', ($qk === 'paused' ? '暂停' : '恢复') . ' Docker 用户 ID' . $id, '成功', $DB);
		json_exit('操作成功');
	}
	json_exit('操作失败');
}

// ========================================================================
//  套餐管理
// ========================================================================

if ($egn === 'docker_plan_list') {
	$rows = $DB->get_all_prepare("SELECT * FROM MN_docker_plan ORDER BY id DESC") ?: [];
	exit(json_encode(['code' => 0, 'msg' => '', 'count' => count($rows), 'data' => $rows], JSON_UNESCAPED_UNICODE));
}

if ($egn === 'docker_plan_add') {
	$name = daddslashes($_POST['name'] ?? '');
	$jc = daddslashes($_POST['jc'] ?? '');
	$cpu_max = daddslashes($_POST['cpu_max'] ?? '1');
	$mem_max = daddslashes($_POST['mem_max'] ?? '512');
	$disk_max = daddslashes($_POST['disk_max'] ?? '0');
	$proxy_max = daddslashes($_POST['proxy_max'] ?? '0');
	$jg = daddslashes($_POST['jg'] ?? '0');
	$qk = daddslashes($_POST['qk'] ?? 'true');
	if ($name === '') json_exit('套餐名不能为空');
	if ($DB->query_prepare("INSERT INTO MN_docker_plan (name,jc,cpu_max,mem_max,disk_max,proxy_max,jg,qk,date) VALUES (?,?,?,?,?,?,?,?,?)", [$name, $jc, $cpu_max, $mem_max, $disk_max, $proxy_max, $jg, $qk, $date])) {
		mnbt_log($user, 'Docker套餐', '添加套餐 ' . $name, '添加成功', $DB);
		json_exit('添加成功');
	}
	json_exit('添加失败：' . $DB->error());
}

if ($egn === 'docker_plan_edit') {
	$id = (int)($_POST['id'] ?? 0);
	$name = daddslashes($_POST['name'] ?? '');
	$jc = daddslashes($_POST['jc'] ?? '');
	$cpu_max = daddslashes($_POST['cpu_max'] ?? '1');
	$mem_max = daddslashes($_POST['mem_max'] ?? '512');
	$disk_max = daddslashes($_POST['disk_max'] ?? '0');
	$proxy_max = daddslashes($_POST['proxy_max'] ?? '0');
	$jg = daddslashes($_POST['jg'] ?? '0');
	$qk = daddslashes($_POST['qk'] ?? 'true');
	if ($id <= 0) json_exit('参数错误');
	if ($DB->query_prepare("UPDATE MN_docker_plan SET name=?,jc=?,cpu_max=?,mem_max=?,disk_max=?,proxy_max=?,jg=?,qk=? WHERE id=?", [$name, $jc, $cpu_max, $mem_max, $disk_max, $proxy_max, $jg, $qk, $id])) {
		mnbt_log($user, 'Docker套餐', '编辑套餐 ID' . $id, '编辑成功', $DB);
		json_exit('编辑成功');
	}
	json_exit('编辑失败：' . $DB->error());
}

if ($egn === 'docker_plan_del') {
	$id = (int)($_POST['id'] ?? 0);
	$inUse = $DB->get_row_prepare("SELECT id FROM MN_docker_user WHERE plan_id=? limit 1", [$id]);
	if ($inUse) json_exit('该套餐下存在用户，无法删除');
	if ($DB->query_prepare("DELETE FROM MN_docker_plan WHERE id=? limit 1", [$id])) {
		mnbt_log($user, 'Docker套餐', '删除套餐 ID' . $id, '删除成功', $DB);
		json_exit('删除成功');
	}
	json_exit('删除失败：' . $DB->error());
}

// ========================================================================
//  选项数据（节点/套餐下拉，密钥字段不回传）
// ========================================================================
if ($egn === 'docker_options') {
	$nodes = $DB->get_all_prepare("SELECT id,name,btip,btdk,ptl,qk FROM MN_docker_node ORDER BY id") ?: [];
	$plans = $DB->get_all_prepare("SELECT id,name,cpu_max,mem_max,disk_max,proxy_max,jg,qk FROM MN_docker_plan WHERE qk='true' ORDER BY id") ?: [];
	exit(json_encode(['code' => 0, 'nodes' => $nodes, 'plans' => $plans], JSON_UNESCAPED_UNICODE));
}

return; // 本模块未命中指令，交还主分发
