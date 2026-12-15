<?php

use app\common\model\HostModel;
use server\idcsmart_common\model\IdcsmartCommonProductConfigoptionModel;
use server\idcsmart_common\model\IdcsmartCommonServerHostLinkModel;
use server\idcsmart_common\model\IdcsmartCommonServerModel;

/**
 * 梦奈宝塔虚拟主机（MNBT）— idcsmart_common 服务器子模块
 *
 * 通过 MNBT 外部 API（api/api.php?gn=...）对接宝塔虚拟主机分销，
 * 开通即建站（站点 + FTP + 数据库），配额随商品配置选项落库。
 *
 * MNBT 接口动作：cfif(验证) / kt(开通) / zt(暂停) / jc(解除暂停) / tz(删除)
 *              xf(续费) / czmm(重置密码) / zjmode(配额) / start / stop / ztcx(状态)
 * 鉴权：mn_bh(节点代号) + mn_key(系统API密钥) + mn_keye(调用密钥 md5(ktmy.qmk)) + mn_vs>=15
 *
 * 服务器字段映射（MNBT 后台「宝塔列表」可查）：
 *   服务器IP       → MNBT 站点域名
 *   端口/SSL       → 站点端口 / 是否 HTTPS
 *   用户名         → 节点编号（MN_bt.btdh 宝塔开通代号，⚠️ 不是自增 id）
 *   密码           → 调用密钥 md5(ktmy.qmk)，节点 ktmy/qmk 添加时自动生成
 *   Access Hash    → 系统 API 密钥（MNBT 后台 系统设置→API密钥，需开启 API）
 *
 * 数据存储约定（复用框架表 module_idcsmart_common_server_host_link）：
 *   username  = MNBT 主机用户名（MN_zj.user，开通时生成）
 *   password  = FTP/面板密码（password_encrypt 加密，开通或重置后回写）
 *
 * 配额单位口径（以 MNBT 源码为准，勿改动）：
 *   webdx / websize → MN_zj.hxa.max  单位 MB
 *   sqldx / sqlsize → MN_zj.hxb.max  单位 MB
 *   sizemax / ll    → MN_zj.llmax.max 单位 GB（jk.php 用 max*1024^3 与字节数比较）
 *   用量回传：hxa/hxb.dq、web/sql_size_used 为 MB；llmax.dq、flow_used 为字节，须 ÷1024³ 还原为 GB
 *   本模块统一按上述口径收发；若商品配置项自带 GB/MB 单位，则按单位自动换算后再下发。
 *
 * 重要约束：
 *   1. link 记录由框架 after_order_create 钩子创建；getProvisionParams 以 link 表为主表，
 *      记录不存在时模块不会被调用，因此本模块所有生命周期函数只在关联存在时生效；
 *   2. 生命周期参数不含 server_username（节点代号），从服务器表兜底查询；
 *   3. MNBT 账号密码长度必须 >= 6 位，账号全局唯一；
 *   4. MNBT 开通为同步建站，无 creating/waiting 中间态。
 */

// ---------------------------------------------------------------------
// 元数据
// ---------------------------------------------------------------------
function mnbthost_MetaData()
{
    return [
        'DisplayName' => '梦奈宝塔虚拟主机',
        'APIVersion'  => '1.0',
        'HelpDoc'     => 'https://github.com/1181469655/MNBT',
        'version'     => '1.0.0',
    ];
}

// ---------------------------------------------------------------------
// 商品级配置项（开通配额）
// ---------------------------------------------------------------------
function mnbthost_ConfigOptions()
{
    return [
        [
            'type'        => 'text',
            'name'        => '网站空间(MB)',
            'placeholder' => '默认 500，单位 MB',
            'description' => 'MB',
            'default'     => '500',
            'key'         => 'webdx',
        ],
        [
            'type'        => 'text',
            'name'        => '数据库空间(MB)',
            'placeholder' => '默认 100，单位 MB',
            'description' => 'MB',
            'default'     => '100',
            'key'         => 'sqldx',
        ],
        [
            'type'        => 'text',
            'name'        => '月流量(GB)',
            'placeholder' => '0 表示不限，单位 GB',
            'description' => 'GB',
            'default'     => '0',
            'key'         => 'sizemax',
        ],
        [
            'type'        => 'text',
            'name'        => '域名绑定数',
            'placeholder' => '默认 1',
            'description' => '个',
            'default'     => '1',
            'key'         => 'ymbds',
        ],
        [
            'type'        => 'text',
            'name'        => '控制台地址',
            'placeholder' => '留空自动拼接 /user/login.php',
            'description' => '可选',
            'default'     => '',
            'key'         => 'console_url',
        ],
    ];
}

// ---------------------------------------------------------------------
// 测试连接
// ---------------------------------------------------------------------
function mnbthost_TestLink($params)
{
    list($api_url, $api_key, $node_id) = mnbthost_ResolveParams($params, true);

    $result['status'] = 200;
    if ($api_url === '') {
        $result['data']['server_status'] = 0;
        $result['data']['msg'] = '未配置服务器 IP/域名';
        return $result;
    }
    if ($api_key === '') {
        $result['data']['server_status'] = 0;
        $result['data']['msg'] = '未配置 Access Hash（MNBT 系统 API 密钥）';
        return $result;
    }
    if ($node_id === '') {
        $result['data']['server_status'] = 0;
        $result['data']['msg'] = '未配置用户名（MNBT 节点编号 btdh）';
        return $result;
    }

    // cfif 仅校验密钥与节点有效性，不校验主机归属，username 传占位值即可
    $r = mnbthost_ApiCall($params, 'cfif', ['username' => 'test'], 15);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        $result['data']['server_status'] = 1;
    } else {
        $result['data']['server_status'] = 0;
        $result['data']['msg'] = $r['msg'] ?? '连接失败';
    }
    return $result;
}

// ---------------------------------------------------------------------
// 开通（同步建站：站点 + FTP + 数据库）
// ---------------------------------------------------------------------
function mnbthost_CreateAccount($params)
{
    $hostid = (int)($params['hostid'] ?? 0);

    // 幂等：本地已有关联时先核实远端是否存在
    $linked = mnbthost_GetLinkedUsername($hostid);
    if ($linked !== '') {
        $remote = mnbthost_RemoteExists($params, $linked);
        if ($remote === true) {
            return ['status' => 'success', 'msg' => '主机已存在，无需重复创建'];
        }
        if ($remote === null) {
            // 网络/认证异常，不能贸然重复创建
            return ['status' => 'error', 'msg' => '查询 MNBT 主机状态失败，请稍后重试'];
        }
        // 本地有关联但远端不存在：清理关联后按新开通继续（自愈）
        mnbthost_ClearLink($hostid);
    }

    list($api_url, $api_key, $node_id) = mnbthost_ResolveParams($params);
    if ($api_url === '') {
        return ['status' => 'error', 'msg' => '未配置服务器 IP/域名，无法开通'];
    }
    if ($api_key === '') {
        return ['status' => 'error', 'msg' => '未配置 Access Hash（MNBT 系统 API 密钥），无法开通'];
    }
    if ($node_id === '') {
        return ['status' => 'error', 'msg' => '未配置用户名（MNBT 节点编号 btdh），无法开通'];
    }

    $username = mnbthost_GenUsername($params);
    if ($username === '') {
        return ['status' => 'error', 'msg' => '产品标识为空，无法生成主机账号'];
    }
    $password = mnbthost_GetPassword($params);

    $extra = [
        'username' => $username,
        'password' => $password,
        'dqtime'   => mnbthost_GetDueDate($params),
        // MNBT 口径：webdx/sqldx 为 MB，sizemax 为 GB（商品配置项若为其它单位会自动换算）
        'webdx'    => mnbthost_GetQuota($params, 'webdx', 1, '500', 'MB'),
        'sqldx'    => mnbthost_GetQuota($params, 'sqldx', 2, '100', 'MB'),
        'sizemax'  => mnbthost_GetQuota($params, 'sizemax', 3, '0', 'GB'),
        'ymbds'    => mnbthost_GetOption($params, 'ymbds', 4, '1'),
    ];

    $r = mnbthost_ApiCall($params, 'kt', $extra);
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        // MNBT 账号全局唯一：产品标识重复时用 hostid 兜底名重试一次，避免下单直接失败
        if (mnbthost_IsDuplicateMsg($r['msg'] ?? '')) {
            $fallback = 'mnbt' . str_pad((string)$hostid, 3, '0', STR_PAD_LEFT);
            if ($fallback !== $username) {
                $exists = mnbthost_RemoteExists($params, $fallback);
                if ($exists === true) {
                    // 上次开通已成功但本地关联丢失：直接接管，避免重复建站
                    mnbthost_SaveLink($hostid, $fallback, $password);
                    return [
                        'status'   => 'success',
                        'msg'      => '主机已存在，已恢复关联',
                        'username' => $fallback,
                        'password' => $password,
                    ];
                }
                if ($exists === false) {
                    $extra['username'] = $fallback;
                    $r = mnbthost_ApiCall($params, 'kt', $extra);
                    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
                        $username = $fallback;
                    }
                }
            }
        }
    }
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        return ['status' => 'error', 'msg' => $r['msg'] ?? '开通失败，请稍后重试'];
    }

    // 回写关联：username 作为后续所有操作的远端标识
    mnbthost_SaveLink($hostid, $username, $password);

    return [
        'status'   => 'success',
        'msg'      => '主机开通成功',
        'username' => $username,
        'password' => $password,
    ];
}

// ---------------------------------------------------------------------
// 暂停 / 解除暂停 / 删除
// ---------------------------------------------------------------------
function mnbthost_SuspendAccount($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }
    $r = mnbthost_ApiCall($params, 'zt');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '暂停成功'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '暂停失败，请稍后重试'];
}

function mnbthost_UnsuspendAccount($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }
    $r = mnbthost_ApiCall($params, 'jc');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '解除暂停成功'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '解除暂停失败，请稍后重试'];
}

function mnbthost_TerminateAccount($params)
{
    $hostid = (int)($params['hostid'] ?? 0);
    // 本地无关联时按幂等成功处理
    $linked = mnbthost_GetLinkedUsername($hostid);
    if ($linked === '') {
        return ['status' => 'success', 'msg' => '主机已删除'];
    }

    $r = mnbthost_ApiCall($params, 'tz');
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        // 远端已不存在：清理本地关联后按成功处理（幂等自愈）
        if (mnbthost_IsNotFoundMsg($r['msg'] ?? '')) {
            mnbthost_ClearLink($hostid);
            return ['status' => 'success', 'msg' => '主机已删除'];
        }
        return ['status' => 'error', 'msg' => $r['msg'] ?? '删除失败，请稍后重试'];
    }

    mnbthost_ClearLink($hostid);
    return ['status' => 'success', 'msg' => '删除成功'];
}

// ---------------------------------------------------------------------
// 续费 / 升降级
// ---------------------------------------------------------------------
function mnbthost_Renew($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        // 续费是付费动作，无关联必须报错，禁止静默假成功
        return ['status' => 'error', 'msg' => '未找到主机关联，无法续费，请先开通产品'];
    }

    $r = mnbthost_ApiCall($params, 'xf', ['setdate' => mnbthost_GetDueDate($params)]);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '续费成功'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '续费失败，请稍后重试'];
}

function mnbthost_ChangePackage($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }

    // MNBT zjmode 按传参覆盖对应配额（缺参不覆盖），为保持三项一致这里全量传
    // 口径：websize/sqlsize 为 MB，ll 为 GB
    // 默认值与开通保持一致（500/100/0），避免商品未配置该项时升降级把配额清零
    $extra = [
        'websize' => mnbthost_GetQuota($params, 'webdx', 1, '500', 'MB'),
        'sqlsize' => mnbthost_GetQuota($params, 'sqldx', 2, '100', 'MB'),
        'll'      => mnbthost_GetQuota($params, 'sizemax', 3, '0', 'GB'),
    ];

    $r = mnbthost_ApiCall($params, 'zjmode', $extra);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '套餐配置已更新'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '套餐更新失败，请稍后重试'];
}

// ---------------------------------------------------------------------
// 重置密码（FTP + 控制面板）
// ---------------------------------------------------------------------
function mnbthost_CrackPassword($params, $new_pass = '')
{
    // 新密码优先取框架第二参数，回退到 $params['password']
    if (empty($new_pass)) {
        $new_pass = (string)($params['password'] ?? '');
    }
    if ($new_pass === '') {
        return ['status' => 'error', 'msg' => '缺少新密码'];
    }
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }

    $r = mnbthost_ApiCall($params, 'czmm', ['password' => $new_pass]);
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        return ['status' => 'error', 'msg' => $r['msg'] ?? '重置密码失败，请稍后重试'];
    }

    // 回写新密码，保证前台展示与远端一致
    mnbthost_SaveLink((int)($params['hostid'] ?? 0), $linked, $new_pass);

    return ['status' => 'success', 'msg' => '密码重置成功'];
}

// ---------------------------------------------------------------------
// 站点启动 / 停止
// ---------------------------------------------------------------------
function mnbthost_On($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }
    $r = mnbthost_ApiCall($params, 'start');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '站点已启动'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '站点启动失败，请稍后重试'];
}

function mnbthost_Off($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }
    $r = mnbthost_ApiCall($params, 'stop');
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return ['status' => 'success', 'msg' => '站点已停止'];
    }
    return ['status' => 'error', 'msg' => $r['msg'] ?? '站点停止失败，请稍后重试'];
}

// ---------------------------------------------------------------------
// 状态查询 / 同步
// ---------------------------------------------------------------------
function mnbthost_Status($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
    if ($linked === '') {
        return ['status' => 'success', 'data' => ['status' => 'off', 'des' => '不存在']];
    }

    $r = mnbthost_ApiCall($params, 'ztcx', [], 15);
    if (!(($r['success'] ?? false) && ($r['code'] ?? 0) == 200)) {
        // 远端确认不存在时返回 off，其余查询失败一律 unknown，不阻塞主流程
        if (mnbthost_IsNotFoundMsg($r['msg'] ?? '')) {
            return ['status' => 'success', 'data' => ['status' => 'off', 'des' => '不存在']];
        }
        return ['status' => 'success', 'data' => ['status' => 'unknown', 'des' => '未知']];
    }

    $user = $r['data']['user'] ?? [];

    // 状态映射：qk=false → 暂停；到期 → 暂停；否则运行中
    $mapped = mnbthost_MapStatus($user);
    return ['status' => 'success', 'data' => $mapped];
}

function mnbthost_Sync($params)
{
    return mnbthost_Status($params);
}

// ---------------------------------------------------------------------
// 后台按钮显隐（未关联隐藏生命周期按钮，已关联隐藏开通按钮）
// ---------------------------------------------------------------------
function mnbthost_AdminButtonHide($params)
{
    $linked = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0)) !== '';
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
        'Sync',
        'CrackPassword',
        'ManagePanel',
    ];
}

// ---------------------------------------------------------------------
// 管理面板入口（后台按钮）
// ---------------------------------------------------------------------
function mnbthost_ManagePanel($params)
{
    list(, , , , $console_url) = mnbthost_ResolveParams($params);
    if ($console_url === '') {
        return ['status' => 'error', 'msg' => '未配置控制台地址'];
    }
    return ['status' => 'success', 'url' => $console_url];
}

// ---------------------------------------------------------------------
// 前台输出：主机信息（账号/密码/控制台/状态/配额）
// ---------------------------------------------------------------------
function mnbthost_ClientArea($params)
{
    // 未开通（无主机关联）时不显示自定义页
    if (mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return [];
    }
    return [
        'console' => ['name' => '主机信息', 'template' => 'templates/console.html'],
    ];
}

function mnbthost_ClientAreaOutput($params, $key)
{
    if ($key !== 'console') {
        return '';
    }
    $hostid = (int)($params['hostid'] ?? 0);
    $username = mnbthost_GetLinkedUsername($hostid);
    if ($username === '') {
        return '';
    }

    // 查询状态与配额用量（ztcx 读 MNBT 本地表，响应快）
    $status_text = '未知';
    $status_class = 'unknown';
    $quota = [];
    $r = mnbthost_ApiCall($params, 'ztcx', [], 15);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        $mapped = mnbthost_MapStatus($r['data']['user'] ?? []);
        $status_text = $mapped['des'];
        $status_class = $mapped['status'] === 'on' ? 'on' : ($mapped['status'] === 'suspend' ? 'suspend' : 'unknown');
        $quota = $r['data']['quota'] ?? [];
    }

    // 配额进度：max<=0 视为不限制
    // 口径（MNBT 源码）：web/sql 的 used/max 均为 MB；flow 的 max 已是 GB、used 为字节，需 ÷1024³ 换算为 GB
    $quota_view = [];
    $items = [
        ['key' => 'web',  'label' => '网站空间', 'max' => 'web_size_max', 'used' => 'web_size_used', 'unit' => 'MB', 'factor' => 1],
        ['key' => 'sql',  'label' => '数据库',   'max' => 'sql_size_max', 'used' => 'sql_size_used', 'unit' => 'MB', 'factor' => 1],
        ['key' => 'flow', 'label' => '月流量',   'max' => 'flow_max',     'used' => 'flow_used',     'unit' => 'GB', 'factor' => 1024 * 1024 * 1024],
    ];
    foreach ($items as $item) {
        $max  = (float)($quota[$item['max']] ?? 0);
        $used = (float)($quota[$item['used']] ?? 0);
        if ($item['factor'] > 1) {
            // 流量用量按字节回传，统一折算为 GB 后再与 GB 上限比较
            $used = $used / $item['factor'];
        }
        $pct = $max > 0 ? min(100, (int)round($used / $max * 100)) : 0;
        $quota_view[] = [
            'label'    => $item['label'],
            'used'     => mnbthost_FormatQuota($used),
            'max'      => mnbthost_FormatQuota($max),
            'unit'     => $item['unit'],
            'pct'      => $pct,
            'cls'      => $pct >= 90 ? 'danger' : ($pct >= 70 ? 'warn' : ''),
            'unlimit'  => $max <= 0,
        ];
    }

    list(, , , , $console_url) = mnbthost_ResolveParams($params);

    return [
        'template' => 'templates/console.html',
        'vars'     => [
            'username'     => htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
            'password'     => htmlspecialchars((string)($params['password'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'status_text'  => htmlspecialchars($status_text, ENT_QUOTES, 'UTF-8'),
            'status_class' => htmlspecialchars($status_class, ENT_QUOTES, 'UTF-8'),
            'console_url'  => htmlspecialchars($console_url, ENT_QUOTES, 'UTF-8'),
            'quota'        => $quota_view,
        ],
    ];
}

// ---------------------------------------------------------------------
// 后台产品页附加信息
// ---------------------------------------------------------------------
function mnbthost_AdminArea($params)
{
    $hostid = (int)($params['hostid'] ?? 0);
    $username = mnbthost_GetLinkedUsername($hostid);
    if ($username === '') {
        return ['MNBT 用户名' => '未开通', 'MNBT 密码' => '未生成'];
    }
    return [
        'MNBT 用户名' => htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
        'MNBT 密码'   => htmlspecialchars((string)($params['password'] ?? ''), ENT_QUOTES, 'UTF-8'),
    ];
}

// ---------------------------------------------------------------------
// 前台自定义按钮：打开主机控制台
// ---------------------------------------------------------------------
function mnbthost_ClientButton($params)
{
    // 未开通（无主机关联）时不显示自定义按钮
    if (mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return [];
    }
    return [
        'console' => [
            'place' => 'console',
            'name'  => '打开主机控制台',
            'desc'  => '跳转到 MNBT 用户控制台',
        ],
    ];
}

function mnbthost_AllowFunction()
{
    return [
        'client' => ['console'],
        'admin'  => [],
    ];
}

function mnbthost_console($params)
{
    if (mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0)) === '') {
        return ['status' => 'error', 'msg' => '未找到主机关联，请先开通产品'];
    }
    list(, , , , $console_url) = mnbthost_ResolveParams($params);
    if ($console_url === '') {
        return ['status' => 'error', 'msg' => '未配置控制台地址'];
    }
    return ['status' => 'success', 'msg' => '正在跳转到主机控制台', 'url' => $console_url];
}

// =====================================================================
// 内部辅助函数
// =====================================================================

/**
 * 解析连接参数
 * 服务器字段映射：server_ip → MNBT 域名；server_username → 节点代号 btdh；
 * server_password → 调用密钥 md5(ktmy.qmk)（框架已解密）；accesshash → 系统 API 密钥。
 * 生命周期参数不含 server_username，从服务器表兜底查询。
 *
 * @param array $params      业务参数
 * @param bool  $is_test     测试连接场景（参数含完整服务器字段）
 * @return array [api_url, api_key, node_id, call_key, console_url]
 */
/**
 * 读取服务器表配置（生命周期参数不含 server_username，按 serverid 重查兜底）
 * 测试连接路径参数本身即服务器记录，直接返回 $params。
 */
function mnbthost_GetServerConfig($params)
{
    $serverid = (int)($params['serverid'] ?? 0);
    if ($serverid > 0) {
        $server = (new IdcsmartCommonServerModel())->where('id', $serverid)->find();
        return $server ? $server->toArray() : [];
    }
    return $params;
}

function mnbthost_ResolveParams($params, $is_test = false)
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
        $api_url .= '/api/api.php';
    }

    $api_key  = trim((string)($params['accesshash'] ?? ''));
    $call_key = trim((string)($params['server_password'] ?? ''));

    // 节点代号：测试连接参数含 server_username；生命周期参数不含，查服务器表兜底
    $node_id = trim((string)($params['server_username'] ?? ''));
    if ($node_id === '') {
        $server = mnbthost_GetServerConfig($params);
        if (!empty($server['username'])) {
            $node_id = trim((string)$server['username']);
        }
    }

    // 控制台地址：优先商品配置，留空按服务器地址拼接默认路径
    $configoptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    $console_url = trim((string)($configoptions['console_url'] ?? ''));
    if ($console_url === '') {
        $console_url = trim((string)($params['config_option5'] ?? ''));
    }
    if ($console_url === '' && $host !== '') {
        $console_url = $scheme . '://' . $host;
        if ($port !== '' && $port != '80' && $port != '443') {
            $console_url .= ':' . $port;
        }
        $console_url .= '/user/login.php';
    }

    return [$api_url, $api_key, $node_id, $call_key, $console_url];
}

/**
 * 调用 MNBT 虚拟主机 API
 *
 * @param array  $params  业务参数
 * @param string $gn      动作（cfif/kt/zt/jc/tz/xf/czmm/zjmode/start/stop/ztcx）
 * @param array  $extra   额外 POST 字段（业务参数）
 * @param int    $timeout 请求总超时（秒）
 * @return array MNBT 响应（success/code/msg/data）或本地错误结构
 */
function mnbthost_ApiCall($params, $gn, $extra = [], $timeout = 30)
{
    list($api_url, $api_key, $node_id, $call_key) = mnbthost_ResolveParams($params);

    if ($api_url === '') {
        return ['success' => false, 'code' => 0, 'msg' => '未配置服务器 IP/域名'];
    }
    if ($api_key === '') {
        return ['success' => false, 'code' => 0, 'msg' => '未配置 Access Hash（MNBT 系统 API 密钥）'];
    }
    if ($node_id === '') {
        return ['success' => false, 'code' => 0, 'msg' => '未配置用户名（MNBT 节点编号 btdh）'];
    }
    // 调用密钥为空时默认 md5('')，适配节点未设置 ktmy/qmk 的场景
    if ($call_key === '') {
        $call_key = md5('');
    }

    // 主机用户名：extra 显式传入优先（开通/测试连接），否则取本地关联
    $username = (string)($extra['username'] ?? '');
    if ($username === '') {
        $username = mnbthost_GetLinkedUsername((int)($params['hostid'] ?? 0));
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
    $r = mnbthost_CurlExec($target, $post, $timeout);
    if ($r['errno'] !== 0 && $is_https) {
        // TLS 协议/密码套件不匹配时固定 TLS1.2 重试一次
        $r = mnbthost_CurlExec($target, $post, $timeout, defined('CURL_SSLVERSION_TLSv1_2') ? CURL_SSLVERSION_TLSv1_2 : 6);
    }

    if ($r['errno'] === 0) {
        $decoded = json_decode($r['resp'], true);
        if (is_array($decoded)) {
            if (isset($decoded['msg']) && is_string($decoded['msg'])) {
                $decoded['msg'] = mnbthost_MaskMsg($decoded['msg'], $params);
            }
            return $decoded;
        }
        return ['success' => false, 'code' => 0, 'msg' => 'MNBT 接口返回异常，请稍后重试'];
    }

    // HTTPS 握手仍失败：用 HTTP 做诊断性探测，命中则给出明确配置指引
    $errno = $r['errno'];
    if ($is_https && in_array($errno, [35, 58, 60, 64, 66, 77])) {
        $r = mnbthost_CurlExec('http://' . substr($api_url, 8) . '?gn=' . urlencode($gn), $post, $timeout);
        if ($r['errno'] === 0 && is_array(json_decode($r['resp'], true))) {
            return ['success' => false, 'code' => 0, 'msg' => 'MNBT 站点不支持 HTTPS（HTTP 连通正常），请在服务器接口关闭 SSL 选项后重试'];
        }
    }

    return ['success' => false, 'code' => 0, 'msg' => mnbthost_CurlErrMsg($errno)];
}

/**
 * 执行单次 cURL 请求（跳过证书校验，允许自签 SSL 证书）
 * @return array ['errno' => int, 'resp' => string]
 */
function mnbthost_CurlExec($url, $post, $timeout, $sslversion = null)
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
function mnbthost_CurlErrMsg($errno)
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
 * 将 ztcx 返回的 user 字段映射为框架状态
 * 状态约定：qk=false → 暂停；到期 → 暂停；否则运行中
 * @return array ['status' => on|suspend, 'des' => 描述]
 */
function mnbthost_MapStatus($user)
{
    $qk    = (string)($user['qk'] ?? 'true');
    $datae = (string)($user['datae'] ?? '0000-00-00');

    if ($qk === 'false') {
        return ['status' => 'suspend', 'des' => '已暂停'];
    }
    if ($datae !== '0000-00-00' && $datae !== '0' && strtotime($datae) !== false && strtotime($datae) < time()) {
        return ['status' => 'suspend', 'des' => '已到期'];
    }
    return ['status' => 'on', 'des' => '运行中'];
}

/**
 * 判断错误信息是否为“主机不存在”类业务提示（幂等删除/状态判定用）
 */
function mnbthost_IsNotFoundMsg($msg)
{
    $msg = (string)$msg;
    if ($msg === '') {
        return false;
    }
    $keywords = ['不存在主机', '不存在主机用户名', '主机不存在', '不存在该主机'];
    foreach ($keywords as $keyword) {
        if (mb_strpos($msg, $keyword) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * 判断错误信息是否为“账号/主机已存在”类业务提示（开通重试兜底用）
 */
function mnbthost_IsDuplicateMsg($msg)
{
    $msg = (string)$msg;
    if ($msg === '') {
        return false;
    }
    $keywords = ['该账号已存在', '账号已存在', '该主机已经存在', '主机已存在'];
    foreach ($keywords as $keyword) {
        if (mb_strpos($msg, $keyword) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * 查询远端主机是否存在
 * @return bool true 存在 / false 不存在 / null 查询失败（网络/认证异常）
 */
function mnbthost_RemoteExists($params, $username)
{
    $r = mnbthost_ApiCall($params, 'ztcx', ['username' => $username], 15);
    if (($r['success'] ?? false) && ($r['code'] ?? 0) == 200) {
        return true;
    }
    if (mnbthost_IsNotFoundMsg($r['msg'] ?? '')) {
        return false;
    }
    return null;
}

/**
 * 读取本地已保存的主机关联（MNBT 用户名），未保存时返回空字符串。
 * 仅此函数作为远端标识来源；产品标识兜底只允许用于开通时生成新账号。
 */
function mnbthost_GetLinkedUsername($hostid)
{
    $hostid = (int)$hostid;
    if ($hostid <= 0) {
        return '';
    }
    $link = (new IdcsmartCommonServerHostLinkModel())->where('host_id', $hostid)->find();
    return $link ? trim((string)$link['username']) : '';
}

/**
 * 保存主机关联与密码（username=MNBT 用户名，password=加密密码）
 * link 记录由框架 after_order_create 钩子创建，且模块被调用的前提是记录存在，故这里只做更新。
 */
function mnbthost_SaveLink($hostid, $username, $password)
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
 * 清理主机关联（保留记录、置空字段，保证删除后 Status 返回“不存在”）
 */
function mnbthost_ClearLink($hostid)
{
    (new IdcsmartCommonServerHostLinkModel())->where('host_id', (int)$hostid)
        ->update(['username' => '', 'vserverid' => 0, 'password' => '']);
}

/**
 * 生成开通用户名：优先取产品标识（host.name），过滤非法字符；
 * 不足 6 位时用 mnbt+hostid 补齐（MNBT 要求账号 >= 6 位且全局唯一）。
 */
function mnbthost_GenUsername($params)
{
    $host = (new HostModel())->find((int)($params['hostid'] ?? 0));
    $name = trim((string)($host['name'] ?? ''));
    // 仅保留字母数字，避免特殊字符影响 FTP/站点创建
    $name = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($name));
    if ($name !== '' && strlen($name) >= 6) {
        return $name;
    }
    $hostid = (int)($params['hostid'] ?? 0);
    return 'mnbt' . str_pad((string)$hostid, 3, '0', STR_PAD_LEFT);
}

/**
 * 获取开通/重置用的密码，系统未下发时自动生成（MNBT 要求 >= 6 位）
 */
function mnbthost_GetPassword($params)
{
    $password = trim((string)($params['password'] ?? ''));
    // MNBT 开通接口强制校验账号与密码均不少于 6 位（api.php: mb_strlen < 6 直接拒绝）
    if ($password === '' || mb_strlen($password) < 6) {
        $password = mnbthost_GenPassword(12);
    }
    return $password;
}

/**
 * 生成字母数字混合密码
 */
function mnbthost_GenPassword($length = 12)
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
function mnbthost_GetDueDate($params)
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
 * @param array  $params 业务参数
 * @param string $key    ConfigOptions 中定义的 key
 * @param int    $index  配置项序号（1 开始）
 * @param string $default 默认值
 */
function mnbthost_GetOption($params, $key, $index, $default)
{
    $configoptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    $value = $configoptions[$key] ?? ($params['config_option' . $index] ?? '');
    $value = trim((string)$value);
    return $value !== '' ? $value : $default;
}

/**
 * 读取配额并按 MNBT 口径换算
 *
 * 商品配置项可能以 GB/MB 等不同单位售卖，这里读取配置项单位后统一换算：
 *   $targetUnit = MB → 输出 MB（用于 webdx/sqldx/websize/sqlsize）
 *   $targetUnit = GB → 输出 GB（用于 sizemax/ll）
 * 未配置单位或走模块默认 config_optionN 时，按模块声明口径处理（存储 MB、流量 GB）。
 *
 * @param array  $params     业务参数
 * @param string $key        ConfigOptions 中定义的 key
 * @param int    $index      配置项序号（1 开始）
 * @param string $default    缺省值（已按目标单位）
 * @param string $targetUnit 目标单位：MB|GB
 * @return string 可直接下发的数值
 */
function mnbthost_GetQuota($params, $key, $index, $default, $targetUnit)
{
    $configoptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    $value = $configoptions[$key] ?? ($params['config_option' . $index] ?? '');
    $value = trim((string)$value);
    if ($value === '') {
        // 缺省值本身即目标单位，不做换算，避免默认值被重复放大/缩小
        return mnbthost_FormatQuota($default);
    }
    $unit = mnbthost_OptionUnit($params, $key);
    $converted = $targetUnit === 'GB'
        ? mnbthost_QuotaToGb($value, $unit)
        : mnbthost_QuotaToMb($value, $unit);
    return mnbthost_FormatQuota($converted);
}

/**
 * 读取商品配置项的单位（option_param 对应模块 key）。
 * 商品未使用配置项（走 config_optionN）时返回空字符串，由调用方按模块默认口径处理。
 */
function mnbthost_OptionUnit($params, $key)
{
    static $cache = [];
    $productId = (int)($params['product_id'] ?? 0);
    if ($productId <= 0) {
        return '';
    }
    if (!isset($cache[$productId])) {
        $cache[$productId] = [];
        try {
            $rows = (new IdcsmartCommonProductConfigoptionModel())
                ->where('product_id', $productId)
                ->whereIn('option_param', ['webdx', 'sqldx', 'sizemax'])
                ->field('option_param,unit')
                ->select()
                ->toArray();
            foreach ($rows as $row) {
                $param = (string)($row['option_param'] ?? '');
                if ($param !== '') {
                    $cache[$productId][$param] = (string)($row['unit'] ?? '');
                }
            }
        } catch (\Exception $e) {
            // 表结构异常时按模块默认口径处理，不影响开通
            $cache[$productId] = [];
        }
    }
    return $cache[$productId][$key] ?? '';
}

/**
 * 单位归一化：GB/G、MB/M、TB/T、KB/K → 标准单位，其它/空 → 空字符串
 * 兼容「GB/月」「G/月」等带后缀写法（仅保留英文字母后识别）
 */
function mnbthost_NormalizeUnit($unit)
{
    $unit = strtoupper(trim((string)$unit));
    // 去掉「/月」、空格、括号等非字母字符，避免 G/月、GB/月 无法识别
    $unit = preg_replace('/[^A-Z]/', '', $unit);
    if ($unit === 'T' || $unit === 'TB') {
        return 'TB';
    }
    if ($unit === 'G' || $unit === 'GB') {
        return 'GB';
    }
    if ($unit === 'M' || $unit === 'MB') {
        return 'MB';
    }
    if ($unit === 'K' || $unit === 'KB') {
        return 'KB';
    }
    return '';
}

/**
 * 任意单位 → MB（用于 MNBT hxa/hxb.max）
 */
function mnbthost_QuotaToMb($value, $unit)
{
    $value = (float)$value;
    switch (mnbthost_NormalizeUnit($unit)) {
        case 'TB':
            return $value * 1024 * 1024;
        case 'GB':
            return $value * 1024;
        case 'KB':
            return $value / 1024;
        default:
            return $value;
    }
}

/**
 * 任意单位 → GB（用于 MNBT llmax.max）
 */
function mnbthost_QuotaToGb($value, $unit)
{
    $value = (float)$value;
    switch (mnbthost_NormalizeUnit($unit)) {
        case 'TB':
            return $value * 1024;
        case 'MB':
            return $value / 1024;
        case 'KB':
            return $value / 1024 / 1024;
        default:
            return $value;
    }
}

/**
 * 配额数值格式化：整数不带小数，最多两位小数
 */
function mnbthost_FormatQuota($value)
{
    $value = round((float)$value, 2);
    return floor($value) == $value ? (string)(int)$value : number_format($value, 2, '.', '');
}

/**
 * 错误信息脱敏：屏蔽密钥/密码值与键值对中的敏感字段
 */
function mnbthost_MaskMsg($msg, $params = [])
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
