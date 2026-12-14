<?php

namespace MNBT\Modules\Host\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Host\NodeApi;

/**
 * 开通主机（R7：原 admin/api/zj.php 的 addzj）
 *
 * 先在宝塔节点建站，成功后再落本地记录；本地插入失败时回滚删除宝塔站点，
 * 避免留下无主站点。响应统一为 MNBT\Http\Response 包络。
 */
final class HostProvisionController
{
	/** POST /v1/admin/hosts 开通主机 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$conf = $GLOBALS['conf'] ?? [];
		$conf = is_array($conf) ? $conf : [];
		$date = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));

		$btdh = (string)$request->input('btdh', '');
		$hostUser = (string)$request->input('user', '');
		$pass = (string)$request->input('pass', '');
		$datae = (string)$request->input('datae', '');
		if ($datae === '') {
			$datae = '0000-00-00';
		}
		$webdx = (string)json_encode(['max' => (string)$request->input('webkj', ''), 'dq' => 0]);
		$sqldx = (string)json_encode(['max' => (string)$request->input('sqlkj', ''), 'dq' => 0]);
		$flowratemax = (string)json_encode(['max' => (string)$request->input('ll', ''), 'dq' => 0, 'statistics' => false]);
		$ymbds = (string)$request->input('ymbds', '');
		$kg = (string)$request->input('kg', '');

		$node = Db::row('SELECT * FROM MN_bt WHERE btdh=? limit 1', [$btdh]);
		if (!is_array($node)) {
			return Response::fail(ErrorCode::NOT_FOUND, '错误！宝塔节点不存在！');
		}
		$api = NodeApi::fromRow($node);

		$last = Db::row('SELECT * FROM MN_zj WHERE 1 order by id desc limit 1');
		$id = (int)(is_array($last) ? ($last['id'] ?? 0) : 0) + 1;
		// 计算创建网站的名称（防止重复创建失败）
		$rqsj = md5($date . $hostUser);
		$btserw = 'mnbt.' . $id . mt_rand(1, 999) . substr($rqsj, mt_rand(4, 10), 3);

		// 获取节点默认 PHP 版本（优先节点设置，否则自动检测最新版本）
		$phpVersion = (string)($node['mrbts_php'] ?? '');
		if ($phpVersion === '' || $phpVersion === '00') {
			$phpList = $api->btapi_listphp();
			if (is_array($phpList)) {
				$versions = [];
				foreach ($phpList as $v) {
					if (($v['status'] ?? false) && ($v['version'] ?? '') !== '00') {
						$versions[] = (string)$v['version'];
					}
				}
				if (!empty($versions)) {
					usort($versions, static fn ($a, $b) => strcmp($b, $a));
					$phpVersion = $versions[0];
					Db::execute('UPDATE MN_bt SET mrbts_php=? WHERE btdh=? LIMIT 1', [$phpVersion, $btdh]);
				}
			}
		}
		if ($phpVersion === '' || $phpVersion === '00') {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '错误！无法获取该节点的 PHP 版本，请先在宝塔面板安装 PHP 或在节点管理中设置默认 PHP 版本');
		}

		// 目录设置
		$mrwww = ((string)($node['btos'] ?? '') === '1' ? (string)($conf['hxi'] ?? '') : (string)($conf['hxo'] ?? '')) . '/' . $btserw;
		if (mb_strlen($hostUser) < 6 || mb_strlen($pass) < 6) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '错误！账号和密码位数均不能小于6位！');
		}
		if (Db::row('SELECT id FROM MN_zj WHERE user=? limit 1', [$hostUser])) {
			return Response::fail(ErrorCode::CONFLICT, '错误！该账号已存在！请更换账号！');
		}

		// 开通网站；BT 面板的数据库/FTP 重复由 webkt 接口自行处理并返回错误
		$result = $api->webkt($hostUser, $pass, $btserw, '主机', 'true', 'true', $phpVersion, $mrwww);
		$siteId = $result['siteId'] ?? 0;
		if (empty($result['siteStatus'])) {
			mnbt_log($hostUser, '添加主机', '添加' . $hostUser . '宝塔创建失败', '添加失败：' . (string)($result['msg'] ?? '未知错误'), Db::instance());
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '网站创建失败！' . (string)($result['msg'] ?? ''));
		}

		$expireResult = $api->setdqsj($siteId, $datae);
		$status = (string)($expireResult['status'] ?? '');
		if ($status !== '1' && $status !== 'true') {
			mnbt_log($hostUser, '添加主机', '添加' . $hostUser . '到期设置失败', '添加失败', Db::instance());
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '添加失败');
		}

		// 按账号精确获取 FTP/数据库 ID（原为全表拉取，主机数多时会显著变慢）
		$ftpId = $api->sjid('ftps', $hostUser);
		$sqlId = $api->sjid('databases', $hostUser);
		mnbt_log($hostUser, '添加主机', '添加ID' . $id . '宝塔成功', '添加成功', Db::instance());

		// max(id)+1 在并发下可能重复导致插入失败，失败时重新取号重试几次
		$inserted = false;
		for ($try = 0; $try < 3; $try++) {
			$last = Db::row('SELECT id FROM MN_zj WHERE 1 order by id desc limit 1');
			$id = (int)(is_array($last) ? ($last['id'] ?? 0) : 0) + 1;
			$inserted = Db::execute(
				'INSERT INTO `MN_zj` (`id`, `ssbt`, `user`, `pass`, `sqluser`, `sqlpass`, `data`, `datae`, `qk`, `btid`, `sqldz`, `ftpid`, `ymbds`, `hxa`, `hxb`, `hxc`, `hxd`, `llmax`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
				[
					$id, $btdh, $hostUser, mnbt_secret_encrypt($pass), $hostUser, mnbt_secret_encrypt($pass),
					$date, $datae, $kg, $siteId, $btserw, $ftpId, $ymbds, $webdx, $sqldx, '2', $sqlId, $flowratemax,
				]
			);
			if ($inserted) {
				break;
			}
		}
		if (!$inserted) {
			// 宝塔站点已开通但本地数据库写入失败：回滚删除宝塔站点，避免留下无主站点
			$api->delsite($siteId, $btserw);
			mnbt_log($hostUser, '添加主机', '添加ID' . $id . '数据库失败', '添加失败', Db::instance());
			return Response::fail(ErrorCode::SERVER_ERROR, '添加失败');
		}

		$hostRow = Db::row('SELECT * FROM MN_zj WHERE id=? limit 1', [$id]);
		if (function_exists('mnbt_do_action')) {
			mnbt_do_action('host.created', is_array($hostRow) ? $hostRow : ['id' => $id, 'user' => $hostUser, 'ssbt' => $btdh, 'btid' => $siteId, 'sqldz' => $btserw], ['source' => 'admin']);
		}
		return Response::ok(null, '添加成功');
	}
}
