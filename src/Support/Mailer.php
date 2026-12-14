<?php

namespace MNBT\Support;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * 统一邮件发送（P4-1a）
 *
 * 合并原分散的邮件发送实现与监控通知实现，配置统一从 Config 读取。
 * 缺少配置、缺少 PHPMailer 自动加载或发送异常时一律返回 false。
 */
final class Mailer
{
	/** 发送纯文本/HTML 正文邮件；成功返回 true，否则返回 false */
	public static function send(string $to, string $subject, string $message, string $fromName = 'MN系统'): bool
	{
		$host = (string) Config::get('mailhost', '');
		$user = (string) Config::get('mailuser', '');
		if ($to === '' || $host === '' || $user === '') {
			return false;
		}

		if (!class_exists(PHPMailer::class)) {
			$autoload = dirname(__DIR__, 2) . '/mail/vendor/autoload.php';
			if (!is_file($autoload)) {
				return false;
			}
			require_once $autoload;
			if (!class_exists(PHPMailer::class)) {
				return false;
			}
		}

		$port = Config::get('mailport');
		$mail = new PHPMailer(true);
		try {
			$mail->isSMTP();
			$mail->Host = $host;
			$mail->SMTPAuth = true;
			$mail->Username = $user;
			$mail->Password = (string) Config::get('mailpassword', '');
			$mail->SMTPSecure = 'ssl';
			$mail->Port = ($port !== null && $port !== '') ? (int) $port : 465;
			$mail->CharSet = 'UTF-8';

			$mail->setFrom($user, $fromName);
			$mail->addAddress($to);
			$mail->Subject = $subject;
			$mail->Body = $message;

			return $mail->send();
		} catch (\Throwable $e) {
			return false;
		}
	}
}
