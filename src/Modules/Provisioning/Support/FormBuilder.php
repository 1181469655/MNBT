<?php

namespace MNBT\Modules\Provisioning\Support;

/**
 * 安装表单校验与占位符替换（P3-4：原 user/fn.php 的 formcl / tihs）
 *
 * 安装表单定义来自程序包 MN_bs.inp（JSON：blx 为回填分类、cz 为提交字段名、
 * bt 是否必填、srlx 校验类型、cdxz 长度上限）；部署配置与配置模板中的
 * [cn_*] / [sf_*] 占位符由本类统一替换。
 */
final class FormBuilder
{
	/** 校验安装表单：错误返回 ['code'=>0,'msg'=>...]，成功返回按 blx 收集的用户值 */
	public static function validate(string $cxform, mixed $yhform): array
	{
		$arr = [];
		if (!is_array($yhform)) {
			$yhform = [];
		}
		foreach (json_decode($cxform, true) ?: [] as $va => $val) {
			$cz = (string)($val['cz'] ?? '');
			$userfmdata = (isset($yhform[$va]) && is_array($yhform[$va])) ? ($yhform[$va][$cz] ?? null) : null;
			if (($val['bt'] ?? '') == '是' && $userfmdata == null) {
				return ['code' => 0, 'msg' => '错误，表单未填写完整'];
			}
			if (($val['srlx'] ?? '') == '数字' && !is_numeric($userfmdata)) {
				return ['code' => 0, 'msg' => '错误，表单未按照要求填写！'];
			}
			$cdxz = $val['cdxz'] ?? null;
			if (is_numeric($cdxz) && self::length((string)($userfmdata ?? '')) > $cdxz) {
				return ['code' => 0, 'msg' => '错误，表单内容长度已超过预设值' . $cdxz . '个字符！'];
			}
			$arr[(string)($val['blx'] ?? '')] = $userfmdata;
		}
		return $arr;
	}

	/**
	 * 替换配置/模板中的占位符（大小写不敏感，保持旧 tihs 的替换顺序与语义）
	 *
	 * 系统占位符：[cn_host] localhost、[cn_port] 3306、[cn_user]/[cn_name] sqluser、
	 * [cn_pass] 解密后的 sqlpass、[cn_date] 当前时间；$arr 为真时再替换 [sf_<name>]。
	 */
	public static function replacePlaceholders(string $data, mixed $arr = false, array $yhc = []): string
	{
		$sqlUser = (string)($yhc['sqluser'] ?? '');
		$sqlPass = (string)mnbt_secret_decrypt($yhc['sqlpass'] ?? '');
		$data = str_ireplace('[cn_host]', 'localhost', $data);
		$data = str_ireplace('[cn_port]', '3306', $data);
		$data = str_ireplace('[cn_user]', $sqlUser, $data);
		$data = str_ireplace('[cn_pass]', $sqlPass, $data);
		$data = str_ireplace('[cn_name]', $sqlUser, $data);
		$data = str_ireplace('[cn_date]', date('Y-m-d H:i:s'), $data);
		if ($arr && (is_array($arr) || $arr instanceof \Traversable)) {
			foreach ($arr as $name => $val) {
				$replacement = $val === null ? '' : (is_scalar($val) ? (string)$val : $val);
				$data = str_ireplace('[sf_' . $name . ']', $replacement, $data);
			}
		}
		return $data;
	}

	/** 按字符计数（优先 mb_strlen，缺少 mbstring 时按 UTF-8 码点回退） */
	private static function length(string $value): int
	{
		if (function_exists('mb_strlen')) {
			return (int)mb_strlen($value);
		}
		$count = preg_match_all('/./us', $value, $matches);
		return $count === false ? strlen($value) : $count;
	}
}
