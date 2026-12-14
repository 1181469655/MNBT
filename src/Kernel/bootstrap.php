<?php
/**
 * 内核引导：注册自动加载（R1/R2）
 *
 * 统一在此加载两棵 vendor 树，任何入口 include src/Kernel/Common.php 后即可使用：
 *  - mail/vendor/  composer 管理（PHPMailer + MNBT\ PSR-4 自动加载）
 *  - vendor/       手工 vendor（fastknife/ajcaptcha 行为验证码）
 *
 * 约束（S1）：本文件属于内核层，禁止 require 任何模块、插件或主题文件。
 */

if (!defined('IN_CRONLITE')) {
	exit();
}

(static function (): void {
	$root = dirname(__DIR__, 2);

	if (is_file($root . '/mail/vendor/autoload.php')) {
		require_once $root . '/mail/vendor/autoload.php';
	}

	if (is_file($root . '/vendor/autoload.php')) {
		require_once $root . '/vendor/autoload.php';
	}
})();
