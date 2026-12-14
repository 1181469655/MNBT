<?php

namespace MNBT\Modules\Docker\Http;

use MNBT\Http\ErrorCode;
use MNBT\Http\Response;
use MNBT\Modules\Docker\Console\ConsoleContext;

/**
 * Docker 控制台只读资源（R7：原 docker/ajax.php 的 image_list / volume_list / compose_list）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class ConsoleResourceController
{
	private ConsoleContext $context;

	public function __construct()
	{
		$this->context = new ConsoleContext();
	}

	/** GET /v1/docker/images 镜像列表 */
	public function images(array $params, array $ctx): Response
	{
		$bt = $this->bt();
		if ($bt === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		return Response::ok(['data' => $bt->image_list()]);
	}

	/** GET /v1/docker/volumes 存储卷列表 */
	public function volumes(array $params, array $ctx): Response
	{
		$bt = $this->bt();
		if ($bt === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		return Response::ok(['data' => $bt->volume_list()]);
	}

	/** GET /v1/docker/compose Compose 模板 + 项目 */
	public function compose(array $params, array $ctx): Response
	{
		$bt = $this->bt();
		if ($bt === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '所属节点不存在，请联系管理员');
		}
		return Response::ok(['templates' => $bt->template_list(), 'projects' => $bt->project_list()]);
	}

	/** 当前用户所属节点的 Docker API（未登录/无节点已由 requireUser 处理） */
	private function bt(): ?object
	{
		$me = $this->context->requireUser();
		[$bt] = $this->context->userNode($me);
		return $bt;
	}
}
