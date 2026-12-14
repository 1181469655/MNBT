<?php
/**
 * 订单模块路由（原 admin/api/dd.php）
 */
if (!defined('IN_CRONLITE')) {
	exit('Access Denied');
}

$mnbtOrderController = new \MNBT\Modules\Order\Http\OrderController();

\MNBT\Http\Router::add('GET', '/v1/admin/orders', [$mnbtOrderController, 'index'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/orders/{id}', [$mnbtOrderController, 'destroy'], ['scope' => 'admin', 'auth' => 'admin']);
\MNBT\Http\Router::add('DELETE', '/v1/admin/orders', [$mnbtOrderController, 'destroyBatch'], ['scope' => 'admin', 'auth' => 'admin']);
