<?php

namespace MNBT\Modules\User\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Program\ProgramPackage;
use MNBT\Modules\Provisioning\Support\DeployStepResolver;
use MNBT\Modules\Provisioning\Support\FormBuilder;
use MNBT\Modules\User\NodeContext;

/**
 * 用户端一键部署（R7：原 user/api/deploy.php 的 yjbs / yjbsform）
 *
 * 表单字段名由程序包的安装配置（MN_bs.inp）决定，仍按旧口径从请求里逐个取值；
 * 部署步骤（MN_bs.pz）保留历史配置键，由 DeployStepResolver 白名单解析。
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class AppDeployController
{
	/** GET /v1/user/apps/deploy/form 部署前校验并返回安装表单配置 */
	public function form(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$program = $this->loadProgram((string)$request->input('id', '0'), '无法部署已经下架从程序！');
		$this->checkQuota($program, '您的配置未达到要求');
		if ($this->notPurchased($program)) {
			NodeContext::message('您未购买该程序！');
		}
		return Response::ok(['form' => $program['inp'] ?? ''], '获取成功！');
	}

	/** POST /v1/user/apps/deploy 执行一键部署（清空站点目录后上传、解压、执行后续步骤） */
	public function deploy(array $params, array $ctx): Response
	{
		// 远程操作之间有固定等待，整体耗时较长
		@set_time_limit(600);
		$request = $ctx['request'] ?? Request::current();
		$id = (string)$request->input('id', '0');
		$program = $this->loadProgram($id);
		$this->checkQuota($program, '您的配置未达到要求！');
		$host = (array)(NodeContext::host() ?? []);
		if ($this->notPurchased($program)) {
			NodeContext::message('您未购买该程序');
		}

		$api = NodeContext::api();
		$osPrefix = NodeContext::osPrefix();
		$sitePath = $osPrefix . (string)($host['sqldz'] ?? '');
		$site = (string)($host['sqldz'] ?? '');

		// 安装表单：$cxform 的 cz 才是真正提交的字段名
		$cxform = json_decode((string)($program['inp'] ?? ''), true) ?: [];
		$submitted = [];
		foreach ($cxform as $key => $field) {
			$cz = (string)($field['cz'] ?? '');
			if ($cz !== '') {
				$submitted[$key][$cz] = $request->input($cz);
			}
		}
		$userform = FormBuilder::validate((string)($program['inp'] ?? ''), $submitted);
		if (($userform['code'] ?? '') == '0') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, (string)($userform['msg'] ?? '安装表单校验失败'));
		}

		// 清空站点目录（保留 .user.ini，防跨站配置不能删）
		$source = ProgramPackage::resolvePath((string)($program['cxwz'] ?? ''));
		$listing = $api->GetLogshqwjlo($sitePath);
		$names = [];
		foreach (($listing['DIR'] ?? []) as $line) {
			$names[] = explode(';', (string)$line)[0];
		}
		foreach (($listing['FILES'] ?? []) as $line) {
			$name = explode(';', (string)$line)[0];
			if ($name !== '.user.ini') {
				$names[] = $name;
			}
		}
		$api->xzdelwj('/', (string)json_encode($names), [(string)($host['btid'] ?? ''), $sitePath]);
		sleep(3);

		$fileName = basename($source);
		$api->zswjsc(['tmp_name' => $source, 'type' => 'application/zip', 'name' => $fileName], $sitePath);
		sleep(3);
		$api->GetLogsjywj($sitePath . '/' . $fileName, $sitePath, 'UTF-8', '');
		sleep(3);
		$api->delwj($sitePath . '/' . $fileName);
		$api->setyxml([(string)($host['btid'] ?? ''), '/', $sitePath]);
		$api->setwjt(['', '/www/server/panel/vhost/rewrite/' . $site . '.conf']);

		// 后续步骤由程序包配置驱动：gettj 只取数据不下发，其余按配置键调用宝塔接口
		$steps = json_decode((string)($program['pz'] ?? ''), true) ?: [];
		$index = 1;
		foreach ($steps as $step) {
			$func = (string)($step['cz'] ?? '');
			if ($func === '') {
				continue;
			}
			// 配置模板文件路径：兼容旧 DB 行（../filecx/... 或旧绝对路径）与新根相对路径
			if (isset($step['nr']) && is_string($step['nr']) && $step['nr'] !== '') {
				$step['nr'] = ProgramPackage::resolvePath($step['nr']);
			}
			$handler = DeployStepResolver::resolve($func);
			if ($handler === null) {
				return Response::fail(
					ErrorCode::UPSTREAM_ERROR,
					'部署失败：第' . $index . '步出错，错误提示：未知的部署步骤'
				);
			}
			$args = $handler($step, $host, $osPrefix, $userform);
			if ($func !== 'gettj') {
				$result = $api->$func($args) ?: [];
				if (empty($result['status'])) {
					return Response::fail(
						ErrorCode::UPSTREAM_ERROR,
						'部署失败：第' . $index . '步出错，错误提示：' . ($result['msg'] ?? '未知错误')
					);
				}
			}
			$index++;
			sleep(1);
		}

		// 记录已购买用户，避免重复付费校验
		$buyers = json_decode((string)($program['tj'] ?? ''), true) ?: [];
		if (!in_array((string)($host['user'] ?? ''), $buyers, true)) {
			$buyers[] = (string)($host['user'] ?? '');
		}
		Db::execute('update `MN_bs` set `tj` =? where `id`=?', [json_encode($buyers, 256), $id]);

		$message = ($program['alet'] ?? null) !== null
			? FormBuilder::replacePlaceholders((string)$program['alet'], $userform, $host)
			: '程序部署成功！';
		return Response::ok(null, $message);
	}

	/** 读取在售程序行；下架/不存在时按旧文案拒绝 */
	private function loadProgram(string $id, string $message = '禁止部署已经下架的程序'): array
	{
		$row = Db::row('SELECT * FROM MN_bs WHERE id=? limit 1', [$id]);
		if (!is_array($row) || !in_array((string)($row['qk'] ?? ''), ['true', '1', 'TRUE', 'True'], true)) {
			NodeContext::message($message);
		}
		return $row;
	}

	/** 付费程序校验：未购买且价格非 0 时拒绝 */
	private function notPurchased(array $program): bool
	{
		$host = (array)(NodeContext::host() ?? []);
		$buyers = json_decode((string)($program['tj'] ?? ''), true) ?: [];
		return !in_array((string)($host['user'] ?? ''), $buyers, true)
			&& ($program['jg'] ?? 0) != 0;
	}

	/** 程序包要求的空间配置不得高于主机配额 */
	private function checkQuota(array $program, string $message): void
	{
		$need = json_decode((string)($program['sxpz'] ?? ''), true) ?: [0, 0];
		$host = (array)(NodeContext::host() ?? []);
		$web = json_decode((string)($host['hxa'] ?? ''), true) ?: [];
		$sql = json_decode((string)($host['hxb'] ?? ''), true) ?: [];
		if ((float)($need[0] ?? 0) > (float)($web['max'] ?? 0) || (float)($need[1] ?? 0) > (float)($sql['max'] ?? 0)) {
			NodeContext::message($message);
		}
	}
}
