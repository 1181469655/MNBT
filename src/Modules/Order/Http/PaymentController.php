<?php

namespace MNBT\Modules\Order\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Http\ScopeGateway;
use MNBT\Security\CurrentUser;

/**
 * 用户端支付发起（R7：原 user/pay.php）
 *
 * 一键部署程序购买：创建 MN_dd 订单后交给支付插件分发，成功时直接输出插件返回的
 * 支付 HTML（表单/跳转脚本），失败沿用旧的 alert 脚本，故仍是 HTML 响应。
 */
final class PaymentController
{
	/** POST /v1/user/pay 发起支付 */
	public function store(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		// 支付方式 type 格式为 {plugin}__{method}，如 epay__alipay
		$type = (string)$request->input('type', '');
		if ($type === '' || !function_exists('mnbt_pay_parse_type') || !mnbt_pay_parse_type($type)) {
			return $this->alert('请选择有效的支付方式');
		}
		$payLx = (string)$request->input('pay_lx', '');
		if ($payLx !== 'yjbs') {
			// ymgm（域名购买）已迁移至 domain_shop 插件，由 /domain/buy 路由处理
			echo '404 NOT！';
			return true;
		}
		$programId = (string)$request->input('id', '');
		$program = Db::row('SELECT * FROM MN_bs WHERE `id` = ? limit 1', [$programId]);
		if (!is_array($program)) {
			echo '404 NOT！';
			return true;
		}
		if (!$program['qk']) {
			return $this->alert('该程序已下架！');
		}
		$buyers = json_decode((string)($program['tj'] ?? ''), true) ?: [];
		$host = (array)(CurrentUser::host() ?? []);
		if (in_array((string)($host['user'] ?? ''), $buyers, true)) {
			return $this->alert('您已购买该程序！');
		}
		$outTradeNo = date('YmdHis') . mt_rand(100, 999);
		$now = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		// 订单号沿用旧口径：最新订单 id + 1（MN_dd.id 无自增）
		$last = Db::row('SELECT * FROM MN_dd WHERE 1 order by id desc limit 1');
		$orderId = ((int)($last['id'] ?? 0)) + 1;
		$cs = json_encode(['user' => (string)($host['user'] ?? ''), 'gmid' => $programId], 256);
		Db::execute(
			'INSERT INTO `MN_dd` (`id`, `cs`, `date`, `zffs`, `je`, `ddh`, `lx`, `qk`, `ip`) VALUES (?,?,?,?,?,?,?,?,?)',
			[$orderId, $cs, $now, $type, $program['jg'], $outTradeNo, 'yjbs', 'false', $request->ip()]
		);

		$orderContext = [
			'out_trade_no' => $outTradeNo,
			'name' => 'MNBT订单支付支付',
			'money' => $program['jg'],
			'type' => $type,
			// 回调基址走 R21 的基址访问器：经 index.php?_r= 进入时不会落在 /user 子目录
			'siteurl' => ScopeGateway::siteUrl(),
			'pay_lx' => $payLx,
		];
		$html = mnbt_pay_dispatch_gateway($type, $orderContext);
		if ($html === false) {
			return $this->alert('支付方式不可用，请检查支付插件是否已启用');
		}
		echo $html;
		return true;
	}

	/** 旧页面的失败响应：alert 后回退上一页 */
	private function alert(string $message): bool
	{
		if (!headers_sent()) {
			header('Content-Type: text/html; charset=UTF-8');
		}
		echo "<script language='javascript'>alert('" . addslashes($message) . "');history.go(-1);</script>";
		return true;
	}
}
