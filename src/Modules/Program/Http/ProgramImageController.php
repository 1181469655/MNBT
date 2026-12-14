<?php

namespace MNBT\Modules\Program\Http;

use MNBT\Modules\Program\ProgramPackage;

/**
 * 程序截图公开只读输出
 *
 * 截图实体存放在 runtime/upload/<dir>/tp/<file>，而 runtime/ 被 Web 直连防护拒绝，
 * 因此通过 GET /v1/public/program-images/{dir}/{file} 受控读取（仅位图文件，严格校验路径）。
 */
final class ProgramImageController
{
	/** GET /v1/public/program-images/{dir}/{file} */
	public function show(array $params, array $ctx): bool
	{
		$dir = (string)($params['dir'] ?? '');
		$file = (string)($params['file'] ?? '');
		if (!ProgramPackage::isValidName($dir) || !preg_match('/^[A-Za-z0-9_-]+\.(png|jpe?g|gif|webp|ico)\z/i', $file)) {
			return $this->notFound();
		}

		$base = realpath(ProgramPackage::baseDir());
		if ($base === false || !is_dir($base)) {
			return $this->notFound();
		}
		$target = realpath($base . DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR . 'tp' . DIRECTORY_SEPARATOR . $file);
		if ($target === false || !is_file($target) || strpos($target, $base . DIRECTORY_SEPARATOR) !== 0) {
			return $this->notFound();
		}

		$map = [
			'png' => 'image/png',
			'jpg' => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'gif' => 'image/gif',
			'webp' => 'image/webp',
			'ico' => 'image/x-icon',
		];
		$ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
		$mime = $map[$ext] ?? 'application/octet-stream';

		if (ob_get_level() > 0) {
			@ob_clean();
		}
		header('Content-Type: ' . $mime);
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: public, max-age=86400');
		header('Content-Length: ' . filesize($target));
		readfile($target);
		return true;
	}

	/** 统一 404 响应 */
	private function notFound(): bool
	{
		http_response_code(404);
		header('Content-Type: text/plain; charset=utf-8');
		header('X-Content-Type-Options: nosniff');
		echo 'Not Found';
		return true;
	}
}
