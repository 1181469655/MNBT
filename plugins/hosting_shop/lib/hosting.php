<?php
/**
 * hosting_shop 插件 - 核心函数库
 *
 * 提供：套餐 CRUD、节点列表、订单管理、资产查询、宝塔主机开通。
 * 依赖 user_info 插件（认证）、balance 插件（余额扣款）。
 */

if (!defined('IN_CRONLITE')) {
	exit;
}

/* ============================================================
 *  周期 / schema 配置
 * ============================================================ */

/** 可用购买周期定义（months 用于计算到期时间）。 */
function hosting_periods()
{
	return [
		'month'       => ['label' => '月付', 'months' => 1],
		'quarter'     => ['label' => '季付', 'months' => 3],
		'half_year'   => ['label' => '半年付', 'months' => 6],
		'year'        => ['label' => '年付', 'months' => 12],
		'two_year'    => ['label' => '两年付', 'months' => 24],
		'three_year'  => ['label' => '三年付', 'months' => 36],
	];
}

/** 周期到数据库价格字段的映射。 */
function hosting_period_price_field($period)
{
	$map = [
		'month'      => 'price_month_cents',
		'quarter'    => 'price_quarter_cents',
		'half_year'  => 'price_half_year_cents',
		'year'       => 'price_year_cents',
		'two_year'   => 'price_two_year_cents',
		'three_year' => 'price_three_year_cents',
	];
	return $map[$period] ?? '';
}

/** 获取套餐启用的购买周期列表。 */
function hosting_plan_enabled_periods($plan)
{
	$periods = hosting_periods();
	$enabled = [];
	$raw = isset($plan['enabled_periods']) ? trim((string)$plan['enabled_periods']) : '';
	if ($raw === '') {
		// 兼容旧数据：只要对应价格 > 0 就认为启用
		foreach (array_keys($periods) as $p) {
			$field = hosting_period_price_field($p);
			if ($field && (int)($plan[$field] ?? 0) > 0) {
				$enabled[] = $p;
			}
		}
		return $enabled;
	}
	foreach (explode(',', $raw) as $p) {
		$p = trim($p);
		if (isset($periods[$p])) {
			$enabled[] = $p;
		}
	}
	return $enabled;
}

/** 自动升级套餐表结构（对已经安装的插件追加新字段）。 */
function hosting_upgrade_schema()
{
	global $DB;
	if (!isset($DB)) {
		return;
	}
	$cols = $DB->get_all_prepare("SHOW COLUMNS FROM MN_plugin_hosting_plan") ?: [];
	$existing = [];
	foreach ($cols as $c) {
		$existing[] = $c['Field'];
	}
	$toAdd = [];
	if (!in_array('price_quarter_cents', $existing, true)) {
		$toAdd[] = "ADD COLUMN `price_quarter_cents` int(11) NOT NULL DEFAULT '0' COMMENT '季付价格（分）'";
	}
	if (!in_array('price_half_year_cents', $existing, true)) {
		$toAdd[] = "ADD COLUMN `price_half_year_cents` int(11) NOT NULL DEFAULT '0' COMMENT '半年付价格（分）'";
	}
	if (!in_array('price_two_year_cents', $existing, true)) {
		$toAdd[] = "ADD COLUMN `price_two_year_cents` int(11) NOT NULL DEFAULT '0' COMMENT '两年付价格（分）'";
	}
	if (!in_array('price_three_year_cents', $existing, true)) {
		$toAdd[] = "ADD COLUMN `price_three_year_cents` int(11) NOT NULL DEFAULT '0' COMMENT '三年付价格（分）'";
	}
	if (!in_array('enabled_periods', $existing, true)) {
		$toAdd[] = "ADD COLUMN `enabled_periods` varchar(255) NOT NULL DEFAULT '' COMMENT '允许的购买周期，逗号分隔'";
	}
	if (!in_array('category', $existing, true)) {
		$toAdd[] = "ADD COLUMN `category` varchar(50) NOT NULL DEFAULT '' COMMENT '套餐分类'";
	}
	if (!in_array('node', $existing, true)) {
		$toAdd[] = "ADD COLUMN `node` varchar(250) NOT NULL DEFAULT '' COMMENT '固定开通节点 btdh'";
	}
	if (!empty($toAdd)) {
		$DB->query("ALTER TABLE MN_plugin_hosting_plan " . implode(', ', $toAdd));
	}
	// 删除已废弃的 spec_type 字段
	if (in_array('spec_type', $existing, true)) {
		$DB->query("ALTER TABLE MN_plugin_hosting_plan DROP COLUMN `spec_type`");
	}
}

/* ============================================================
 *  URL / 渲染辅助
 * ============================================================ */

/** 生成带站点 base path 前缀的 URL。 */
function hosting_url($path = '')
{
	$scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
	$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
	if ($basePath === '.' || $basePath === '/') {
		$basePath = '';
	}
	// 使用查询参数路由（index.php?_r=/path），避免依赖 Web 服务器 rewrite
	$p = ltrim($path, '/');
	$qpos = strpos($p, '?');
	if ($qpos !== false) {
		$route = substr($p, 0, $qpos);
		$query = substr($p, $qpos + 1);
		return $basePath . '/index.php?_r=/' . $route . '&' . $query;
	}
	return $basePath . '/index.php?_r=/' . $p;
}

/** 生成核心物理文件 URL（如 /user/idcdl.php），带站点 base path。 */
function hosting_core_url($path = '')
{
	$scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
	$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
	if ($basePath === '.' || $basePath === '/') {
		$basePath = '';
	}
	return $basePath . '/' . ltrim($path, '/');
}

/** 插件静态资源 URL。 */
function hosting_asset_url($path = '')
{
	return mnbt_plugin_url('hosting_shop', 'assets/' . ltrim($path, '/'));
}

/** 管理员端插件页面 URL（admin/plugin.php?p=hosting_shop&page=xxx）。 */
function hosting_admin_url($page, $extra = '')
{
	$base = 'plugin.php?p=hosting_shop&page=' . rawurlencode($page);
	if ($extra !== '') {
		$base .= '&' . ltrim($extra, '&');
	}
	return $base;
}

/** 金额（分）→ 元（保留 2 位小数）。 */
function hosting_format_cents($cents)
{
	return number_format((int)$cents / 100, 2, '.', '');
}

/* ============================================================
 *  套餐分类管理（存储于 MN_plugin_option）
 * ============================================================ */

/** 获取分类列表（一维数组）。 */
function hosting_category_list()
{
	$list = mnbt_plugin_option_get('hosting_shop', 'categories', []);
	if (!is_array($list)) {
		$list = [];
	}
	// 去重、去空、重新索引
	$clean = [];
	foreach ($list as $v) {
		$v = trim((string)$v);
		if ($v !== '' && !in_array($v, $clean, true)) {
			$clean[] = $v;
		}
	}
	return $clean;
}

/** 添加分类，返回 true 或错误消息。 */
function hosting_category_add($name)
{
	$name = trim((string)$name);
	if ($name === '') {
		return '分类名称不能为空';
	}
	$list = hosting_category_list();
	if (in_array($name, $list, true)) {
		return '分类已存在';
	}
	$list[] = $name;
	mnbt_plugin_option_set('hosting_shop', 'categories', $list);
	return true;
}

/** 删除分类，返回 true 或错误消息。 */
function hosting_category_delete($name)
{
	$name = trim((string)$name);
	$list = hosting_category_list();
	$key = array_search($name, $list, true);
	if ($key === false) {
		return '分类不存在';
	}
	unset($list[$key]);
	$list = array_values($list);
	mnbt_plugin_option_set('hosting_shop', 'categories', $list);
	// 把使用该分类的套餐清空分类
	global $DB;
	$DB->query_prepare("UPDATE MN_plugin_hosting_plan SET category = '' WHERE category = ?", [$name]);
	return true;
}

/** 重命名分类，返回 true 或错误消息。 */
function hosting_category_rename($old, $new)
{
	$old = trim((string)$old);
	$new = trim((string)$new);
	if ($old === '' || $new === '') {
		return '分类名称不能为空';
	}
	if ($old === $new) {
		return true;
	}
	$list = hosting_category_list();
	$key = array_search($old, $list, true);
	if ($key === false) {
		return '原分类不存在';
	}
	if (in_array($new, $list, true)) {
		return '新分类名称已存在';
	}
	$list[$key] = $new;
	mnbt_plugin_option_set('hosting_shop', 'categories', $list);
	// 同步更新套餐表
	global $DB;
	$DB->query_prepare("UPDATE MN_plugin_hosting_plan SET category = ? WHERE category = ?", [$new, $old]);
	return true;
}

/** 统计每个分类下的套餐数量。 */
function hosting_category_counts()
{
	global $DB;
	$rows = $DB->get_all_prepare("SELECT category, COUNT(*) AS cnt FROM MN_plugin_hosting_plan WHERE category != '' GROUP BY category");
	$map = [];
	if (is_array($rows)) {
		foreach ($rows as $r) {
			$map[$r['category']] = (int)$r['cnt'];
		}
	}
	return $map;
}

/** 获取当前登录的 user_info 用户，未登录跳转登录页。 */
function hosting_require_user()
{
	if (!function_exists('user_info_auth_current')) {
		http_response_code(500);
		echo '需要先启用 user_info 插件';
		exit;
	}
	$user = user_info_auth_current();
	if (!$user) {
		header('Location: ' . hosting_url('account/login'));
		exit;
	}
	return $user;
}

/** 渲染用户端视图。 */
function hosting_render($view, $vars = [])
{
	$vars['current_user'] = $vars['current_user'] ?? (function_exists('user_info_auth_current') ? user_info_auth_current() : null);
	extract($vars, EXTR_SKIP);
	$viewFile = mnbt_plugin_path('hosting_shop') . 'views/' . $view . '.php';
	if (!is_file($viewFile)) {
		http_response_code(500);
		echo 'View not found: ' . htmlspecialchars($view);
		return;
	}
	include $viewFile;
}

/** 渲染管理员端视图。 */
function hosting_render_admin($view, $vars = [])
{
	extract($vars, EXTR_SKIP);
	$viewFile = mnbt_plugin_path('hosting_shop') . 'views/admin/' . $view . '.php';
	if (!is_file($viewFile)) {
		http_response_code(500);
		echo 'Admin view not found: ' . htmlspecialchars($view);
		return;
	}
	include $viewFile;
}

/** 输出 JSON 并退出。 */
function hosting_json($code, $extra = [])
{
	@header('Content-Type: application/json; charset=UTF-8');
	$payload = ['code' => $code];
	if (is_array($extra)) {
		$payload = array_merge($payload, $extra);
	}
	echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	exit;
}

/* ============================================================
 *  套餐管理
 * ============================================================ */

/** 获取单个套餐。 */
function hosting_plan_get($plan_id)
{
	global $DB;
	return $DB->get_row_prepare("SELECT * FROM MN_plugin_hosting_plan WHERE id=? LIMIT 1", [(int)$plan_id]) ?: null;
}

/** 获取上架套餐列表（按 sort 升序）。 */
function hosting_plan_list_active()
{
	global $DB;
	return $DB->get_all_prepare("SELECT * FROM MN_plugin_hosting_plan WHERE status='active' ORDER BY sort ASC, id ASC") ?: [];
}

/** 获取全部套餐列表（管理员）。 */
function hosting_plan_list_all()
{
	global $DB;
	return $DB->get_all_prepare("SELECT * FROM MN_plugin_hosting_plan ORDER BY sort ASC, id ASC") ?: [];
}

/** 保存套餐（新增或更新）。 */
function hosting_plan_save($data)
{
	global $DB, $date;
	$now = $date ?: date('Y-m-d H:i:s');

	$periods = hosting_periods();
	$enabled = [];
	$rawEnabled = isset($data['enabled_periods']) && is_array($data['enabled_periods']) ? $data['enabled_periods'] : [];
	foreach ($rawEnabled as $p) {
		if (isset($periods[$p])) {
			$enabled[] = $p;
		}
	}

	$fields = [
		'name' => trim((string)($data['name'] ?? '')),
		'description' => trim((string)($data['description'] ?? '')),
		'category' => trim((string)($data['category'] ?? '')),
		'node' => trim((string)($data['node'] ?? '')),
		'spec_web' => max(0, (int)($data['spec_web'] ?? 0)),
		'spec_sql' => max(0, (int)($data['spec_sql'] ?? 0)),
		'spec_flow' => max(0, (int)($data['spec_flow'] ?? 0)),
		'spec_domain' => max(0, (int)($data['spec_domain'] ?? 0)),
		'price_month_cents' => max(0, (int)($data['price_month_cents'] ?? 0)),
		'price_quarter_cents' => max(0, (int)($data['price_quarter_cents'] ?? 0)),
		'price_half_year_cents' => max(0, (int)($data['price_half_year_cents'] ?? 0)),
		'price_year_cents' => max(0, (int)($data['price_year_cents'] ?? 0)),
		'price_two_year_cents' => max(0, (int)($data['price_two_year_cents'] ?? 0)),
		'price_three_year_cents' => max(0, (int)($data['price_three_year_cents'] ?? 0)),
		'enabled_periods' => implode(',', $enabled),
		'status' => ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
		'sort' => max(0, (int)($data['sort'] ?? 50)),
		'updated_at' => $now,
	];
	if ($fields['name'] === '') {
		return '套餐名称不能为空';
	}
	if ($fields['node'] === '') {
		return '请选择固定开通节点';
	}
	// 至少启用一个有效周期
	if ($enabled === []) {
		return '请至少选择一个购买周期';
	}

	$id = (int)($data['id'] ?? 0);
	if ($id > 0) {
		$ok = $DB->query_prepare(
			"UPDATE MN_plugin_hosting_plan SET name=?, description=?, category=?, node=?, spec_web=?, spec_sql=?, spec_flow=?, spec_domain=?, price_month_cents=?, price_quarter_cents=?, price_half_year_cents=?, price_year_cents=?, price_two_year_cents=?, price_three_year_cents=?, enabled_periods=?, status=?, sort=?, updated_at=? WHERE id=?",
			[$fields['name'], $fields['description'], $fields['category'], $fields['node'], $fields['spec_web'], $fields['spec_sql'], $fields['spec_flow'], $fields['spec_domain'], $fields['price_month_cents'], $fields['price_quarter_cents'], $fields['price_half_year_cents'], $fields['price_year_cents'], $fields['price_two_year_cents'], $fields['price_three_year_cents'], $fields['enabled_periods'], $fields['status'], $fields['sort'], $fields['updated_at'], $id]
		);
		return $ok ? true : '更新失败';
	}
	$fields['created_at'] = $now;
	$ok = $DB->query_prepare(
		"INSERT INTO MN_plugin_hosting_plan (name, description, category, node, spec_web, spec_sql, spec_flow, spec_domain, price_month_cents, price_quarter_cents, price_half_year_cents, price_year_cents, price_two_year_cents, price_three_year_cents, enabled_periods, status, sort, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
		[$fields['name'], $fields['description'], $fields['category'], $fields['node'], $fields['spec_web'], $fields['spec_sql'], $fields['spec_flow'], $fields['spec_domain'], $fields['price_month_cents'], $fields['price_quarter_cents'], $fields['price_half_year_cents'], $fields['price_year_cents'], $fields['price_two_year_cents'], $fields['price_three_year_cents'], $fields['enabled_periods'], $fields['status'], $fields['sort'], $fields['created_at'], $fields['updated_at']]
	);
	return $ok ? true : '新增失败';
}

/** 删除套餐。 */
function hosting_plan_delete($plan_id)
{
	global $DB;
	return (bool)$DB->query_prepare("DELETE FROM MN_plugin_hosting_plan WHERE id=? LIMIT 1", [(int)$plan_id]);
}

/* ============================================================
 *  节点管理
 * ============================================================ */

/** 获取可用宝塔节点列表（用户端，仅返回节点标识，不暴露 IP/端口/系统/协议等敏感信息）。 */
function hosting_node_list()
{
	global $DB;
	return $DB->get_all_prepare("SELECT btdh FROM MN_bt ORDER BY id ASC") ?: [];
}

/** 获取单个节点。 */
function hosting_node_get($btdh)
{
	global $DB;
	return $DB->get_row_prepare("SELECT * FROM MN_bt WHERE btdh=? LIMIT 1", [$btdh]) ?: null;
}

/** 获取全部节点列表（管理员端，含完整信息）。 */
function hosting_node_list_all()
{
	global $DB;
	return $DB->get_all_prepare("SELECT * FROM MN_bt ORDER BY id ASC") ?: [];
}

/* ============================================================
 *  节点 PHP 版本管理已移至系统底层 src/Support/BtPhp.php
 *  请使用 mnbt_node_get_php() / mnbt_node_set_php() 等函数
 * ============================================================ */

/* ============================================================
 *  订单管理
 * ============================================================ */

/** 按订单号查询订单。 */
function hosting_order_get_by_no($order_no)
{
	global $DB;
	return $DB->get_row_prepare("SELECT * FROM MN_plugin_hosting_order WHERE order_no=? LIMIT 1", [$order_no]) ?: null;
}

/** 按 ID 查询订单。 */
function hosting_order_get($order_id)
{
	global $DB;
	return $DB->get_row_prepare("SELECT * FROM MN_plugin_hosting_order WHERE id=? LIMIT 1", [(int)$order_id]) ?: null;
}

/** 用户的订单列表（分页）。 */
function hosting_order_list_by_user($user_id, $page = 1, $per_page = 20)
{
	global $DB;
	$user_id = (int)$user_id;
	$page = max(1, (int)$page);
	$per_page = max(1, min(100, (int)$per_page));
	$offset = ($page - 1) * $per_page;
	$count_row = $DB->get_row_prepare("SELECT COUNT(*) AS cnt FROM MN_plugin_hosting_order WHERE user_id=?", [$user_id]);
	$total = $count_row ? (int)$count_row['cnt'] : 0;
	$list = $DB->get_all_prepare(
		"SELECT * FROM MN_plugin_hosting_order WHERE user_id=? ORDER BY id DESC LIMIT " . (int)$offset . "," . (int)$per_page,
		[$user_id]
	) ?: [];
	return ['list' => $list, 'total' => $total, 'page' => $page, 'per_page' => $per_page];
}

/** 全部订单列表（管理员，分页 + 简单筛选）。 */
function hosting_order_list_all($page = 1, $per_page = 30, $filters = [])
{
	global $DB;
	$page = max(1, (int)$page);
	$per_page = max(1, min(200, (int)$per_page));
	$offset = ($page - 1) * $per_page;

	$where = '1';
	$params = [];
	if (!empty($filters['status'])) {
		$where .= ' AND status=?';
		$params[] = $filters['status'];
	}
	if (!empty($filters['user_id'])) {
		$where .= ' AND user_id=?';
		$params[] = (int)$filters['user_id'];
	}
	if (!empty($filters['order_no'])) {
		$where .= ' AND order_no=?';
		$params[] = $filters['order_no'];
	}

	$count_row = $DB->get_row_prepare("SELECT COUNT(*) AS cnt FROM MN_plugin_hosting_order WHERE " . $where, $params);
	$total = $count_row ? (int)$count_row['cnt'] : 0;
	$list = $DB->get_all_prepare(
		"SELECT * FROM MN_plugin_hosting_order WHERE " . $where . " ORDER BY id DESC LIMIT " . (int)$offset . "," . (int)$per_page,
		$params
	) ?: [];
	return ['list' => $list, 'total' => $total, 'page' => $page, 'per_page' => $per_page];
}

/**
 * 创建购买订单（未支付）。
 *
 * @param array $user      user_info 当前用户
 * @param array $plan      套餐行（内含固定 node）
 * @param string $period   month/year
 * @return array ['ok'=>bool, 'order_no'=>string, 'order_id'=>int, 'msg'=>string]
 */
function hosting_order_create($user, $plan, $period)
{
	global $DB, $date;
	$periods = hosting_periods();
	if (!isset($periods[$period])) {
		return ['ok' => false, 'msg' => '无效的购买周期'];
	}
	$enabled = hosting_plan_enabled_periods($plan);
	if (!in_array($period, $enabled, true)) {
		return ['ok' => false, 'msg' => '该套餐不支持此购买周期'];
	}
	$field = hosting_period_price_field($period);
	$amount_cents = $field ? (int)($plan[$field] ?? 0) : 0;
	if ($amount_cents < 0) {
		return ['ok' => false, 'msg' => '该套餐此周期价格异常'];
	}
	$node = trim((string)($plan['node'] ?? ''));
	if ($node === '' || !hosting_node_get($node)) {
		return ['ok' => false, 'msg' => '套餐未配置有效开通节点'];
	}
	$now = $date ?: date('Y-m-d H:i:s');
	$order_no = date("YmdHis") . mt_rand(1000, 9999);
	$ok = $DB->query_prepare(
		"INSERT INTO MN_plugin_hosting_order (user_id, plan_id, plan_name, period, amount_cents, order_no, host_id, node, status, remark, created_at, paid_at, opened_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
		[(int)$user['id'], (int)$plan['id'], $plan['name'], $period, $amount_cents, $order_no, 0, $node, 'pending', '', $now, '', '']
	);
	if (!$ok) {
		return ['ok' => false, 'msg' => '订单写入失败'];
	}
	// 取自增 ID
	$row = $DB->get_row_prepare("SELECT id FROM MN_plugin_hosting_order WHERE order_no=? LIMIT 1", [$order_no]);
	$order_id = $row ? (int)$row['id'] : 0;
	return ['ok' => true, 'order_no' => $order_no, 'order_id' => $order_id, 'amount_cents' => $amount_cents];
}

/** 更新订单状态。 */
function hosting_order_set_status($order_id, $status, $remark = '')
{
	global $DB, $date;
	$now = $date ?: date('Y-m-d H:i:s');
	$extra = '';
	$params = [$status];
	if ($status === 'paid') {
		$extra = ', paid_at=?';
		$params[] = $now;
	} elseif ($status === 'opened') {
		$extra = ', opened_at=?';
		$params[] = $now;
	}
	if ($remark !== '') {
		$extra .= ', remark=?';
		$params[] = $remark;
	}
	$params[] = (int)$order_id;
	return (bool)$DB->query_prepare(
		"UPDATE MN_plugin_hosting_order SET status=?" . $extra . " WHERE id=?",
		$params
	);
}

/* ============================================================
 *  资产管理
 * ============================================================ */

/** 用户资产列表。 */
function hosting_asset_list_by_user($user_id)
{
	global $DB;
	// 用户端不查询宝塔节点敏感信息（IP、端口、密钥等），仅保留节点标识 ssbt
	// 联套餐价格字段：用户端续费弹窗据此展示可选周期与价格（套餐被删时字段为 null，前端隐藏续费入口）
	return $DB->get_all_prepare(
		"SELECT a.*, zj.user AS host_user, zj.pass AS host_pass, zj.sqldz, zj.ssbt, zj.btid, zj.qk AS host_qk, zj.data, zj.datae,
		        p.price_month_cents, p.price_quarter_cents, p.price_half_year_cents, p.price_year_cents, p.price_two_year_cents, p.price_three_year_cents, p.enabled_periods
		 FROM MN_plugin_hosting_asset a
		 LEFT JOIN MN_zj zj ON zj.id = a.host_id
		 LEFT JOIN MN_plugin_hosting_plan p ON p.id = a.plan_id
		 WHERE a.user_id=?
		 ORDER BY a.id DESC",
		[(int)$user_id]
	) ?: [];
}

/** 全部资产列表（管理员，分页）。 */
function hosting_asset_list_all($page = 1, $per_page = 30)
{
	global $DB;
	$page = max(1, (int)$page);
	$per_page = max(1, min(200, (int)$per_page));
	$offset = ($page - 1) * $per_page;
	$count_row = $DB->get_row_prepare("SELECT COUNT(*) AS cnt FROM MN_plugin_hosting_asset WHERE 1");
	$total = $count_row ? (int)$count_row['cnt'] : 0;
	$list = $DB->get_all_prepare(
		"SELECT a.*, zj.user AS host_user, zj.pass AS host_pass, zj.sqldz, zj.ssbt, zj.btid, zj.qk AS host_qk, zj.data, zj.datae,
		        bt.btip, bt.btdk, bt.ptl
		 FROM MN_plugin_hosting_asset a
		 LEFT JOIN MN_zj zj ON zj.id = a.host_id
		 LEFT JOIN MN_bt bt ON bt.btdh = zj.ssbt
		 ORDER BY a.id DESC LIMIT " . (int)$offset . "," . (int)$per_page
	) ?: [];
	return ['list' => $list, 'total' => $total, 'page' => $page, 'per_page' => $per_page];
}

/* ============================================================
 *  主机开通（核心）
 * ============================================================ */

/**
 * 开通主机：调用宝塔 API 创建站点，写入 MN_zj，回填订单和资产。
 *
 * @param int $order_id  MN_plugin_hosting_order.id
 * @return array ['ok'=>bool, 'msg'=>string, 'host_id'=>int]
 */
function hosting_open_host($order_id)
{
	global $DB, $date, $conf;
	$order = hosting_order_get($order_id);
	if (!$order) {
		return ['ok' => false, 'msg' => '订单不存在'];
	}
	if ($order['status'] !== 'paid') {
		return ['ok' => false, 'msg' => '订单状态非已支付，无法开通'];
	}
	if ((int)$order['host_id'] > 0) {
		return ['ok' => false, 'msg' => '该订单已开通', 'host_id' => (int)$order['host_id']];
	}
	$plan = hosting_plan_get($order['plan_id']);
	if (!$plan) {
		hosting_order_set_status($order_id, 'failed', '套餐不存在');
		return ['ok' => false, 'msg' => '套餐不存在'];
	}
	$node = hosting_node_get($order['node']);
	if (!$node) {
		hosting_order_set_status($order_id, 'failed', '节点不存在');
		return ['ok' => false, 'msg' => '节点不存在'];
	}

	// 加载宝塔 API 类
	$bt_api_file = ROOT . 'src/Support/BtApi.php';
	if (!is_file($bt_api_file)) {
		hosting_order_set_status($order_id, 'failed', 'bt_api 类文件缺失');
		return ['ok' => false, 'msg' => 'bt_api 类文件缺失'];
	}
	require_once $bt_api_file;

	$btipe = ($node['ptl'] == 'true' ? 'https' : 'http') . '://' . $node['btip'] . ':' . $node['btdk'];
	$btkeye = $node['btmy'];
	$api = new bt_api($btipe, $btkeye);

	// 生成宝塔面板账号（保证 >=6 字符且全局唯一）
	$user_info_id = (int)$order['user_id'];
	$base_user = 'mb' . $user_info_id;
	$bt_user = $base_user . substr(md5($date . $order['order_no'] . mt_rand(100, 999)), 0, 6);
	$bt_pass = substr(md5($date . SYS_KEY . $order['order_no'] . mt_rand(1000, 9999)), 0, 12);

	// 生成站点目录名（防止重名）
	$hskr = mt_rand(4, 10);
	$rqsj = md5($date . $bt_user . mt_rand(100, 999));
	$wjler = substr($rqsj, $hskr, 3);
	$btserw = 'mnbt.' . $bt_user . $wjler;

	// 产品类型固定为主机（CDN 产品已下线）
	$cp_eh_lx = '主机';
	$cp_eh_ftp = 'true';
	$cp_eh_sql = 'true';
	// 确定 PHP 版本：优先使用节点已保存的，否则自动检测最新版本
	$phpVersion = $node['mrbts_php'] ?? '';
	if ($phpVersion === '' || $phpVersion === '00') {
		$phpList = $api->btapi_listphp();
		if (is_array($phpList)) {
			$versions = [];
			foreach ($phpList as $v) {
				if (($v['status'] ?? false) && ($v['version'] ?? '') !== '00') {
					$versions[] = $v['version'];
				}
			}
			if (!empty($versions)) {
				usort($versions, function($a, $b) { return strcmp($b, $a); });
				$phpVersion = $versions[0];
				$DB->query_prepare("UPDATE MN_bt SET mrbts_php=? WHERE btdh=? LIMIT 1", [$phpVersion, $order['node']]);
			}
		}
	}
	if ($phpVersion === '' || $phpVersion === '00') {
		hosting_order_set_status($order_id, 'failed', '无法获取节点 PHP 版本');
		return ['ok' => false, 'msg' => '无法获取该节点的 PHP 版本，请先在宝塔面板安装 PHP 或在节点管理中设置默认 PHP 版本'];
	}
	$mrwww = $phpVersion;
	$mrml = ($node['btos'] == '1' ? $conf['hxi'] : $conf['hxo']) . '/' . $btserw;

	// 计算到期时间（支持月/季/半年/年/两年/三年）
	$now_ts = time();
	$periodCfg = hosting_periods()[($order['period'] ?? 'month')] ?? hosting_periods()['month'];
	$expire_ts = strtotime('+' . (int)$periodCfg['months'] . ' months', $now_ts);
	$datae = date('Y-m-d', $expire_ts);

	// 调用宝塔 API 开通
	$r_data = $api->webkt($bt_user, $bt_pass, $btserw, $cp_eh_lx, $cp_eh_ftp, $cp_eh_sql, $phpVersion, $mrml);
	$cjqk = $r_data['siteStatus'] ?? false;
	$zdide = $r_data['siteId'] ?? 0;

	if (!$cjqk) {
		$err = $r_data['msg'] ?? '宝塔未返回站点ID';
		hosting_order_set_status($order_id, 'failed', '宝塔创建失败：' . $err);
		return ['ok' => false, 'msg' => '宝塔创建失败：' . $err];
	}

	// 设置到期时间
	$r_datan = $api->setdqsj($zdide, $datae);
	if (!($r_datan['status'] == '1' || $r_datan['status'] == 'true')) {
		// 设置到期失败不致命，继续流程，但记录备注
		@error_log('[hosting_shop] setdqsj failed for order ' . $order['order_no']);
	}

	// 按账号精确获取 FTP/数据库 ID（原为全表拉取，主机数多时会显著变慢）
	$aedfs = $api->sjid('ftps', $bt_user);
	$sqlfs = $api->sjid('databases', $bt_user);

	// 写入 MN_zj 表
	$webdx = json_encode(['max' => (int)$plan['spec_web'], 'dq' => 0]);
	$sqldx = json_encode(['max' => (int)$plan['spec_sql'], 'dq' => 0]);
	$flowratemax = json_encode(['max' => (int)$plan['spec_flow'], 'dq' => 0, 'statistics' => false]);
	$ymbds = (string)(int)$plan['spec_domain'];
	$now = $date ?: date('Y-m-d H:i:s');
	$kg = 'true';

	// 写入主机记录：max(id)+1 在并发下可能重复导致插入失败，失败时重新取号重试几次（与 api/api.php 开通逻辑一致）
	$insert_ok = false;
	for($tryi = 0; $tryi < 3; $tryi++){
		$rowe = $DB->get_row_prepare("SELECT id FROM MN_zj WHERE 1 order by id desc limit 1");
		$new_zj_id = $rowe ? ((int)$rowe['id'] + 1) : 1;
		if($DB->query_prepare(
			"INSERT INTO `MN_zj` (`id`, `ssbt`, `user`, `pass`, `sqluser`, `sqlpass`, `data`, `datae`, `qk`, `btid`, `sqldz`, `ftpid`, `ymbds`, `hxa`, `hxb`, `hxc`, `hxd`, `llmax`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
			[$new_zj_id, $order['node'], $bt_user, mnbt_secret_encrypt($bt_pass), $bt_user, mnbt_secret_encrypt($bt_pass), $now, $datae, $kg, $zdide, $btserw, $aedfs, $ymbds, $webdx, $sqldx, '2', $sqlfs, $flowratemax]
		)){
			$insert_ok = true;
			break;
		}
	}
	if (!$insert_ok) {
		// 宝塔站点已开通但本地数据库写入失败：回滚删除宝塔站点，避免留下无主站点
		$api->delsite($zdide, $btserw);
		hosting_order_set_status($order_id, 'failed', '本地数据库写入失败，已回滚宝塔站点');
		return ['ok' => false, 'msg' => '本地数据库写入失败，请联系管理员'];
	}

	// 回填订单
	hosting_order_set_status($order_id, 'opened', '主机已开通，账号：' . $bt_user);
	$DB->query_prepare(
		"UPDATE MN_plugin_hosting_order SET host_id=? WHERE id=?",
		[$new_zj_id, $order_id]
	);

	// 写入资产表
	$DB->query_prepare(
		"INSERT INTO MN_plugin_hosting_asset (user_id, order_id, host_id, plan_id, plan_name, expire_at, status, created_at) VALUES (?,?,?,?,?,?,?,?)",
		[$user_info_id, $order_id, $new_zj_id, (int)$plan['id'], $plan['name'], $datae, 'active', $now]
	);

	// 触发 host.created 钩子（与 admin 开通逻辑保持一致）
	if (function_exists('mnbt_do_action')) {
		$host_row = $DB->get_row_prepare("SELECT * FROM MN_zj WHERE id=? LIMIT 1", [$new_zj_id]);
		mnbt_do_action('host.created', $host_row ?: ['id' => $new_zj_id, 'user' => $bt_user, 'ssbt' => $order['node']], ['source' => 'hosting_shop', 'order_id' => $order_id, 'user_id' => $user_info_id]);
	}

	return ['ok' => true, 'msg' => '开通成功', 'host_id' => $new_zj_id, 'bt_user' => $bt_user, 'bt_pass' => $bt_pass, 'expire' => $datae];
}

/* ============================================================
 *  续费（用户自助续费）
 * ============================================================ */

/** 获取单个资产（含主机到期/状态/节点标识，归属校验由调用方完成）。 */
function hosting_asset_get($asset_id)
{
	global $DB;
	return $DB->get_row_prepare(
		"SELECT a.*, zj.user AS host_user, zj.pass AS host_pass, zj.datae AS host_datae, zj.qk AS host_qk, zj.btid, zj.sqldz, zj.ftpid, zj.ssbt
		 FROM MN_plugin_hosting_asset a
		 LEFT JOIN MN_zj zj ON zj.id = a.host_id
		 WHERE a.id=? LIMIT 1",
		[(int)$asset_id]
	) ?: null;
}

/**
 * 计算续费后的到期日期：未到期自当前到期日顺延，已到期自当日顺延。
 */
function hosting_renew_next_expire($current_expire, $period)
{
	$periods = hosting_periods();
	$months = (int)($periods[$period]['months'] ?? 1);
	$ts = strtotime((string)$current_expire);
	if (!$ts || $ts < time()) {
		$ts = time();
	}
	return date('Y-m-d', strtotime('+' . $months . ' months', $ts));
}

/**
 * 创建续费订单。复用 MN_plugin_hosting_order 表，host_id>0 表示续费单（新购单该字段为 0，
 * 且 hosting_open_host 对 host_id>0 的订单本就拒绝开通，两不相扰）。
 * @return array ['ok'=>bool, 'msg'=>string, 'order_no'=>string, 'order_id'=>int, 'amount_cents'=>int]
 */
function hosting_renew_order_create($user, $asset, $period)
{
	global $DB, $date;
	if (!$asset || (int)$asset['host_id'] <= 0) {
		return ['ok' => false, 'msg' => '资产不存在或未关联主机'];
	}
	$plan = hosting_plan_get((int)$asset['plan_id']);
	if (!$plan) {
		return ['ok' => false, 'msg' => '原套餐已不存在，无法在线续费，请联系管理员'];
	}
	$periods = hosting_periods();
	if (!isset($periods[$period])) {
		return ['ok' => false, 'msg' => '无效的续费周期'];
	}
	$enabled = hosting_plan_enabled_periods($plan);
	if (!in_array($period, $enabled, true)) {
		return ['ok' => false, 'msg' => '该套餐不支持此续费周期'];
	}
	$field = hosting_period_price_field($period);
	$amount_cents = $field ? (int)($plan[$field] ?? 0) : 0;
	if ($amount_cents < 0) {
		return ['ok' => false, 'msg' => '该套餐此周期价格异常'];
	}
	$now = $date ?: date('Y-m-d H:i:s');
	$order_no = date("YmdHis") . mt_rand(1000, 9999);
	$ok = $DB->query_prepare(
		"INSERT INTO MN_plugin_hosting_order (user_id, plan_id, plan_name, period, amount_cents, order_no, host_id, node, status, remark, created_at, paid_at, opened_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
		[(int)$user['id'], (int)$plan['id'], $plan['name'], $period, $amount_cents, $order_no, (int)$asset['host_id'], (string)($asset['ssbt'] ?? ''), 'pending', '', $now, '', '']
	);
	if (!$ok) {
		return ['ok' => false, 'msg' => '续费订单写入失败'];
	}
	$row = $DB->get_row_prepare("SELECT id FROM MN_plugin_hosting_order WHERE order_no=? LIMIT 1", [$order_no]);
	$order_id = $row ? (int)$row['id'] : 0;
	return ['ok' => true, 'order_no' => $order_no, 'order_id' => $order_id, 'amount_cents' => $amount_cents];
}

/**
 * 应用续费：延长 MN_zj.datae、同步宝塔到期时间、到期暂停的主机自动解停、
 * 同步资产表并完结订单。由 order.paid 钩子在续费单支付完成后调用。
 * 解停/续费语义与 api/api.php gn=xf、admin/api/zj.php 保持一致。
 * @return array ['ok'=>bool, 'msg'=>string, 'old_date'=>string, 'new_date'=>string]
 */
function hosting_renew_apply($order_id)
{
	global $DB, $date;
	$order = hosting_order_get($order_id);
	if (!$order) {
		return ['ok' => false, 'msg' => '续费订单不存在'];
	}
	if ((int)$order['host_id'] <= 0) {
		return ['ok' => false, 'msg' => '非续费订单'];
	}
	// 幂等：已处理过直接返回成功
	if ($order['status'] === 'opened') {
		return ['ok' => true, 'msg' => '该续费订单已处理'];
	}
	if ($order['status'] !== 'paid') {
		return ['ok' => false, 'msg' => '续费订单状态非已支付'];
	}
	$host = $DB->get_row_prepare("SELECT * FROM MN_zj WHERE id=? LIMIT 1", [(int)$order['host_id']]);
	if (!$host) {
		hosting_order_set_status($order_id, 'failed', '续费失败：主机记录不存在');
		return ['ok' => false, 'msg' => '主机记录不存在，请联系管理员'];
	}

	$old_date = (string)($host['datae'] ?? '');
	$new_date = hosting_renew_next_expire($old_date, (string)($order['period'] ?? 'month'));
	$resumed = false;

	// 同步宝塔到期时间；到期暂停（qk=='false'）且新到期日在未来时自动解停
	$node = hosting_node_get((string)$host['ssbt']);
	if ($node) {
		$bt_api_file = ROOT . 'src/Support/BtApi.php';
		if (is_file($bt_api_file)) {
			require_once $bt_api_file;
			$btipe = ($node['ptl'] == 'true' ? 'https' : 'http') . '://' . $node['btip'] . ':' . $node['btdk'];
			$api = new bt_api($btipe, $node['btmy']);
			$api->setdqsj($host['btid'], $new_date);
			if ($host['qk'] == 'false' && strtotime($new_date) - time() > 0) {
				$api->siteqt($host['btid'], $host['sqldz'], true);
				$api->setftpzt($host['ftpid'], $host['user'], '1');
				$resumed = true;
			}
		}
	}

	if ($resumed) {
		$ok = $DB->query_prepare("UPDATE MN_zj SET datae=?, qk='true' WHERE id=?", [$new_date, (int)$host['id']]);
	} else {
		$ok = $DB->query_prepare("UPDATE MN_zj SET datae=? WHERE id=?", [$new_date, (int)$host['id']]);
	}
	if (!$ok) {
		hosting_order_set_status($order_id, 'failed', '续费失败：数据库写入失败');
		return ['ok' => false, 'msg' => '续费失败，数据库写入失败，请联系管理员'];
	}

	// 同步资产表到期时间与状态
	$DB->query_prepare(
		"UPDATE MN_plugin_hosting_asset SET expire_at=?, status='active' WHERE host_id=?",
		[$new_date, (int)$host['id']]
	);

	hosting_order_set_status($order_id, 'opened', '续费成功，到期 ' . $new_date);
	mnbt_log($host['user'], '主机续费', '资产续费 ' . $old_date . '=>' . $new_date . '（订单' . $order['order_no'] . '）', '修改成功', $DB);
	$host_row = $DB->get_row_prepare("SELECT * FROM MN_zj WHERE id=? LIMIT 1", [(int)$host['id']]);
	if (function_exists('mnbt_do_action')) {
		mnbt_do_action('host.renewed', $host_row ?: array_merge($host, ['datae' => $new_date]), [
			'source'   => 'hosting_shop',
			'order_id' => $order_id,
			'old_date' => $old_date,
			'new_date' => $new_date,
		]);
	}

	return ['ok' => true, 'msg' => '续费成功', 'old_date' => $old_date, 'new_date' => $new_date];
}
