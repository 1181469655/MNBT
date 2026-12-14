<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Security\CurrentUser;

/**
 * Docker 套餐管理（R7：原 admin/api/docker.php 的 docker_plan_* 与 docker_options）
 *
 * 响应统一为 MNBT\Http\Response 包络：列表 data 为 {count, data}，选项 data 为 {nodes, plans}。
 */
final class DockerPlanController
{
	/** GET /v1/admin/docker/plans 套餐列表 */
	public function index(array $params, array $ctx): Response
	{
		$rows = Db::all('SELECT * FROM MN_docker_plan ORDER BY id DESC');
		return Response::ok(['count' => count($rows), 'data' => $rows]);
	}

	/** POST /v1/admin/docker/plans 添加套餐 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$name = trim((string)$request->input('name', ''));
		if ($name === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '套餐名不能为空');
		}
		$ok = Db::execute(
			'INSERT INTO MN_docker_plan (name,jc,cpu_max,mem_max,disk_max,proxy_max,jg,qk,date) VALUES (?,?,?,?,?,?,?,?,?)',
			[
				$name,
				trim((string)$request->input('jc', '')),
				(string)$request->input('cpu_max', '1'),
				(string)$request->input('mem_max', '512'),
				(string)$request->input('disk_max', '0'),
				(string)$request->input('proxy_max', '0'),
				(string)$request->input('jg', '0'),
				(string)$request->input('qk', 'true'),
				(string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')),
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '添加失败');
		}
		mnbt_log($this->adminName(), 'Docker套餐', '添加套餐 ' . $name, '添加成功', Db::instance());
		return Response::ok(null, '添加成功');
	}

	/** PUT /v1/admin/docker/plans/{id} 编辑套餐 */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$ok = Db::execute(
			'UPDATE MN_docker_plan SET name=?,jc=?,cpu_max=?,mem_max=?,disk_max=?,proxy_max=?,jg=?,qk=? WHERE id=?',
			[
				trim((string)$request->input('name', '')),
				trim((string)$request->input('jc', '')),
				(string)$request->input('cpu_max', '1'),
				(string)$request->input('mem_max', '512'),
				(string)$request->input('disk_max', '0'),
				(string)$request->input('proxy_max', '0'),
				(string)$request->input('jg', '0'),
				(string)$request->input('qk', 'true'),
				$id,
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '编辑失败');
		}
		mnbt_log($this->adminName(), 'Docker套餐', '编辑套餐 ID' . $id, '编辑成功', Db::instance());
		return Response::ok(null, '编辑成功');
	}

	/** DELETE /v1/admin/docker/plans/{id} 删除套餐（有用户占用时拒绝） */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		if (Db::row('SELECT id FROM MN_docker_user WHERE plan_id=? limit 1', [$id])) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该套餐下存在用户，无法删除');
		}
		if (!Db::execute('DELETE FROM MN_docker_plan WHERE id=? limit 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		mnbt_log($this->adminName(), 'Docker套餐', '删除套餐 ID' . $id, '删除成功', Db::instance());
		return Response::ok(null, '删除成功');
	}

	/** GET /v1/admin/docker/options 下拉数据（节点 / 在售套餐，密钥字段不回传） */
	public function options(array $params, array $ctx): Response
	{
		return Response::ok([
			'nodes' => Db::all('SELECT id,name,btip,btdk,ptl,qk FROM MN_docker_node ORDER BY id'),
			'plans' => Db::all("SELECT id,name,cpu_max,mem_max,disk_max,proxy_max,jg,qk FROM MN_docker_plan WHERE qk='true' ORDER BY id"),
		]);
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}
}
