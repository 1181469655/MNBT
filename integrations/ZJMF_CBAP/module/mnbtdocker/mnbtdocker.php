<?php
/**
 * MNBT Docker（梦奈宝塔容器）— idcsmart_common server module
 *
 * 通过 MNBT 外部 API（api/docker.php）对接 Docker 容器分销。
 * 单容器模型：开通仅创建 Docker 账号，容器由用户登录 MNBT Docker 控制台后在应用商店创建。
 *
 * 对接动作（gn）：cfif/kt/zt/jc/tj/xf/bg/czmm/ztcx/start/stop/restart
 * 服务器字段映射：
 *   server_ip        → MNBT 域名
 *   server_username  → 节点编号（MN_docker_node.id，自增ID）
 *   server_password  → 调用密钥 md5(ktmy.qmk)，可留空（API 侧默认 md5('')）
 *   accesshash       → MNBT 系统 API 密钥
 *   secure/port      → HTTPS/端口
 *
 * 状态映射（与魔方参考实现一致）：
 *   qk=paused/expired/pruned → suspend
 *   container_status=none/creating → process（未创建容器/创建中）
 *   container_status=running → on；stopped → off
 *
 * 注意：与 mnbthost 模块（api/api.php，虚拟主机）互不影响，可同时启用。
 * 生命周期 $params 不含 server_username，节点编号从服务器表兜底查询。
 */

use app\common\model\HostModel;
use server\idcsmart_common\model\IdcsmartCommonServerHostLinkModel;
use server\idcsmart_common\model\IdcsmartCommonServerModel;

// =====================================================================
// MetaData
// =====================================================================

function mnbtdocker_MetaData()
{
    return [
        'DisplayName' => 'MNBT Docker（梦奈宝塔容器）',
        'APIVersion'  => '1.0',
        'HelpDoc'     => 'https://github.com/1181469655/MNBT',
        'version'     => '1.0.0',
    ];
}

// =====================================================================
// ConfigOptions（商品配置项）
// =====================================================================

function mnbtdocker_ConfigOptions()
{
    return [
        [
            'type'        => 'text',
            'name'        => '默认套餐 ID',
            'placeholder' => 'MN_docker_plan.id，留空不绑定',
            'description' => 'ID',
            'default'     => '',
            'key'         => 'plan_id',
        ],
        [
            'type'        => 'text',
            'name'        => '控制台地址',
            'placeholder' => '留空自动拼接 /docker/login.php',
            'description' => '可选',
            'default'     => '',
            'key'         => 'console_url',
        ],
    ];
}

// =====================================================================
// 测试连接
// =====================================================================

function mnbtdocker_TestLink($params)
{
    $result = ['status' => 200, 'data' => ['server_status' => 0]];

    list($api_url, $api_key, $node_id) = mnbtdocker_ResolveParams($params, true);
    if ($api_url === '') {
        $result['data']['msg'] = '未配置服务器 IP/域名';
        return $result;
    }
    if ($api_key === '') {
        $result['data']['msg'] = '未配置 Access Hash（MNBT 系统 API 密钥）';
        return $result;
    }
    if ($node_id === '') {
        $result['data']['msg'] = '未配置用户名（Docker 节点编号）';
        return $result;
    }

    // cfif 仅校验密钥与节点有效性，username 传占位值
    $r = mnbtdocker_ApiCall($params, 'cfif', ['username' => 'test'], 15);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        $result['data']['server_status'] = 1;
    } else {
        $result['data']['msg'] = $r['msg'] ?? '连接失败';
    }
    return $result;
}

// ---------------------------------------------------------------------
// 开通（仅开通 Docker 账号，容器由用户在控制台创建）
// ---------------------------------------------------------------------
function mnbtdocker_CreateAccount($params)
{
    $hostid = (int)($params['hostid'] ?? 0);

    // 幂等：本地已有关联时先核实远端是否存在
    $linked = mnbtdocker_GetLinkedUsername($hostid);
    if ($linked !== '') {
        $remote = mnbtdocker_RemoteExists($params, $linked);
        if ($remote === true) {
            return ['status' => 'success', 'msg' => 'Docker 账号已存在，无需重复创建'];
        }
        if ($remote === null) {
            return ['status' => 'error', 'msg' => '查询 MNBT Docker 状态失败，请稍后重试'];
        }
        // 本地有关联但远端不存在：清理关联后按新开通继续（自愈）
        mnbtdocker_ClearLink($hostid);
    }

    list($api_url, $api_key, $node_id) = mnbtdocker_ResolveParams($params);
    if ($api_url === '') {
        return ['status' => 'error', 'msg' => '未配置服务器 IP/域名，无法开通'];
    }
    if ($api_key === '') {
        return ['status' => 'error', 'msg' => '未配置 Access Hash（MNBT 系统 API 密钥），无法开通'];
    }
    if ($node_id === '') {
        return ['status' => 'error', 'msg' => '未配置用户名（Docker 节点编号），无法开通'];
    }

    $username = mnbtdocker_GenUsername($params);
    if ($username === '') {
        return ['status' => 'error', 'msg' => '产品标识为空，无法生成 Docker 账号'];
    }
    $password = mnbtdocker_GetPassword($params);

    $extra = [
        'username' => $username,
        'password' => $password,
        'dqtime'   => mnbtdocker_GetDueDate($params),
        'email'    => trim((string)($params['user_info']['email'] ?? '')),
    ];
    $plan_id = mnbtdocker_GetOption($params, 'plan_id', 1, '');
    if ($plan_id !== '') {
        $extra['plan_id'] = $plan_id;
    }

    $r = mnbtdocker_ApiCall($params, 'kt', $extra);
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        return ['status' => 'error', 'msg' => $r['msg'] ?? '开通失败，请稍后重试'];
    }

    // 回写关联：username/password 供前台展示与后续操作
    mnbtdocker_SaveLink($hostid, $username, $password);

    return [
        'status'   => 'success',
        'msg'      => 'Docker 账号开通成功，容器请在控制台应用商店创建',
        'username' => $username,
        'password' => $password,
    ];
}

// ---------------------------------------------------------------------
// 暂停 / 解除暂停 / 删除
// ---------------------------------------------------------------------
function mnbtdocker_SuspendAccount($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }
    // zt：停容器 + qk=paused
    $r = mnbtdocker_ApiCall($params, 'zt');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '暂停成功'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '暂停失败，请稍后重试'];
}

function mnbtdocker_UnsuspendAccount($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }
    $r = mnbtdocker_ApiCall($params, 'jc');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '解除暂停成功'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '解除暂停失败，请稍后重试'];
}

function mnbtdocker_TerminateAccount($params)
{
    $hostid = (int)($params['hostid'] ?? 0);
    // 本地无关联时按幂等成功处理
    if (mnbtdocker_GetLinkedUsername($hostid) === '') {
        return ['status' => 'success', 'msg' => '账号已删除'];
    }

    // tj：立即删除容器 + 删除账号
    $r = mnbtdocker_ApiCall($params, 'tj');
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        // 远端已不存在：清理本地关联后按成功处理（幂等自愈）
        if (mnbtdocker_IsNotFoundMsg($r['msg'] ?? '')) {
            mnbtdocker_ClearLink($hostid);
            return ['status' => 'success', 'msg' => '账号已删除'];
        }
        return ['status' => 'error', 'msg' => $r['msg'] ?? '删除失败，请稍后重试'];
    }

    mnbtdocker_ClearLink($hostid);
    return ['status' => 'success', 'msg' => '删除成功'];
}

// ---------------------------------------------------------------------
// 续费 / 升降级
// ---------------------------------------------------------------------
function mnbtdocker_Renew($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        // 续费是付费动作，无关联必须报错，禁止静默假成功
        return ['status' => 'error', 'msg' => '未找到账号关联，无法续费，请先开通产品'];
    }

    $r = mnbtdocker_ApiCall($params, 'xf', ['setdate' => mnbtdocker_GetDueDate($params)]);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '续费成功'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '续费失败，请稍后重试'];
}

function mnbtdocker_ChangePackage($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }

    // 升降级读取变更后的新套餐 ID
    $plan_id = mnbtdocker_GetOption($params, 'plan_id', 1, '');
    if ($plan_id === '' || (int)$plan_id <= 0) {
        return ['status' => 'error', 'msg' => '未找到新套餐 ID，请确认商品配置项「默认套餐 ID」已填写'];
    }

    $r = mnbtdocker_ApiCall($params, 'bg', ['plan_id' => $plan_id]);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '套餐已变更，运行中容器配额将在重建后生效'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '套餐变更失败，请稍后重试'];
}

// ---------------------------------------------------------------------
// 重置密码（重置后旧 docker_token 自动失效）
// ---------------------------------------------------------------------
function mnbtdocker_CrackPassword($params, $new_pass = '')
{
    // 新密码优先取框架第二参数，回退到 $params['password']
    if (empty($new_pass)) {
        $new_pass = (string)($params['password'] ?? '');
    }
    if ($new_pass === '') {
        return ['status' => 'error', 'msg' => '缺少新密码'];
    }
    $linked = mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }

    $r = mnbtdocker_ApiCall($params, 'czmm', ['password' => $new_pass]);
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        return ['status' => 'error', 'msg' => $r['msg'] ?? '重置密码失败，请稍后重试'];
    }

    // 回写新密码，保证前台展示与远端一致
    mnbtdocker_SaveLink((int)($params['hostid'] ?? 0), $linked, $new_pass);

    return ['status' => 'success', 'msg' => '密码重置成功，旧登录令牌已失效'];
}

// ---------------------------------------------------------------------
// 容器开机 / 关机 / 重启
// ---------------------------------------------------------------------
function mnbtdocker_On($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }
    $r = mnbtdocker_ApiCall($params, 'start');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '容器已启动'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '容器启动失败，请稍后重试'];
}

function mnbtdocker_Off($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }
    $r = mnbtdocker_ApiCall($params, 'stop');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '容器已停止'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '容器停止失败，请稍后重试'];
}

function mnbtdocker_Reboot($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }
    $r = mnbtdocker_ApiCall($params, 'restart');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '容器已重启'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '容器重启失败，请稍后重试'];
}

// ---------------------------------------------------------------------
// 状态查询 / 同步
// ---------------------------------------------------------------------
function mnbtdocker_Status($params)
{
    $linked = mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'success', 'data' => ['status' => 'off', 'des' => '不存在']];
    }

    $r = mnbtdocker_ApiCall($params, 'ztcx', [], 15);
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        // 远端确认不存在时返回 off，其余查询失败一律 unknown，不阻塞主流程
        if (mnbtdocker_IsNotFoundMsg($r['msg'] ?? '')) {
            return ['status' => 'success', 'data' => ['status' => 'off', 'des' => '不存在']];
        }
        return ['status' => 'success', 'data' => ['status' => 'unknown', 'des' => '未知']];
    }

    $data = $r['data'] ?? [];
    $mapped = mnbtdocker_MapStatus($data['user'] ?? []);

    // 附加容器端口信息
    $container = $data['container'] ?? null;
    if ($mapped['status'] === 'on' && !empty($container['port']) && is_array($container['port'])) {
        $mapped['des'] .= ' | 端口：' . implode(', ', $container['port']);
    }

    return ['status' => 'success', 'data' => $mapped];
}

function mnbtdocker_Sync($params)
{
    return mnbtdocker_Status($params);
}

// ---------------------------------------------------------------------
// 后台按钮显隐（未关联隐藏生命周期按钮，已关联隐藏开通按钮）
// ---------------------------------------------------------------------
function mnbtdocker_AdminButtonHide($params)
{
    $linked = mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) !== '';
    if ($linked) {
        return ['CreateAccount'];
    }
    return [
        'SuspendAccount',
        'UnsuspendAccount',
        'TerminateAccount',
        'Renew',
        'On',
        'Off',
        'Reboot',
        'Sync',
        'CrackPassword',
        'ManagePanel',
    ];
}

// ---------------------------------------------------------------------
// 管理面板入口（后台按钮）
// ---------------------------------------------------------------------
function mnbtdocker_ManagePanel($params)
{
    list(, , , , $console_url) = mnbtdocker_ResolveParams($params);
    if ($console_url === '') {
        return ['status' => 'error', 'msg' => '未配置控制台地址'];
    }
    return ['status' => 'success', 'url' => $console_url];
}

// ---------------------------------------------------------------------
// 前台输出：容器信息（状态/账号/密码/控制台）
// ---------------------------------------------------------------------
function mnbtdocker_ClientArea($params)
{
    // 未开通（无账号关联）时不显示自定义页
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return [];
    }
    return [
        'console' => ['name' => '容器信息', 'template' => 'templates/console.html'],
    ];
}

function mnbtdocker_ClientAreaOutput($params, $key)
{
    if ($key !== 'console') {
        return '';
    }
    $hostid = (int)($params['hostid'] ?? 0);
    $username = mnbtdocker_GetLinkedUsername($hostid);
    if ($username === '') {
        return '';
    }

    // 查询最新状态（ztcx 读 MNBT 本地表，响应快）
    $status_text = '未知';
    $status_class = 'unknown';
    $ports = [];
    $r = mnbtdocker_ApiCall($params, 'ztcx', [], 15);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        $data = $r['data'] ?? [];
        $mapped = mnbtdocker_MapStatus($data['user'] ?? []);
        $status_text = $mapped['des'];
        $status_class = in_array($mapped['status'], ['on', 'off', 'suspend', 'process'], true)
            ? $mapped['status'] : 'unknown';
        $container = $data['container'] ?? null;
        if (!empty($container['port']) && is_array($container['port'])) {
            $ports = $container['port'];
        }
    }

    list(, , , , $console_url) = mnbtdocker_ResolveParams($params);

    return [
        'template' => 'templates/console.html',
        'vars'     => [
            'username'     => htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
            'password'     => htmlspecialchars((string)($params['password'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'status_text'  => htmlspecialchars($status_text, ENT_QUOTES, 'UTF-8'),
            'status_class' => htmlspecialchars($status_class, ENT_QUOTES, 'UTF-8'),
            'console_url'  => htmlspecialchars($console_url, ENT_QUOTES, 'UTF-8'),
            'ports'        => array_map('htmlspecialchars', array_map('strval', $ports)),
        ],
    ];
}

// ---------------------------------------------------------------------
// 后台产品页附加信息
// ---------------------------------------------------------------------
function mnbtdocker_AdminArea($params)
{
    $hostid = (int)($params['hostid'] ?? 0);
    $username = mnbtdocker_GetLinkedUsername($hostid);
    if ($username === '') {
        return ['Docker 账号' => '未开通', 'Docker 密码' => '未生成'];
    }
    return [
        'Docker 账号' => htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
        'Docker 密码' => htmlspecialchars((string)($params['password'] ?? ''), ENT_QUOTES, 'UTF-8'),
    ];
}

// ---------------------------------------------------------------------
// 前台自定义按钮：打开容器控制台
// ---------------------------------------------------------------------
function mnbtdocker_ClientButton($params)
{
    // 未开通（无账号关联）时不显示自定义按钮
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return [];
    }
    return [
        'console' => [
            'place' => 'console',
            'name'  => '打开容器控制台',
            'desc'  => '跳转到 MNBT Docker 控制台（需用 Docker 账号登录）',
        ],
    ];
}

function mnbtdocker_AllowFunction()
{
    return [
        'client' => ['console'],
        'admin'  => [],
    ];
}

function mnbtdocker_console($params)
{
    if (mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到账号关联，请先开通产品'];
    }
    list(, , , , $console_url) = mnbtdocker_ResolveParams($params);
    if ($console_url === '') {
        return ['status' => 'error', 'msg' => '未配置控制台地址'];
    }
    return ['status' => 'success', 'msg' => '正在跳转到容器控制台', 'url' => $console_url];
}

// =====================================================================
// 内部辅助函数
// =====================================================================

/**
 * 解析连接参数
 * 服务器字段映射：server_ip → MNBT 域名；server_username → 节点编号；
 * server_password → 调用密钥（框架已解密，可为空）；accesshash → 系统 API 密钥。
 * 生命周期参数不含 server_username，从服务器表兜底查询。
 *
 * @param array $params  业务参数
 * @param bool  $is_test 测试连接场景（参数含完整服务器字段）
 * @return array [api_url, api_key, node_id, call_key, console_url]
 */
/**
 * 读取服务器表配置（生命周期参数不含 server_username，按 serverid 重查兜底）
 * 测试连接路径参数本身即服务器记录，直接返回 $params。
 */
function mnbtdocker_GetServerConfig($params)
{
    $serverid = (int)($params['serverid'] ?? 0);
    if ($serverid > 0) {
        $server = (new IdcsmartCommonServerModel())->where('id', $serverid)->find();
        return $server ? $server->toArray() : [];
    }
    return $params;
}

function mnbtdocker_ResolveParams($params, $is_test = false)
{
    $scheme = ($params['secure'] ?? '') == '1' ? 'https' : 'http';
    $host = trim((string)($params['server_ip'] ?? ''));
    if ($host === '' && !empty($params['server_host'])) {
        $host = trim((string)$params['server_host']);
    }
    $port = trim((string)($params['port'] ?? ''));

    $api_url = '';
    if ($host !== '') {
        $api_url = $scheme . '://' . $host;
        if ($port !== '' && $port != '80' && $port != '443') {
            $api_url .= ':' . $port;
        }
        $api_url .= '/api/docker.php';
    }

    $api_key  = trim((string)($params['accesshash'] ?? ''));
    $call_key = trim((string)($params['server_password'] ?? ''));

    // 节点编号：测试连接参数含 server_username；生命周期参数不含，查服务器表兜底
    $node_id = trim((string)($params['server_username'] ?? ''));
    if ($node_id === '') {
        $server = mnbtdocker_GetServerConfig($params);
        if (!empty($server['username'])) {
            $node_id = trim((string)$server['username']);
        }
    }

    // 控制台地址：优先商品配置，留空按服务器地址拼接 Docker 登录页
    $configoptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    $console_url = trim((string)($configoptions['console_url'] ?? ''));
    if ($console_url === '') {
        $console_url = trim((string)($params['config_option2'] ?? ''));
    }
    if ($console_url === '' && $host !== '') {
        $console_url = $scheme . '://' . $host;
        if ($port !== '' && $port != '80' && $port != '443') {
            $console_url .= ':' . $port;
        }
        $console_url .= '/docker/login.php';
    }

    return [$api_url, $api_key, $node_id, $call_key, $console_url];
}

/**
 * 调用 MNBT Docker API
 *
 * @param array  $params  业务参数
 * @param string $gn      动作（cfif/kt/zt/jc/tj/xf/bg/czmm/ztcx/start/stop/restart）
 * @param array  $extra   额外 POST 字段（业务参数）
 * @param int    $timeout 请求总超时（秒）
 * @return array MNBT 响应（success/code/msg/data）或本地错误结构
 */
function mnbtdocker_ApiCall($params, $gn, $extra = [], $timeout = 30)
{
    list($api_url, $api_key, $node_id, $call_key) = mnbtdocker_ResolveParams($params);

    if ($api_url === '') {
        return ['success' => false, 'code' => 0, 'msg' => '未配置服务器 IP/域名'];
    }
    if ($api_key === '') {
        return ['success' => false, 'code' => 0, 'msg' => '未配置 Access Hash（MNBT 系统 API 密钥）'];
    }
    if ($node_id === '') {
        return ['success' => false, 'code' => 0, 'msg' => '未配置用户名（Docker 节点编号）'];
    }
    // 调用密钥为空时兜底 md5('')，适配节点未设置调用密钥的场景
    if ($call_key === '') {
        $call_key = md5('');
    }

    // Docker 用户名：优先 link 关联，开通场景回退到产品标识
    $username = mnbtdocker_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($username === '') {
        $username = mnbtdocker_GenUsername($params);
    }

    $post = array_merge([
        'mn_bh'    => $node_id,
        'mn_key'   => $api_key,
        'mn_keye'  => $call_key,
        'mn_vs'    => 15,
        'username' => $username,
    ], $extra);

    $timeout = max(5, (int)$timeout);
    $is_https = strpos($api_url, 'https://') === 0;
    $target = $api_url . '?gn=' . urlencode($gn);

    // MNBT 站点多使用宝塔默认自签证书，默认跳过证书校验（允许自签）
    $r = mnbtdocker_CurlExec($target, $post, $timeout);
    if ($r['errno'] !== 0 && $is_https) {
        // TLS 协议/密码套件不匹配时固定 TLS1.2 重试一次
        $r = mnbtdocker_CurlExec($target, $post, $timeout, defined('CURL_SSLVERSION_TLSv1_2') ? CURL_SSLVERSION_TLSv1_2 : 6);
    }

    if ($r['errno'] === 0) {
        $decoded = json_decode($r['resp'], true);
        if (is_array($decoded)) {
            if (isset($decoded['msg']) && is_string($decoded['msg'])) {
                $decoded['msg'] = mnbtdocker_MaskMsg($decoded['msg'], $params);
            }
            return $decoded;
        }
        return ['success' => false, 'code' => 0, 'msg' => 'MNBT 接口返回异常，请稍后重试'];
    }

    // HTTPS 握手仍失败：用 HTTP 做诊断性探测，命中则给出明确配置指引
    $errno = $r['errno'];
    if ($is_https && in_array($errno, [35, 58, 60, 64, 66, 77])) {
        $r = mnbtdocker_CurlExec('http://' . substr($api_url, 8) . '?gn=' . urlencode($gn), $post, $timeout);
        if ($r['errno'] === 0 && is_array(json_decode($r['resp'], true))) {
            return ['success' => false, 'code' => 0, 'msg' => 'MNBT 站点不支持 HTTPS（HTTP 连通正常），请在服务器接口关闭 SSL 选项后重试'];
        }
    }

    return ['success' => false, 'code' => 0, 'msg' => mnbtdocker_CurlErrMsg($errno)];
}

/**
 * 执行单次 cURL 请求（跳过证书校验，允许自签 SSL 证书）
 * @return array ['errno' => int, 'resp' => string]
 */
function mnbtdocker_CurlExec($url, $post, $timeout, $sslversion = null)
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($post),
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded; charset=UTF-8'],
    ]);
    if ($sslversion !== null) {
        curl_setopt($ch, CURLOPT_SSLVERSION, $sslversion);
    }
    $resp = curl_exec($ch);
    $errno = curl_errno($ch);
    curl_close($ch);
    return ['errno' => $errno, 'resp' => is_string($resp) ? $resp : ''];
}

/**
 * cURL 错误码转用户可读提示
 */
function mnbtdocker_CurlErrMsg($errno)
{
    $map = [
        6  => '域名解析失败，请检查服务器 IP 是否填写正确',
        7  => '无法连接到目标端口，请检查端口与服务器状态',
        28 => '请求超时，请检查网络连通性',
        35 => 'SSL 握手失败，请确认服务器接口的 SSL 开关、端口与 MNBT 站点实际配置一致（HTTP 站点请勿开启 SSL）',
        60 => 'SSL 证书校验失败，MNBT 站点可能使用自签证书',
        77 => '本机 CA 证书配置异常，无法校验 SSL 证书',
    ];
    return isset($map[$errno])
        ? '连接 MNBT 服务器失败：' . $map[$errno]
        : '连接 MNBT 服务器失败（curl 错误码 ' . (int)$errno . '），请检查服务器地址与网络';
}

/**
 * Docker 账号状态映射（MNBT → 框架状态）
 * 框架状态集合：on/off/suspend/process/unknown
 */
function mnbtdocker_MapStatus($user)
{
    $qk = (string)($user['qk'] ?? 'active');
    $cs = (string)($user['container_status'] ?? 'none');

    if ($qk === 'paused' || $qk === 'expired' || $qk === 'pruned') {
        $des = $qk === 'paused' ? '已暂停' : ($qk === 'pruned' ? '容器已清理' : '已到期');
        return ['status' => 'suspend', 'des' => $des];
    }
    if ($cs === 'none') {
        return ['status' => 'process', 'des' => '未创建容器（请在控制台应用商店创建）'];
    }
    if ($cs === 'creating') {
        return ['status' => 'process', 'des' => '容器创建中'];
    }
    if ($cs === 'running') {
        return ['status' => 'on', 'des' => '运行中'];
    }
    if ($cs === 'stopped') {
        return ['status' => 'off', 'des' => '已停止'];
    }
    return ['status' => 'unknown', 'des' => '未知状态'];
}

/**
 * 判断错误信息是否为"账号不存在"类业务提示（幂等删除/状态判定用）
 */
function mnbtdocker_IsNotFoundMsg($msg)
{
    $msg = (string)$msg;
    if ($msg === '') {
        return false;
    }
    $keywords = ['用户不存在', '不存在该用户', '不存在用户', '账号不存在'];
    foreach ($keywords as $keyword) {
        if (mb_strpos($msg, $keyword) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * 查询远端账号是否存在
 * @return bool true 存在 / false 不存在 / null 查询失败（网络/认证异常）
 */
function mnbtdocker_RemoteExists($params, $username)
{
    $r = mnbtdocker_ApiCall($params, 'ztcx', ['username' => $username], 15);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return true;
    }
    if (mnbtdocker_IsNotFoundMsg($r['msg'] ?? '')) {
        return false;
    }
    return null;
}

/**
 * 读取本地已保存的 Docker 账号关联，未保存时返回空字符串
 */
function mnbtdocker_GetLinkedUsername($hostid)
{
    $hostid = (int)$hostid;
    if ($hostid <= 0) {
        return '';
    }
    $link = (new IdcsmartCommonServerHostLinkModel())->where('host_id', $hostid)->find();
    return $link ? trim((string)$link['username']) : '';
}

/**
 * 保存账号关联与密码（username=Docker 账号，password=加密密码）
 * link 记录由框架 after_order_create 钩子创建，且模块被调用的前提是记录存在，故这里只做更新。
 */
function mnbtdocker_SaveLink($hostid, $username, $password)
{
    $hostid = (int)$hostid;
    if ($hostid <= 0) {
        return;
    }
    $update = ['username' => $username];
    if ($password !== '') {
        $update['password'] = password_encrypt($password);
    }
    (new IdcsmartCommonServerHostLinkModel())->where('host_id', $hostid)->update($update);
}

/**
 * 清理账号关联（保留记录、置空字段，保证删除后 Status 返回"不存在"）
 */
function mnbtdocker_ClearLink($hostid)
{
    (new IdcsmartCommonServerHostLinkModel())->where('host_id', (int)$hostid)
        ->update(['username' => '', 'vserverid' => 0, 'password' => '']);
}

/**
 * 生成 Docker 账号：优先取产品标识（host.name），过滤非法字符；
 * 为空时用 dock+hostid 兜底（Docker 账号全局唯一）。
 */
function mnbtdocker_GenUsername($params)
{
    // 开通等场景直接使用 domain 参数（即 host.name），避免多余查询
    $name = trim((string)($params['domain'] ?? ''));
    if ($name === '' && !empty($params['hostid'])) {
        $host = (new HostModel())->find((int)$params['hostid']);
        $name = trim((string)($host['name'] ?? ''));
    }
    // 仅保留字母数字，避免特殊字符影响账号创建
    $name = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($name));
    if ($name !== '' && strlen($name) >= 4) {
        return $name;
    }
    return 'dock' . str_pad((string)(int)($params['hostid'] ?? 0), 3, '0', STR_PAD_LEFT);
}

/**
 * 获取开通/重置用的密码，系统未下发时自动生成
 */
function mnbtdocker_GetPassword($params)
{
    $password = trim((string)($params['password'] ?? ''));
    if ($password === '') {
        $password = mnbtdocker_GenPassword(12);
    }
    return $password;
}

/**
 * 生成字母数字混合密码
 */
function mnbtdocker_GenPassword($length = 12)
{
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $password = '';
    $max = strlen($chars) - 1;
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, $max)];
    }
    return $password;
}

/**
 * 获取到期时间（Y-m-d），0 表示永不到期（MNBT 约定 dqtime/setdate=0 为永久）
 */
function mnbtdocker_GetDueDate($params)
{
    $host = (new HostModel())->find((int)($params['hostid'] ?? 0));
    $due_time = (int)($host['due_time'] ?? 0);
    if ($due_time <= 0) {
        return '0';
    }
    return date('Y-m-d', $due_time);
}

/**
 * 读取商品配置项（configoptions[key] 优先，config_optionN 兜底）
 *
 * @param array  $params  业务参数
 * @param string $key     ConfigOptions 中定义的 key
 * @param int    $index   配置项序号（1 开始）
 * @param string $default 默认值
 */
function mnbtdocker_GetOption($params, $key, $index, $default)
{
    $configoptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    $value = $configoptions[$key] ?? ($params['config_option' . $index] ?? '');
    $value = trim((string)$value);
    return $value !== '' ? $value : $default;
}

/**
 * 错误信息脱敏：屏蔽密钥/密码值与键值对中的敏感字段
 */
function mnbtdocker_MaskMsg($msg, $params = [])
{
    $msg = trim((string)$msg);
    if ($msg === '') {
        return '';
    }
    $secrets = [
        trim((string)($params['accesshash'] ?? '')),
        trim((string)($params['server_password'] ?? '')),
        trim((string)($params['password'] ?? '')),
    ];
    foreach ($secrets as $secret) {
        if ($secret !== '' && mb_strlen($secret) >= 4) {
            $msg = str_replace($secret, '***', $msg);
        }
    }
    return preg_replace(
        '/\b(mn_key|mn_keye|accesshash|password|password_encrypt|token|secret)\b\s*[:=]\s*[^\s,;&"\'}]+/i',
        '$1=***',
        $msg
    );
}
