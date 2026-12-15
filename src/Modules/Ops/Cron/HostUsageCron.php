<?php

namespace MNBT\Modules\Ops\Cron;

final class HostUsageCron
{
	private $DB;
	private $conf;
	private $date;

	public function __construct($DB, array $conf, string $date)
	{
		$this->DB = $DB;
		$this->conf = $conf;
		$this->date = $date;
	}

	public function run(string $action): ?string
	{
		$DB = $this->DB;
		$conf = $this->conf;
		$date = $this->date;

		$bt_cache = [];
		$bt_rows = $DB->get_all_prepare("SELECT * FROM MN_bt");
		if ($bt_rows) {
			foreach ($bt_rows as $bt) {
				$bt_cache[$bt['btdh']] = $bt;
			}
		}

		if ($action === 'web') {
			$all_zj = $DB->get_all_prepare("SELECT * FROM MN_zj");
			$ztzj = 0;
			$ztyh_arr = [];
			foreach ($all_zj as $yhc) {
				if ($this->isExpired($yhc)) continue;
				$cert = $this->btConfig($yhc['ssbt'], $bt_cache);
				if (!$cert) continue;
				$api = new \bt_api($this->buildBtUrl($cert), $cert['btmy']);
				$r_data = $api->webkjjs($this->osPrefix($cert) . $yhc['sqldz']);
				$webkj = $r_data['size'] / (1024 * 1000);

				$web_kjr = json_decode($yhc['hxa'], true);
				$r_js = $web_kjr;
				$r_js['dq'] = $webkj;
				$DB->query_prepare("update `MN_zj` set `hxa` =? where `id`=?", [json_encode($r_js, 256), $yhc['id']]);

				$k_qa = json_decode($yhc['llmax'], true);
				$k_qe = json_decode($yhc['hxb'], true);
				$other_ok = $k_qa['dq'] <= $k_qa['max'] && $k_qe['dq'] <= $k_qe['max'];
				$this->toggleSite($webkj > $web_kjr['max'], $web_kjr['dq'] < $web_kjr['max'], $api, $yhc, $ztzj, $ztyh_arr, $other_ok);
			}
			return '执行完成，有' . $ztzj . '个主机由于网页空间超过被暂停他们分别是：' . implode('，', $ztyh_arr);
		}

		if ($action === 'sql') {
			$all_zj = $DB->get_all_prepare("SELECT * FROM MN_zj");
			$ztzj = 0;
			$ztyh_arr = [];
			foreach ($all_zj as $yhc) {
				if ($this->isExpired($yhc)) continue;
				$cert = $this->btConfig($yhc['ssbt'], $bt_cache);
				if (!$cert) continue;
				$api = new \bt_api($this->buildBtUrl($cert), $cert['btmy']);
				$r_datb = $api->sqlkjhq($yhc['sqluser']);
				$sqlkj = $this->parseSize($r_datb['data_size']);
				$adft = $sqlkj / 1024;

				$sql_kjr = json_decode($yhc['hxb'], true);
				$r_js = $sql_kjr;
				$r_js['dq'] = $adft;
				$DB->query_prepare("update `MN_zj` set `hxb` =? where `id`=?", [json_encode($r_js, 256), $yhc['id']]);

				$k_qa = json_decode($yhc['llmax'], true);
				$k_qe = json_decode($yhc['hxa'], true);
				$other_ok = $k_qa['dq'] <= $k_qa['max'] && $k_qe['dq'] <= $k_qe['max'];
				$this->toggleSite($adft > $sql_kjr['max'], $sql_kjr['dq'] < $sql_kjr['max'], $api, $yhc, $ztzj, $ztyh_arr, $other_ok);
			}
			return '执行完成，有' . $ztzj . '个主机由于数据库空间超过被暂停他们分别是：' . implode('，', $ztyh_arr);
		}

		if ($action === 'fh') {
			$all_zj = $DB->get_all_prepare("SELECT * FROM MN_zj");
			$ztzj = 0;
			$ztyh_arr = [];
			foreach ($all_zj as $yhc) {
				if ($this->isExpired($yhc)) continue;
				$cert = $this->btConfig($yhc['ssbt'], $bt_cache);
				if (!$cert) continue;
				$api = new \bt_api($this->buildBtUrl($cert), $cert['btmy']);
				$r_js = json_decode($yhc['llmax'], true);
				$k_qa = json_decode($yhc['hxa'], true);
				$k_qe = json_decode($yhc['hxb'], true);
				$s_data = $api->getlog($yhc['sqldz']);
				if ($s_data['status'] && $s_data['msg'] != '') {
					$sfyr = explode(' - - ', $s_data['msg']);
					unset($sfyr[0]);
					$g_size = 0;
					$latest_ts = '';
					foreach ($sfyr as $vfm) {
						preg_match('/\[(.*?)\]/', $vfm, $tm);
						if (!($tm[1] ?? '')) continue;
						if ($tm[1] <= $r_js['statistics']) continue;
						$e_size = explode(' ', $vfm);
						if (!is_numeric($e_size[6])) continue;
						$g_size += $e_size[6];
						if ($tm[1] > $latest_ts) $latest_ts = $tm[1];
					}
					$r_jy = $r_js;
					$r_js['dq'] += $g_size;
					$r_js['statistics'] = $latest_ts;
					$DB->query_prepare("update `MN_zj` set `llmax` =? where `id`=?", [json_encode($r_js, 256), $yhc['id']]);

					$max_bytes = $r_js['max'] * 1024 * 1024 * 1024;
					$other_ok = $k_qa['dq'] <= $k_qa['max'] && $k_qe['dq'] <= $k_qe['max'];
					$this->toggleSite($r_js['dq'] >= $max_bytes, $r_jy['dq'] < $max_bytes, $api, $yhc, $ztzj, $ztyh_arr, $other_ok);
				}
			}
			return '执行完成，有' . $ztzj . '个主机由于流量超过被暂停他们分别是：' . implode('，', $ztyh_arr);
		}

		if ($action === 'fhq') {
			$all_zj = $DB->get_all_prepare("SELECT * FROM MN_zj");
			foreach ($all_zj as $yhc) {
				if ($this->isExpired($yhc)) continue;
				$r_js = json_decode($yhc['llmax'], true);
				if ($r_js['dq'] > 0) {
					$month = date('Y-m');
					if (!isset($r_js['history'])) $r_js['history'] = [];
					$r_js['history'][$month] = $r_js['dq'];
					$history = $r_js['history'];
					ksort($history);
					if (count($history) > 12) $history = array_slice($history, -12, null, true);
					$r_js['history'] = $history;
				}
				$r_js['dq'] = 0;
				$DB->query_prepare("update `MN_zj` set `llmax` =? where `id`=?", [json_encode($r_js, 256), $yhc['id']]);
			}
			return '执行完成，所有主机的月使用流量清零完毕！';
		}

		if ($action === 'ywjkdel') {
			$output = '';
			$all_zj = $DB->get_all_prepare("SELECT * FROM MN_zj");
			foreach ($all_zj as $yhc) {
				$cert = $this->btConfig($yhc['ssbt'], $bt_cache);
				if (!$cert) continue;
				$api = new \bt_api($this->buildBtUrl($cert), $cert['btmy']);

				if ($conf['ymjkkg'] == "true" || $conf['mtyxfskg']) {
					$r_dataaa = $api->Getymlist($yhc['btid']);
					$ymlistcount = count($r_dataaa);

					if ($ymlistcount == 1 && $r_dataaa[0]['name'] == $yhc['sqldz']) {
						$output .= $yhc['user'] . "没有绑定域名";
						$output .= '<br>';
						$create_time = new \DateTime($yhc['data']);
						$dq_time = new \DateTime();
						$xc_time = $dq_time->diff($create_time);
						$xxx = $xc_time->days;
						if ($conf['ymjkkg'] == "true") {
							if ($yhc['mailuser'] != null || $yhc['mailuser'] != "") {
								if ($xc_time->days > $conf['ymjktsyz']) {
									if ($conf['optionzc'] == "stop") {
										$r_dataa = $api->stopjq($yhc['btid'], $yhc['sqldz']);
										$output .= ($yhc['user'] . $r_dataa['msg']);
										$message = "检测到" . $yhc['user'] . "的主机" . $xxx . "天内未使用超过了预定的天数已经暂停机器";
									} elseif ($conf['optionzc'] == "del") {
										$r_dataa = $api->delsite($yhc['btid'], $yhc['sqldz']);
										$output .= ($yhc['sqldz'] . $r_dataa['msg']);
										$message = "检测到" . $yhc['user'] . "的主机" . $xxx . "天内未使用超过了预定的天数已经删除机器";
									} else {
										$output .= "数据库配置不对,没有读取到正常的配置";
									}
									if (\MNBT\Support\Mailer::send($yhc['mailuser'], "MN系统", $message)) {
										$output .= "邮箱发送成功";
									} else {
										$output .= "邮箱发送失败";
									}
								} else {
									$message = "检测到" . $yhc['user'] . "的主机" . $xxx . "天内未使用,超过" . $conf['ymjktsyz'] . "天将会暂停或删除";
									\MNBT\Support\Mailer::send($yhc['mailuser'], "MN系统", $message);
								}
							} else {
								$output .= "邮箱为空";
							}
						} else {
							if ($conf['mtyxfskg'] == "true") {
								$message = "检测到" . $yhc['user'] . "的主机天" . $xxx . "未使用请尽快使用";
								\MNBT\Support\Mailer::send($yhc['mailuser'], "MN系统", $message);
							}
						}
					}
				}
			}
			return $output;
		}

		return null;
	}

	private function btConfig($ssbt, array &$bt_cache)
	{
		if (!isset($bt_cache[$ssbt])) return null;
		return $bt_cache[$ssbt];
	}

	private function buildBtUrl(array $cert): string
	{
		return ($cert['ptl'] == 'true' ? 'https' : 'http') . '://' . $cert['btip'] . ':' . $cert['btdk'];
	}

	private function osPrefix(array $cert): string
	{
		$conf = $this->conf;
		return $cert['btos'] == '1' ? $conf['hxi'] . '/' : $conf['hxo'] . '/';
	}

	private function isExpired(array $yhc): bool
	{
		if (strtotime($this->date) - strtotime($yhc['datae']) > 0 && $yhc['datae'] != '0000-00-00') return true;
		if ($yhc['qk'] == false) return true;
		return false;
	}

	private function parseSize($raw)
	{
		$suffix = substr($raw, -2);
		$suffix_lower = strtolower($suffix);
		if (in_array($suffix_lower, ['kb', 'mb'])) {
			$val = str_ireplace($suffix, '', $raw);
			return $suffix_lower === 'kb' ? $val : $val * 1000;
		} elseif (in_array($suffix_lower, ['b '])) {
			return str_ireplace($suffix, '', $raw) / 1000;
		}
		return '0';
	}

	private function toggleSite(bool $over_limit, bool $was_under, $api, array $yhc, int &$ztzj, array &$ztyh_arr, bool $other_ok = true): void
	{
		if ($over_limit) {
			if ($was_under) {
				$api->ztweb($yhc['btid'], $yhc['sqldz']);
				$api->ftpxg($yhc['ftpid'], $yhc['user'], '0');
				$this->DB->query_prepare("update MN_zj set qk='false' where user=?", [$yhc['user']]);
			}
			$ztzj++;
			$ztyh_arr[] = $yhc['user'];
		} else {
			if (!$was_under && $other_ok) {
				$api->qdweb($yhc['btid'], $yhc['sqldz']);
				$api->ftpxg($yhc['ftpid'], $yhc['user'], '1');
				$this->DB->query_prepare("update MN_zj set qk='true' where user=?", [$yhc['user']]);
			}
		}
	}
}
