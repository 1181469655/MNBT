<?php

namespace MNBT\Modules\BtNode\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Security\CurrentUser;

/**
 * 宝塔节点管理（R7：原 admin/api/bt.php 迁入模块控制器）
 *
 * 阶段 1 保留旧响应形状：列表为裸 {total, rows}，详情为 {"code":"1", ...} 字符串，
 * 其余走 json_exit。数据库错误不再回显。PHP 版本相关动作见 BtPhpController。
 */
final class BtNodeController
{
	/** POST /v1/admin/bt-nodes 添加节点 */
	public function store(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$ip = (string)$request->input('ip', '');
		$dk = (string)$request->input('dk', '');
		$key = (string)$request->input('key', '');
		$bh = trim((string)$request->input('bh', ''));
		$btos = (string)$request->input('btos', '');
		$urlla = (string)$request->input('urlla', '');
		$ftpdz = (string)$request->input('ftpdz', '');
		$xieyi = (string)$request->input('xieyi', '');
		$kg = (string)$request->input('kg', '');

		// 宝塔编号(btdh)是节点寻址标识：PHP 版本管理、主机(MN_zj.ssbt)关联等都按它查询，
		// 空编号或重复编号会导致节点解析错乱，必须强制唯一
		if ($bh === '') {
			json_exit('宝塔编号不能为空！PHP版本管理等功能依赖编号定位宝塔');
		}
		if (Db::row('SELECT id FROM MN_bt WHERE btdh=? LIMIT 1', [$bh])) {
			json_exit('宝塔编号已存在，请更换一个编号');
		}

		$last = Db::row('SELECT * FROM MN_bt WHERE 1 order by id desc limit 1');
		$id = (int)(is_array($last) ? ($last['id'] ?? 0) : 0) + 1;
		$date = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$dati = 'ikj' . $date . mt_rand(100, 10000) . mt_rand(10, 99999) . 'sql';
		$kiterw = mt_rand(1, 100);
		$ktmy = md5($dati);
		$qmk = md5((string)$kiterw);

		logjl($this->adminName(), '添加宝塔', '添加了一个编号为' . $bh . '的宝塔', '添加成功', Db::instance());
		$ok = Db::execute(
			'INSERT INTO `MN_bt` (`id`, `btip`, `btdk`, `btmy`, `date`, `ktmy`, `qmk`, `btdh`, `qk`, `btos`, `als`, `ptl`, `ftpdz`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
			[
				$id, $ip, $dk, mnbt_secret_encrypt($key), $date,
				mnbt_secret_encrypt($ktmy), mnbt_secret_encrypt($qmk),
				$bh, $kg, $btos, $urlla, $xieyi, $ftpdz,
			]
		);
		if (!$ok) {
			json_exit('添加失败');
		}
		// 添加成功后自动检测并设置默认 PHP 版本（非阻塞）
		if (is_file(SYSTEM_ROOT . 'bt_php.function.php')) {
			require_once SYSTEM_ROOT . 'bt_php.function.php';
			mnbt_node_auto_detect_php($bh);
		}
		json_exit('添加成功');
		return true;
	}

	/** DELETE /v1/admin/bt-nodes/{id} 删除节点及其名下主机 */
	public function destroy(array $params, array $ctx): bool
	{
		$id = (string)($params['id'] ?? '');
		logjl($this->adminName(), '删除宝塔', '删除了ID为' . $id . '的宝塔', '删除成功', Db::instance());
		$cert = Db::row('SELECT * FROM MN_bt WHERE id=? limit 1', [$id]);
		$ssbt = is_array($cert) ? (string)($cert['btdh'] ?? '') : '';
		if (!Db::execute('DELETE FROM MN_bt WHERE id=? limit 1', [$id])) {
			json_exit('删除失败');
		}
		foreach (Db::all('SELECT * FROM MN_zj WHERE ssbt=? order by id desc limit 9999', [$ssbt]) as $row) {
			Db::execute('DELETE FROM MN_zj WHERE id=? limit 1', [(string)($row['id'] ?? '')]);
		}
		json_exit('删除成功');
		return true;
	}

	/** GET /v1/admin/bt-nodes/{id} 详情（编辑表单回填，含解密后的接口密钥） */
	public function show(array $params, array $ctx): bool
	{
		$id = (string)($params['id'] ?? '');
		$cert = Db::row('SELECT * FROM MN_bt WHERE id=? limit 1', [$id]);
		$cert = is_array($cert) ? $cert : [];
		// 旧接口是手拼字符串，字段与类型保持完全一致
		$this->json([
			'code' => '1',
			'ip' => (string)($cert['btip'] ?? ''),
			'dk' => (string)($cert['btdk'] ?? ''),
			'my' => mnbt_secret_decrypt((string)($cert['btmy'] ?? '')),
			'kg' => (string)($cert['qk'] ?? ''),
			'btos' => (string)($cert['btos'] ?? ''),
		]);
		return true;
	}

	/** PUT /v1/admin/bt-nodes/{id} 修改节点 */
	public function update(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (string)($params['id'] ?? '');
		$key = (string)$request->input('key', '');
		// 密钥解密失败时编辑表单回填为空，直接保存会把空字符串写进 btmy 覆盖掉原密文（永久失去节点密钥）。
		// 提交为空且库里现存的是解不开的 enc1: 密文时，保留原密文不动。
		$stored = Db::row('SELECT btmy FROM MN_bt WHERE id=? limit 1', [$id]);
		$btmy = mnbt_secret_keep_unreadable($key, is_array($stored) ? (string)($stored['btmy'] ?? '') : '');
		logjl($this->adminName(), '修改宝塔', '对ID为' . $id . '的宝塔进行了修改', '修改成功', Db::instance());
		$ok = Db::execute(
			'update `MN_bt` set `btip` =?,`btdk` =?,`btmy` =?,`qk` =?,`btos` =?,`als` =?,`ptl` =?,`ftpdz` =? where `id`=?',
			[
				(string)$request->input('ip', ''),
				(string)$request->input('dk', ''),
				$btmy,
				(string)$request->input('kg', ''),
				(string)$request->input('btos', ''),
				(string)$request->input('urlla', ''),
				(string)$request->input('xieyi', ''),
				(string)$request->input('ftpdz', ''),
				$id,
			]
		);
		json_exit($ok ? '修改成功' : '修改失败');
		return true;
	}

	/** GET /v1/admin/bt-nodes 节点列表（分页、排序、密钥解密） */
	public function index(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$sorting = strtoupper((string)$request->input('sortOrder', '')) === 'DESC' ? 'DESC' : 'ASC';
		$paixu = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$request->input('sort', 'id'));
		if ($paixu === '') {
			$paixu = 'id';
		}
		$pagesize = (int)$request->input('limit', 20);
		if ($pagesize <= 0) {
			$pagesize = 20;
		}
		$pageu = max(0, ((int)$request->input('page', 1) - 1) * $pagesize);

		$total = (int)Db::column('SELECT count(*) from MN_bt WHERE 1');
		$rows = Db::all('SELECT * FROM MN_bt order by ' . $paixu . ' ' . $sorting . ' LIMIT ' . $pageu . ',' . $pagesize);
		// 调用密钥 dymy = md5(ktmy.qmk)；sec_unreadable=1 表示库里是解不开的 enc1: 密文，
		// 此时密钥/调用密钥一律留空，由前端显式提示"密钥不可用"
		foreach ($rows as &$row) {
			$unreadable = mnbt_secret_is_unreadable((string)($row['btmy'] ?? ''))
				|| mnbt_secret_is_unreadable((string)($row['ktmy'] ?? ''))
				|| mnbt_secret_is_unreadable((string)($row['qmk'] ?? ''));
			$row['sec_unreadable'] = $unreadable ? 1 : 0;
			$row['btmy'] = mnbt_secret_decrypt((string)($row['btmy'] ?? ''));
			$row['ktmy'] = mnbt_secret_decrypt((string)($row['ktmy'] ?? ''));
			$row['qmk'] = mnbt_secret_decrypt((string)($row['qmk'] ?? ''));
			$row['dymy'] = $unreadable ? '' : md5($row['ktmy'] . $row['qmk']);
		}
		unset($row);
		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** GET /v1/admin/bt-nodes/{id}/status 连通性自检 */
	public function status(array $params, array $ctx): bool
	{
		$btid = (int)($params['id'] ?? 0);
		$cert = Db::row('SELECT * FROM MN_bt WHERE id=? limit 1', [$btid]);
		if (!is_array($cert)) {
			$this->json(['qk' => 0, 'code' => '宝塔不存在', 'titco' => 'text-danger']);
			return true;
		}
		// 密钥解不开时请求一定会被宝塔判成"密钥校验失败"，先说清楚是本机密钥丢了，别去查白名单
		if (mnbt_secret_is_unreadable((string)($cert['btmy'] ?? ''))) {
			$this->json([
				'qk' => 0,
				'code' => '宝塔接口密钥无法解密：config.php 里缺少（或已换掉）当初的加密密钥 $mnbt_secret_key。请从备份恢复原 config.php，或在宝塔列表重新录入该节点的接口密钥；这与宝塔 API 白名单无关。',
				'titco' => 'text-danger',
			]);
			return true;
		}

		require_once SYSTEM_ROOT . 'bt_api.php';
		$protocol = ($cert['ptl'] ?? '') === 'true' ? 'https' : 'http';
		$api = new \bt_api($protocol . '://' . ($cert['btip'] ?? '') . ':' . ($cert['btdk'] ?? ''), (string)$cert['btmy']);
		// 宝塔在 API 未开启、调用 IP 未加白名单时返回 status=false，统一引导用户检查白名单
		$ipHint = '请登录宝塔面板，进入 面板设置 → API接口，确认接口已开启并将本系统服务器IP加入白名单后重试';
		try {
			$result = $api->btapi_version();
			if (is_array($result) && isset($result['status']) && ($result['status'] === false || $result['status'] === 0 || $result['status'] === '0')) {
				$msg = (string)($result['msg'] ?? '面板返回错误');
				$this->json(['qk' => 0, 'code' => '拉取宝塔版本失败：' . $msg . '。' . $ipHint, 'titco' => 'text-danger']);
				return true;
			}
			if (is_array($result)) {
				$version = '';
				foreach (['version', 'panel_version', 'btversion'] as $vk) {
					if (!empty($result[$vk]) && is_scalar($result[$vk])) {
						$version = (string)$result[$vk];
						break;
					}
				}
				$this->json([
					'qk' => 1,
					'code' => '通信正常' . ($version !== '' ? '，宝塔版本 ' . $version : ''),
					'version' => $version,
					'titco' => 'text-success',
				]);
				return true;
			}
			// 非数组响应：多为宝塔返回了非 JSON 内容（如安全入口拦截页）
			$raw = is_string($result) ? $result : (string)json_encode($result, JSON_UNESCAPED_UNICODE);
			$detail = ($raw !== '' && $raw !== 'null') ? '：' . mb_substr($raw, 0, 120) : '';
			$this->json(['qk' => 0, 'code' => '无法拉取宝塔版本' . $detail . '。' . $ipHint, 'titco' => 'text-danger']);
		} catch (\Throwable $e) {
			$this->json(['qk' => 0, 'code' => '连接失败：' . $e->getMessage() . '。' . $ipHint, 'titco' => 'text-danger']);
		}
		return true;
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
