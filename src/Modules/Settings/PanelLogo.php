<?php

namespace MNBT\Modules\Settings;

/**
 * 控制面板 Logo 落盘（原 admin/api/setting.php 的 setkzmb_save_logos）
 *
 * 只收 PNG/JPG，超大文件或伪造图片一律拒绝；先全部校验再落盘，
 * 避免出现「前一张已覆盖、后一张报错」的半更新状态。
 */
final class PanelLogo
{
	private const MAP = ['loa' => 'logo.login.png', 'lob' => 'logo.index.png', 'loc' => 'logo.head.png'];

	/**
	 * @return array{saved?:string,error?:string} saved 为已保存文件名（逗号分隔）
	 */
	public static function save(int $maxMb): array
	{
		$ready = [];
		foreach (self::MAP as $key => $filename) {
			$file = $_FILES[$key] ?? null;
			if (!is_array($file)) {
				continue;
			}
			$err = isset($file['error']) ? (int)$file['error'] : UPLOAD_ERR_NO_FILE;
			if ($err === UPLOAD_ERR_NO_FILE) {
				continue;
			}
			if ($err !== UPLOAD_ERR_OK) {
				return ['error' => $filename . ' 上传失败（错误码 ' . $err . '），请确认文件不超过 PHP 的 upload_max_filesize'];
			}
			if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
				return ['error' => $filename . ' 上传无效，请重新选择文件'];
			}
			if ((int)$file['size'] > $maxMb * 1024 * 1024) {
				return ['error' => $filename . ' 超过 ' . $maxMb . 'MB 限制'];
			}
			$info = @getimagesize($file['tmp_name']);
			if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
				return ['error' => $filename . ' 不是有效的 PNG 或 JPG 图片'];
			}
			$ready[$key] = $file['tmp_name'];
		}

		$dir = dirname(__DIR__, 3) . '/imsetes/upload_logo/';
		$saved = [];
		foreach ($ready as $key => $tmp) {
			if (!move_uploaded_file($tmp, $dir . self::MAP[$key])) {
				return ['error' => self::MAP[$key] . ' 保存失败，请检查 imsetes/upload_logo 目录写入权限'];
			}
			$saved[] = self::MAP[$key];
		}
		return ['saved' => implode(',', $saved)];
	}
}
