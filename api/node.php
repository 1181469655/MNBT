<?php
/**
 * 节点代理入口（A 类薄入口，节点侧安装脚本固定使用该地址）
 *
 * 协议与鉴权实现在 src/Modules/Node/NodeAgentEndpoint.php，本文件只做引导与转发。
 */
@header('Content-Type: application/json; charset=UTF-8');
require_once("../src/Kernel/Common.php");
require_once ROOT . 'src/Support/Node.php';

(new \MNBT\Modules\Node\NodeAgentEndpoint())->handle($_GET, (string)file_get_contents('php://input'));
