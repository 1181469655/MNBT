<?php

namespace MNBT\Modules\Host\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Host\NodeApi;

/**
 * 主机配置修改（R7：原 admin/api/zj.php 的 zjxgjl）
 *
 * 先把到期时间推到宝塔（setdqsj），成功后才同步 FTP/数据库密码、暂停状态与配额，
 * 任一步失败都只返回旧文案，不落本地库。
 */
final class HostConfigController
{
	/** PUT /v1/admin/hosts/{id} 修改主机 */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (string)($params['id'] ?? '');
		$hostUser = (string)$request->input('user', '');
		$pass = (string)$request->input('pass', '');
		$sqlUser = (string)$request->input('sqluser', '');
		$sqlPass = (string)$request->input('sqlpass', '');
		$datae = (string)$request->input('datar', '');
		$webKj = (string)$request->input('webkj', '');
		$sqlKj = (string)$request->input('sqlkj', '');
		$flowLimit = (string)$request->input('llmax', '');
		$kg = (string)$request->input('kg', '');
		$ymbds = (string)$request->input('ymbds', '');
		$date = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));

		$host = Db::row('SELECT * FROM MN_zj WHERE id=? limit 1', [$id]);
		if (!is_array($host)) {
			return Response::fail(ErrorCode::NOT_FOUND, '修改失败');
		}
		// 密码密文解不开时编辑表单回填为空，而这里的空密码会同时推到宝塔节点并覆盖库内原密文，
		// 两边一起永久失去密码；这种情况必须先恢复密钥或人工重设密码。
		if (($pass === '' && mnbt_secret_is_unreadable((string)($host['pass'] ?? '')))
			|| ($sqlPass === '' && mnbt_secret_is_unreadable((string)($host['sqlpass'] ?? '')))
		) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该主机的密码无法解密：config.php 缺少当初的加密密钥 $mnbt_secret_key。请恢复原 config.php 或手动重新设置密码后再保存，否则会把空密码写进宝塔和数据库。');
		}

		$node = Db::row('SELECT * FROM MN_bt WHERE btdh=? limit 1', [(string)($host['ssbt'] ?? '')]);
		$api = NodeApi::fromRow(is_array($node) ? $node : null);
		if (!is_numeric($ymbds)) {
			$ymbds = '0';
		}

		$expireResult = $api->setdqsj($host['btid'] ?? 0, $datae);
		$status = (string)($expireResult['status'] ?? '');
		if ($status !== '1' && $status !== 'true') {
			return Response::fail(ErrorCode::UPSTREAM_ERROR, '修改失败');
		}

		$ftpStatus = $kg === 'true' ? '1' : '0';
		$api->setftpzt($host['ftpid'] ?? 0, $hostUser, $ftpStatus);
		$api->setmysqlpass($host['hxd'] ?? 0, $sqlUser, $sqlPass);
		$api->setftppass($host['ftpid'] ?? 0, $hostUser, $pass);

		if ($kg !== (string)($host['qk'] ?? '')) {
			$pause = $kg === 'true';
			$api->siteqt($host['btid'] ?? 0, $host['sqldz'] ?? '', $pause);
			$api->setftpzt($host['ftpid'] ?? 0, $host['user'] ?? '', $pause ? '1' : '0');
			if (function_exists('mnbt_do_action')) {
				mnbt_do_action($pause ? 'host.unpaused' : 'host.paused', $host, ['source' => 'admin']);
			}
		}
		if ($kg === 'true' && strtotime($date) - strtotime($datae) < 0 && $datae !== '0000-00-00') {
			$api->siteqt($host['btid'] ?? 0, $host['sqldz'] ?? '', true);
			$api->setftpzt($host['ftpid'] ?? 0, $host['user'] ?? '', '1');
		}

		$flow = json_decode((string)($host['llmax'] ?? ''), true);
		$flow = is_array($flow) ? $flow : [];
		$flow['max'] = $flowLimit;

		$webQuota = json_decode((string)($host['hxa'] ?? ''), true);
		$webQuota = is_array($webQuota) ? $webQuota : [];
		$webQuota['max'] = $webKj;

		$sqlQuota = json_decode((string)($host['hxb'] ?? ''), true);
		$sqlQuota = is_array($sqlQuota) ? $sqlQuota : [];
		$sqlQuota['max'] = $sqlKj;

		mnbt_log($hostUser, '修改主机', '修改ID' . $id . '配置', '修改成功', Db::instance());
		if ((string)($host['datae'] ?? '') !== $datae) {
			mnbt_log($hostUser, '主机续费', 'ID' . $id . '到期' . (string)($host['datae'] ?? '') . '=>' . $datae, '修改成功', Db::instance());
		}

		$ok = Db::execute(
			'update `MN_zj` set `datae` =?, `ymbds` =?, `hxa` =?, `hxb` =?, `sqlpass` =?, `pass` =?, `qk` =?, `llmax` =? where `id`=?',
			[
				$datae, $ymbds, (string)json_encode($webQuota), (string)json_encode($sqlQuota),
				mnbt_secret_encrypt($sqlPass), mnbt_secret_encrypt($pass), $kg, (string)json_encode($flow), $id,
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
		}
		if (function_exists('mnbt_do_action') && (string)($host['datae'] ?? '') !== $datae) {
			$hostRow = Db::row('SELECT * FROM MN_zj WHERE id=? limit 1', [$id]);
			mnbt_do_action('host.renewed', is_array($hostRow) ? $hostRow : array_merge($host, ['datae' => $datae]), [
				'source' => 'admin',
				'old_date' => $host['datae'] ?? '',
				'new_date' => $datae,
			]);
		}
		return Response::ok(null, '修改成功');
	}
}
