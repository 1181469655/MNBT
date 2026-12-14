<?php

namespace MNBT\Modules\Ops\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Support\SiteConfig;

/**
 * 系统修复（R7：原 admin/api/repair.php 的 egn=xtxf）
 *
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2），修复语义保持不变：
 *  - xx=[1] 重新对齐节点下的站点/FTP/数据库 ID
 *  - xx=[3] 清理历史遗留文件
 *  - xe 与 config.php 中 $mn_conf 的 xf.gne 匹配时清掉一次性修复标记
 */
final class RepairController
{
	/** POST /v1/admin/repair 执行修复 */
	public function run(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$raw = $request->input('xx');
		$actions = is_string($raw) ? json_decode($raw, true) : $raw;
		if (!is_array($actions)) {
			$actions = [];
		}
		foreach ($actions as $action) {
			if ((string)$action === '1') {
				$this->repairNodeIds();
			} elseif ((string)$action === '3') {
				$this->removeLegacyFiles();
			}
		}

		// 程序配置文件修改：xe 是旧版一次性修复标记，命中后把 xf.qk 归零
		$mnConf = SiteConfig::all();
		$xe = (string)$request->input('xe', '');
		if (isset($mnConf['xf']['gne']) && $xe === (string)$mnConf['xf']['gne']) {
			$mnConf['xf']['qk'] = 0;
			$err = null;
			if (!SiteConfig::save($mnConf, $err)) {
				return Response::fail(ErrorCode::SERVER_ERROR, '保存修复标记失败：' . ($err ?? '未知错误'));
			}
		}

		return Response::ok(null, '修复完成');
	}

	/** 按宝塔实际站点/FTP/数据库名重写主机记录里的 ID 字段 */
	private function repairNodeIds(): void
	{
		foreach (Db::all("SELECT * FROM MN_bt where `qk`<>'false'") as $node) {
			$api = $this->nodeApi($node);

			foreach ($this->dataRows($api->sjlist('sites')) as $row) {
				Db::execute(
					'update `MN_zj` set `btid` =? where `sqldz`=? and `ssbt`=?',
					[(string)$row['id'], (string)$row['name'], (string)$node['btdh']]
				);
			}
			foreach ($this->dataRows($api->sjlist('ftps')) as $row) {
				Db::execute(
					'update `MN_zj` set `ftpid` =? where `user`=? and `ssbt`=?',
					[(string)$row['id'], (string)$row['name'], (string)$node['btdh']]
				);
			}
			foreach ($this->dataRows($api->sjlist('databases')) as $row) {
				Db::execute(
					'update `MN_zj` set `hxd` =? where `user`=? and `ssbt`=?',
					[(string)$row['id'], (string)$row['name'], (string)$node['btdh']]
				);
			}
		}
	}

	/** 站点名/FTP 名/库名来自宝塔接口，缺字段的条目直接跳过 */
	private function dataRows(mixed $result): array
	{
		$rows = (is_array($result) && isset($result['data']) && is_array($result['data'])) ? $result['data'] : [];
		$out = [];
		foreach ($rows as $row) {
			if (is_array($row) && isset($row['id'], $row['name'])) {
				$out[] = $row;
			}
		}
		return $out;
	}

	private function nodeApi(array $node): object
	{
		require_once dirname(__DIR__, 4) . '/src/Support/BtApi.php';
		$protocol = ($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_api(
			$protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? ''),
			(string)($node['btmy'] ?? '')
		);
	}

	/** 清理旧版本遗留文件（旧实现在后台目录下按相对路径删除） */
	private function removeLegacyFiles(): void
	{
		$adminDir = ROOT . 'admin/';
		if (!is_file(ROOT . 'user/cs.php') && !is_file(ROOT . 'user/mysql/qadmin.php')) {
			return;
		}
		@unlink(ROOT . 'user/cs.php');
		@unlink(ROOT . 'user/mysql/qadmin.php');
		@rmdir(ROOT . 'user/mysql');
		@unlink(ROOT . 'xy.php');
		@unlink($adminDir . 'log.php');
	}
}
