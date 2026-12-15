<?php

namespace MNBT\Modules\Ops\Cron;

final class DockerCron
{
	public function run($DB): array
	{
		$now = time();
		$today = date('Y-m-d', $now);
		$log = [];

		$expiring = $DB->get_all_prepare("SELECT * FROM MN_docker_user WHERE qk='active' AND datae<>'0000-00-00' AND datae<>'' AND datae < ?", [$today]) ?: [];
		foreach ($expiring as $u) {
			$DB->query_prepare("UPDATE MN_docker_user SET qk='expired', expired_at=? WHERE id=?", [$u['datae'], $u['id']]);
			mnbt_log($u['username'], 'Docker到期', '账户到期软删 ' . $u['username'], '已标记 expired', $DB);
			$log[] = 'expired: ' . $u['username'];
		}

		$grace = 7 * 86400;
		$pruneCandidates = $DB->get_all_prepare("SELECT * FROM MN_docker_user WHERE qk='expired' AND (prune_due IS NULL OR prune_due < ?) AND expired_at<>'' AND expired_at IS NOT NULL", [$today]) ?: [];
		foreach ($pruneCandidates as $u) {
			if (strtotime($u['expired_at']) + $grace > $now) continue;
			$DB->query_prepare("UPDATE MN_docker_user SET prune_due=? WHERE id=? AND qk='expired'", [$today, $u['id']]);
			if ($DB->affected() <= 0) {
				$log[] = 'prune-skip: ' . $u['username'] . '（抢占失败，已被续费或状态变更）';
				continue;
			}
			$del_ok = true;
			$del_msg = '';
			if (!empty($u['container_id']) || !empty($u['service_name'])) {
				$node = $DB->get_row_prepare("SELECT * FROM MN_docker_node WHERE id=? limit 1", [(int)$u['ssbt']]);
				if ($node) {
					$url = ($node['ptl'] === 'true' ? 'https' : 'http') . '://' . $node['btip'] . ':' . $node['btdk'];
					$api = new \bt_docker($url, $node['btmy']);
					$del_r = $api->container_del((string)($u['container_id'] ?? ''), (string)($u['service_name'] ?? ''));
					if (!($del_r['status'] ?? false)) {
						$del_ok = false;
						$del_msg = (string)($del_r['msg'] ?? '未知错误');
					}
				} else {
					$del_ok = false;
					$del_msg = '节点不存在';
				}
			}
			if (!$del_ok) {
				$DB->query_prepare("UPDATE MN_docker_user SET prune_due=NULL WHERE id=? AND qk='expired'", [$u['id']]);
				mnbt_log($u['username'], 'Docker清理', '到期删除容器失败：' . $del_msg . '，保留待下轮重试', '删除失败', $DB);
				$log[] = 'prune-failed: ' . $u['username'];
				continue;
			}
			$DB->query_prepare("UPDATE MN_docker_user SET qk='pruned', prune_due=?, container_id=NULL, container_status='none' WHERE id=? AND qk='expired'", [$today, $u['id']]);
			if ($DB->affected() > 0) {
				mnbt_log($u['username'], 'Docker清理', '到期7天删除容器 ' . $u['username'], '已 pruned', $DB);
				$log[] = 'pruned: ' . $u['username'];
			} else {
				mnbt_log($u['username'], 'Docker清理', '置 pruned 前状态已变更（可能已续费），跳过', '警告', $DB);
				$log[] = 'prune-skip: ' . $u['username'] . '（置 pruned 前状态已变更）';
			}
		}

		$pruned = $DB->get_all_prepare("SELECT * FROM MN_docker_user WHERE qk='pruned' AND prune_due IS NOT NULL AND prune_due<>''") ?: [];
		foreach ($pruned as $u) {
			if (strtotime($u['prune_due']) + $grace > $now) continue;
			$DB->query_prepare("DELETE FROM MN_docker_user WHERE id=? limit 1", [$u['id']]);
			mnbt_log($u['username'], 'Docker清理', '物理删除到期用户 ' . $u['username'], '已删除', $DB);
			$log[] = 'deleted: ' . $u['username'];
		}

		return $log;
	}
}
