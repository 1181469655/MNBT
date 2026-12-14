<?php
/**
 * 订单模块路由（原 admin/api/dd.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtOrderController = new \MNBT\Modules\Order\Http\OrderController();
$mnbtPaymentController = new \MNBT\Modules\Order\Http\PaymentController();

\MNBT\Http\Router::add('GET', '/v1/admin/orders', [$mnbtOrderController, 'index'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '订单列表', 'tags' => ['admin', 'orders'], 'errors' => [1000]]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/orders/{id}', [$mnbtOrderController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '删除订单', 'tags' => ['admin', 'orders'], 'errors' => [1000, 1100, 2000, 5000], 'idempotent' => true]);
\MNBT\Http\Router::add('DELETE', '/v1/admin/orders', [$mnbtOrderController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin', 'summary' => '批量删除订单', 'tags' => ['admin', 'orders'], 'errors' => [1000, 1100], 'idempotent' => true]);

// 支付发起（原 user/pay.php）：输出支付插件返回的 HTML
\MNBT\Http\Router::add('POST', '/v1/user/pay', [$mnbtPaymentController, 'store'], ['scope' => 'user', 'auth' => 'user', 'response' => 'html', 'summary' => '发起订单支付（HTML 输出）', 'tags' => ['user', 'pay'], 'errors' => [1000, 1100], 'idempotent' => true]);
