<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Docker\DockerNodeApi;
use MNBT\Security\CurrentUser;

/**
 * Docker 节点管理（R7：原 admin/api/docker.php 的 docker_node_*）
 *
 * 响应统一为 MNBT\Http\Response 包络：data 内保留旧字段布局
 * （列表为 {count, data}，配置/容器为 {data}）。数据库错误不再回显。
 */
final class DockerNodeController
{
	/** GET /v1/admin/docker/nodes 节点列表（密钥解密供编辑回填） */
	public function index(array $params, array $ctx): Response
	{
		$rows = Db::all('SELECT * FROM MN_docker_node ORDER BY id DESC');
		foreach ($rows as &$row) {
			// sec_unreadable=1：库里是解不开的 enc1: 密文（config.php 缺原密钥），前端据此提示不可用
			$row['sec_unreadable'] = (
				mnbt_secret_is_unreadable((string)($row['btmy'] ?? ''))
				|| mnbt_secret_is_unreadable((string)($row['ktmy'] ?? ''))
				|| mnbt_secret_is_unreadable((string)($row['qmk'] ?? ''))
			) ? 1 : 0;
			$row['btmy'] = mnbt_secret_decrypt((string)($row['btmy'] ?? ''));
			$row['ktmy'] = mnbt_secret_decrypt((string)($row['ktmy'] ?? ''));
			$row['qmk'] = mnbt_secret_decrypt((string)($row['qmk'] ?? ''));
		}
		unset($row);
		return Response::ok(['count' => count($rows), 'data' => $rows]);
	}

	/** POST /v1/admin/docker/nodes 添加节点 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$name = trim((string)$request->input('name', ''));
		$btip = trim((string)$request->input('btip', ''));
		$btdk = trim((string)$request->input('btdk', '8888'));
		$ptl = (string)$request->input('ptl', 'false');
		$btmy = (string)$request->input('btmy', '');
		$ktmy = (string)$request->input('ktmy', '');
		$qmk = (string)$request->input('qmk', '');
		$qk = (string)$request->input('qk', 'true');
		if ($name === '' || $btip === '' || $btmy === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '节点名、面板地址、接口密钥不能为空');
		}
		$ok = Db::execute(
			'INSERT INTO MN_docker_node (name,btip,btdk,ptl,btmy,ktmy,qmk,qk,date) VALUES (?,?,?,?,?,?,?,?,?)',
			[
				$name, $btip, $btdk, $ptl,
				mnbt_secret_encrypt($btmy), mnbt_secret_encrypt($ktmy), mnbt_secret_encrypt($qmk),
				$qk, (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')),
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '添加失败');
		}
		mnbt_log($this->adminName(), 'Docker节点', '添加节点 ' . $name, '添加成功', Db::instance());
		return Response::ok(null, '添加成功');
	}

	/** PUT /v1/admin/docker/nodes/{id} 编辑节点 */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$stored = Db::row('SELECT btmy,ktmy,qmk FROM MN_docker_node WHERE id=? limit 1', [$id]);
		if (!is_array($stored)) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		// 密钥解密失败时表单回填为空，直接保存会把空字符串覆盖掉原密文，解不开的原值保持不动
		$btmy = mnbt_secret_keep_unreadable((string)$request->input('btmy', ''), (string)($stored['btmy'] ?? ''));
		$ktmy = mnbt_secret_keep_unreadable((string)$request->input('ktmy', ''), (string)($stored['ktmy'] ?? ''));
		$qmk = mnbt_secret_keep_unreadable((string)$request->input('qmk', ''), (string)($stored['qmk'] ?? ''));
		$name = trim((string)$request->input('name', ''));
		$btip = trim((string)$request->input('btip', ''));
		if ($name === '' || $btip === '' || $btmy === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '节点名、面板地址、接口密钥不能为空');
		}
		$ok = Db::execute(
			'UPDATE MN_docker_node SET name=?,btip=?,btdk=?,ptl=?,btmy=?,ktmy=?,qmk=?,qk=? WHERE id=?',
			[
				$name, $btip,
				trim((string)$request->input('btdk', '8888')),
				(string)$request->input('ptl', 'false'),
				$btmy, $ktmy, $qmk,
				(string)$request->input('qk', 'true'),
				$id,
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '编辑失败');
		}
		mnbt_log($this->adminName(), 'Docker节点', '编辑节点 ID' . $id, '编辑成功', Db::instance());
		return Response::ok(null, '编辑成功');
	}

	/** DELETE /v1/admin/docker/nodes/{id} 删除节点（有用户占用时拒绝） */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		if (Db::row('SELECT id FROM MN_docker_user WHERE ssbt=? limit 1', [$id])) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该节点下存在用户，无法删除');
		}
		if (!Db::execute('DELETE FROM MN_docker_node WHERE id=? limit 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		mnbt_log($this->adminName(), 'Docker节点', '删除节点 ID' . $id, '删除成功', Db::instance());
		return Response::ok(null, '删除成功');
	}

	/** GET /v1/admin/docker/nodes/{id}/config 节点 Docker 配置（检测安装状态） */
	public function config(array $params, array $ctx): Response
	{
		[$api, $node] = DockerNodeApi::byId((int)($params['id'] ?? 0));
		if ($api === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		// 密钥解不开时节点一定会回"密钥校验失败"，先说清原因，别让人去查 API 白名单
		if (mnbt_secret_is_unreadable((string)($node['btmy'] ?? ''))) {
			return Response::fail(
				ErrorCode::SERVER_ERROR,
				'节点接口密钥无法解密：config.php 里缺少（或已换掉）当初的加密密钥 $mnbt_secret_key。请恢复原 config.php 或重新录入该节点的接口密钥，这与宝塔 API 白名单无关。'
			);
		}
		return Response::ok(['data' => $api->get_config()]);
	}

	/** GET /v1/admin/docker/nodes/{id}/containers 节点容器列表 */
	public function containers(array $params, array $ctx): Response
	{
		[$api] = DockerNodeApi::byId((int)($params['id'] ?? 0));
		if ($api === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		return Response::ok(['data' => $api->container_list()]);
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}
}
