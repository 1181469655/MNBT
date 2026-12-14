<?php

namespace MNBT\Modules\Updater\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Security\CurrentUser;

/**
 * 系统更新设置（R7：原 admin/api/update_setting.php 迁入模块控制器）
 *
 * 阶段 1 保留旧响应形状：保存走 json_exit / json_exit_error，检查与进度返回裸载荷，
 * SPA 侧仍按原有字段解析；统一包络在阶段 2 切换。
 * 更新引擎函数来自 MPHX/github_updater.php，按需惰性加载。
 */
final class UpdaterController
{
	private bool $engineLoaded = false;

	/** POST /v1/admin/update/config 保存仓库 / Token / 下载策略 */
	public function saveConfig(array $params, array $ctx): bool
	{
		$this->loadEngine();
		$request = $ctx['request'] ?? Request::current();

		$repo = trim((string)$request->input('repo', ''));
		if ($repo === '') {
			json_exit_error('请填写 GitHub 仓库，格式为 owner/repo');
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
			json_exit_error(is_array($res) ? (string)($res['error'] ?? '保存失败') : '保存失败');
		}

		$cfg = mnbt_updater_config();
		logjl(
			CurrentUser::username() ?? '',
			'系统更新',
			'GitHub ' . $cfg['repo'] . ' / Gitee ' . ($cfg['gitee_repo'] === '' ? '未设置' : $cfg['gitee_repo']) . '，策略 ' . $cfg['source_policy'],
			'保存成功',
			Db::instance()
		);
		json_exit('保存成功', [
			'qk' => 1,
			'repo' => $cfg['repo'],
			'gitee_repo' => $cfg['gitee_repo'],
			'has_token' => $cfg['github_token'] !== '' ? 1 : 0,
			'source_policy' => $cfg['source_policy'],
		]);
		return true;
	}

	/** GET /v1/admin/update/check 检查最新版本（force=1 跳过服务端缓存） */
	public function check(array $params, array $ctx): bool
	{
		$this->loadEngine();
		$request = $ctx['request'] ?? Request::current();
		// 纯数据载荷，前端直接取字段（与 egn=upcheck 的风格一致）
		$this->json(mnbt_updater_check(!empty($request->input('force')), 60));
		return true;
	}

	/** GET /v1/admin/update/progress 只读进度文件 */
	public function progress(array $params, array $ctx): bool
	{
		$this->loadEngine();
		$progress = mnbt_updater_progress_read();
		if (!is_array($progress)) {
			// 文件不存在说明当前没有更新在跑，也不启动流程
			$this->json(['ok' => 1, 'running' => 0, 'has' => 0]);
			return true;
		}
		// V1.87：ok 字段是进度文件的真实终态（null=进行中/1=成功/0=失败），不能被端点覆盖
		$progress['has'] = 1;
		$this->json($progress);
		return true;
	}

	/** GET /v1/admin/update/summary 仪表盘版本摘要（原 admin/api/bt.php 的 egn=mnbt） */
	public function version(array $params, array $ctx): bool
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
		$this->json([
			'cl' => $cl,
			'gx' => $gx,
			'vs' => mnbt_version(),
			'gg' => '',
			'newver' => (string)($content['latest'] ?? ''),
			'cver' => (string)($content['current'] ?? ''),
			'canupdate' => $content['can_update'] ?? 0,
		]);
		return true;
	}

	private function loadEngine(): void
	{
		if ($this->engineLoaded) {
			return;
		}
		require_once dirname(__DIR__, 4) . '/MPHX/github_updater.php';
		$this->engineLoaded = true;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
