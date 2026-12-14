<?php

namespace MNBT\Modules\Updater\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Security\CurrentUser;

/**
 * 系统更新设置（R7：原 admin/api/update_setting.php 迁入模块控制器）
 *
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2）：检查结果、进度、版本摘要作为 data 返回，
 * SPA 侧统一从 res.data 读取业务载荷。更新引擎函数来自 src/Support/Updater.php，按需惰性加载。
 */
final class UpdaterController
{
	private bool $engineLoaded = false;

	/** POST /v1/admin/update/config 保存仓库 / Token / 下载策略 */
	public function saveConfig(array $params, array $ctx): Response
	{
		$this->loadEngine();
		$request = $ctx['request'] ?? Request::current();

		$repo = trim((string)$request->input('repo', ''));
		if ($repo === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请填写 GitHub 仓库，格式为 owner/repo');
		}

		// Gitee 仓库允许留空（= 只走 GitHub）；格式校验交给 save_config
		$giteeRepo = trim((string)$request->input('gitee_repo', ''));

		// Token 留空表示保持原值，勾选清除才写空；任何场合都不回显明文
		$token = null;
		if (!empty($request->input('clear_token'))) {
			$token = '';
		} else {
			$tokenInput = trim((string)$request->input('github_token', ''));
			if ($tokenInput !== '') {
				$token = $tokenInput;
			}
		}

		// 下载策略：前端提交才改，否则保持原值
		$policyInput = $request->input('source_policy');
		$policy = ($policyInput !== null && $policyInput !== '') ? (string)$policyInput : null;

		$res = mnbt_updater_save_config($repo, $giteeRepo, $token, $policy);
		if (!is_array($res) || empty($res['ok'])) {
			return Response::fail(
				ErrorCode::BUSINESS_REJECTED,
				is_array($res) ? (string)($res['error'] ?? '保存失败') : '保存失败'
			);
		}

		$cfg = mnbt_updater_config();
		logjl(
			CurrentUser::username() ?? '',
			'系统更新',
			'GitHub ' . $cfg['repo'] . ' / Gitee ' . ($cfg['gitee_repo'] === '' ? '未设置' : $cfg['gitee_repo']) . '，策略 ' . $cfg['source_policy'],
			'保存成功',
			Db::instance()
		);
		return Response::ok([
			'repo' => $cfg['repo'],
			'gitee_repo' => $cfg['gitee_repo'],
			'has_token' => $cfg['github_token'] !== '' ? 1 : 0,
			'source_policy' => $cfg['source_policy'],
		], '保存成功');
	}

	/** GET /v1/admin/update/check 检查最新版本（force=1 跳过服务端缓存） */
	public function check(array $params, array $ctx): Response
	{
		$this->loadEngine();
		$request = $ctx['request'] ?? Request::current();
		// 原始检查结果整体作为 data，前端仍直接取 ok/can_update/latest 等字段
		return Response::ok(mnbt_updater_check(!empty($request->input('force')), 60));
	}

	/** GET /v1/admin/update/progress 只读进度文件 */
	public function progress(array $params, array $ctx): Response
	{
		$this->loadEngine();
		$progress = mnbt_updater_progress_read();
		if (!is_array($progress)) {
			// 文件不存在说明当前没有更新在跑，也不启动流程
			return Response::ok(['ok' => 1, 'running' => 0, 'has' => 0]);
		}
		// V1.87：ok 字段是进度文件的真实终态（null=进行中/1=成功/0=失败），不能被端点覆盖
		$progress['has'] = 1;
		return Response::ok($progress);
	}

	/** GET /v1/admin/update/summary 仪表盘版本摘要（原 admin/api/bt.php 的 egn=mnbt） */
	public function version(array $params, array $ctx): Response
	{
		$this->loadEngine();
		// 只走 GitHub/Gitee Release 检查更新，不再回连自建服务器
		$content = mnbt_updater_check();
		if (($content['ok'] ?? 0) != 1) {
			$cl = 'mdi-cloud-off';
			$gx = '暂时无法检查更新：' . (string)($content['error'] ?? '');
		} elseif (($content['can_update'] ?? 0) == 1) {
			$cl = 'mdi-arrow-up-bold-circle';
			$gx = '已经有新版本推出！请前往系统管理->系统更新处进行更新';
		} else {
			$cl = 'mdi-bookmark-check';
			$gx = '您使用的已是最新版本！';
		}
		return Response::ok([
			'cl' => $cl,
			'gx' => $gx,
			'vs' => mnbt_version(),
			'gg' => '',
			'newver' => (string)($content['latest'] ?? ''),
			'cver' => (string)($content['current'] ?? ''),
			'canupdate' => $content['can_update'] ?? 0,
		]);
	}

	private function loadEngine(): void
	{
		if ($this->engineLoaded) {
			return;
		}
		require_once dirname(__DIR__, 4) . '/src/Support/Updater.php';
		$this->engineLoaded = true;
	}
}
