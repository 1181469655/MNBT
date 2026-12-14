<?php

namespace MNBT\Modules\Settings\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Settings\PaymentMethods;
use MNBT\Modules\Settings\PanelLogo;
use MNBT\Security\CurrentUser;

/**
 * 系统设置（R7：原 admin/api/setting.php 迁入模块控制器）
 *
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2）；鉴权与 CSRF 由路由层统一处理。
 * 数据库错误不再回显给前端，只保留操作结果文案。
 */
final class SettingsController
{
	/** POST /v1/admin/settings/site 网站设置：gg / qq / yzm / zjyx */
	public function saveSite(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$copy = (string)$request->input('gg', '');
		$sitename = (string)$request->input('qq', '');
		$kfqq = (string)$request->input('yzm', '');
		$zjyx = (string)$request->input('zjyx', '');

		logjl($this->adminName(), '网站设置', '对网站的设置进行了修改', '修改成功', Db::instance());
		$ok = Db::execute(
			'update `MN_config` set `gg` =?,`qqh` =?,`yzm` =?,`zjyxbd`=? where `id`=?',
			[$copy, $sitename, $kfqq, $zjyx, $this->siteId()]
		);
		return $ok ? Response::ok(null, '修改成功') : Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
	}

	/** POST /v1/admin/settings/api API 设置：apikey / apiqk / linux / windows / api_compat */
	public function saveApi(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$ok = Db::execute(
			'update `MN_config` set `api` =?, `apiqk` =?, `hxi` =?, `hxo` =? where `id`=?',
			[
				(string)$request->input('apikey', ''),
				(string)$request->input('apiqk', ''),
				(string)$request->input('linux', ''),
				(string)$request->input('windows', ''),
				$this->siteId(),
			]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
		}
		// 协议模式随保存一并提交；未携带该字段的旧页面不改列，避免把兼容模式误切回严格模式
		if ($request->input('api_compat') !== null) {
			$apicompat = ((string)$request->input('api_compat') === '1') ? '1' : '0';
			if (!Db::execute('update `MN_config` set `api_compat` =? where `id`=?', [$apicompat, $this->siteId()])) {
				return Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
			}
			logjl($this->adminName(), 'API设置', '对外API协议模式切换为' . ($apicompat === '1' ? '兼容1.81' : '新版1.83+'), '修改成功', Db::instance());
		}
		logjl($this->adminName(), 'API设置', '对网站的API设置进行了修改', '修改成功', Db::instance());
		return Response::ok(null, '修改成功');
	}

	/** POST /v1/admin/settings/panel 控制面板设置：name / yzm / kg / bq + Logo 上传 + TLS 开关 */
	public function savePanel(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$name = (string)$request->input('name', '');
		// 上传体积超过 PHP post_max_size 时入参会整体为空，缺此校验会把面板名称洗成空串
		if ($name === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '控制面板名称不能为空');
		}

		$logo = PanelLogo::save(mnbt_panel_logo_max_mb());
		if (isset($logo['error'])) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, (string)$logo['error']);
		}

		// 出站 TLS 两枚开关随本页一起保存：键名不来自前端，值只可能是 'true'/'false'
		if ($request->input('ssl_strict') !== null || $request->input('ssl_insecure') !== null) {
			if (!function_exists('mnbt_plugin_option_set')) {
				return Response::fail(ErrorCode::SERVER_ERROR, 'TLS 开关存储不可用，请稍后重试');
			}
			foreach (['ssl_strict', 'ssl_insecure'] as $tlsKey) {
				$tlsVal = $request->input($tlsKey);
				if ($tlsVal === null) {
					continue;
				}
				if (!is_scalar($tlsVal)) {
					return Response::fail(ErrorCode::VALIDATION_FAILED, $tlsKey . ' 参数格式错误');
				}
				$tlsOn = in_array((string)$tlsVal, ['true', '1'], true) ? 'true' : 'false';
				if (mnbt_plugin_option_set('panel', $tlsKey, $tlsOn) === false) {
					return Response::fail(ErrorCode::SERVER_ERROR, $tlsKey . ' 保存失败');
				}
				logjl($this->adminName(), '控制面板设置', '出站 TLS 校验开关 ' . $tlsKey . ' 已设为 ' . $tlsOn, '修改成功', Db::instance());
			}
		}

		$auther = md5((string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')));
		$savedLogos = $logo['saved'] !== '' ? '(已更新 Logo: ' . $logo['saved'] . ')' : '';
		logjl($this->adminName(), '控制面板设置', '对主机的控制面板进行了修改' . $savedLogos, '修改成功', Db::instance());
		$ok = Db::execute(
			'update `MN_config` set `name` =?, `yzme` =?, `kzmbqk` =?, `hxp` =?, `auther` =? where `id`=?',
			[
				$name,
				(string)$request->input('yzm', ''),
				(string)$request->input('kg', ''),
				(string)$request->input('bq', ''),
				$auther,
				$this->siteId(),
			]
		);
		return $ok ? Response::ok(null, '修改成功') : Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
	}

	/** GET /v1/admin/settings/panel-tls 出站 TLS 开关回显 */
	public function panelTls(array $params, array $ctx): Response
	{
		// 判定口径与 mnbt_ssl_insecure_enabled()/mnbt_ssl_strict_for_nodes() 保持一致
		$out = ['ssl_strict' => 'false', 'ssl_insecure' => 'false'];
		if (function_exists('mnbt_plugin_option_get')) {
			foreach (array_keys($out) as $tlsKey) {
				$raw = mnbt_plugin_option_get('panel', $tlsKey, 'false');
				$out[$tlsKey] = in_array($raw, [true, 1, '1', 'true'], true) ? 'true' : 'false';
			}
		}
		return Response::ok($out);
	}

	/** POST /v1/admin/settings/payment-methods 保存付款方式 */
	public function savePayMethods(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$clean = PaymentMethods::normalize($request->input('methods', ''));
		if ($clean === null) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '数据格式错误');
		}

		if (function_exists('mnbt_save_payment_methods') && mnbt_save_payment_methods($clean)) {
			logjl($this->adminName(), '支付设置', '保存了 ' . count($clean) . ' 个付款方式', '修改成功', Db::instance());
			return Response::ok(null, '修改成功');
		}
		return Response::fail(ErrorCode::BUSINESS_REJECTED, '修改失败');
	}

	/** POST /v1/admin/settings/admin-account 管理账号：yuser / ypass / xuser / xpass */
	public function saveAdmin(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$conf = $this->conf();
		$yuser = trim((string)$request->input('yuser', ''));
		$ypass = (string)$request->input('ypass', '');
		$xuser = trim((string)$request->input('xuser', ''));
		$xpass = (string)$request->input('xpass', '');

		if (mb_strlen($xuser) < 4 && mb_strlen($xuser) != 0 || mb_strlen($xpass) < 6 && mb_strlen($xpass) != 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '错误！新的账号必须大于或等于4位！新的密码必须大于或等于6位！');
		}
		if ($xuser === '' && $xpass === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '新的账号或密码不能都为空！');
		}
		if ($yuser !== (string)($conf['user'] ?? '') || !mnbt_admin_password_verify($ypass, (string)($conf['pwd'] ?? ''))) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '您输入的原账号或密码错误！');
		}

		$guser = $xuser === '' ? (string)($conf['user'] ?? '') : $xuser;
		$gpwd = $xpass === '' ? (string)($conf['pwd'] ?? '') : mnbt_admin_password_hash($xpass);
		logjl($this->adminName(), '管理修改', '修改前账号' . $yuser . '修改前密码******', '操作成功', Db::instance());
		$ok = Db::execute('update `MN_config` set `user` =?, `pwd` =? where `id`=?', [$guser, $gpwd, $this->siteId()]);
		return $ok ? Response::ok(null, '修改成功') : Response::fail(ErrorCode::SERVER_ERROR, '修改失败');
	}

	/** POST /v1/admin/settings/mail 邮箱：host / user / password / port */
	public function saveMail(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$password = (string)$request->input('password', '');
		// 邮件表单会把当前授权码回填，密钥不匹配时回填为空，保存等于把授权码抹掉；
		// 这里读库里的原始密文判断，提交为空且原值解不开时保留原值
		$stored = Db::row('SELECT mailpassword FROM MN_config WHERE id=1 limit 1');
		$mailField = mnbt_secret_keep_unreadable($password, is_array($stored) ? (string)($stored['mailpassword'] ?? '') : '');
		$ok = Db::execute(
			'UPDATE `MN_config` SET `mailhost` = ?, `mailuser` = ?, `mailpassword` = ?, `mailport` = ? WHERE `id` = 1',
			[
				(string)$request->input('host', ''),
				(string)$request->input('user', ''),
				$mailField,
				(string)$request->input('port', ''),
			]
		);
		return $ok ? Response::ok(null, '修改成功') : Response::fail(ErrorCode::SERVER_ERROR, '数据库操作失败请联系开发人员判断错误');
	}

	/** POST /v1/admin/settings/monitor 监控设置 */
	public function saveMonitor(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$ok = Db::execute(
			'UPDATE `MN_config` SET `ymjkkg` = ?, `mtyxfskg` = ?, `ymjktsyz` = ?, `wjjkkg` = ?, `mtwjfskg` = ?, `wjjktsyz` = ?, `optionzc` = ? WHERE `id` = 1',
			[
				(string)$request->input('ymkg', ''),
				(string)$request->input('ymyjkg', ''),
				(string)$request->input('ymtsyz', ''),
				(string)$request->input('wjkg', ''),
				(string)$request->input('wjyjkg', ''),
				(string)$request->input('wjtsyz', ''),
				(string)$request->input('option', ''),
			]
		);
		return $ok ? Response::ok(null, '修改成功') : Response::fail(ErrorCode::SERVER_ERROR, '数据库操作失败请联系开发人员判断错误');
	}

	/** POST /v1/admin/settings/theme 主题切换：usertheme / admintheme / dockertheme */
	public function saveTheme(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$usertheme = mnbt_theme_sanitize((string)$request->input('usertheme', ''));
		$admintheme = mnbt_theme_sanitize((string)$request->input('admintheme', ''));
		$dockertheme = mnbt_theme_sanitize((string)$request->input('dockertheme', ''));
		if ($usertheme === '' || $admintheme === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请选择用户端和管理端主题');
		}

		[$okUser, $msgUser] = mnbt_theme_set_active('user', $usertheme);
		if (!$okUser) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, (string)$msgUser);
		}
		[$okAdmin, $msgAdmin] = mnbt_theme_set_active('admin', $admintheme);
		if (!$okAdmin) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, (string)$msgAdmin);
		}
		if ($dockertheme !== '') {
			[$okDocker, $msgDocker] = mnbt_theme_set_active('docker', $dockertheme);
			if (!$okDocker) {
				return Response::fail(ErrorCode::BUSINESS_REJECTED, (string)$msgDocker);
			}
		}
		logjl(
			$this->adminName(),
			'主题设置',
			'用户端=' . $usertheme . ' 管理端=' . $admintheme . ' Docker端=' . ($dockertheme !== '' ? $dockertheme : '默认'),
			'修改成功',
			Db::instance()
		);
		return Response::ok(null, '修改成功');
	}

	/** @return array<string,mixed> */
	private function conf(): array
	{
		$conf = $GLOBALS['conf'] ?? [];
		return is_array($conf) ? $conf : [];
	}

	private function siteId(): int
	{
		return (int)($GLOBALS['siteid'] ?? 0);
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}
}
