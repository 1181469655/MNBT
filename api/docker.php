<?php
/**
 * Docker 对外开通 API 入口（A 类薄入口，Docker 插件固定使用该地址）
 *
 * 入口：POST api/docker.php?gn=kt
 * 鉴权（mn_key / mn_bh / mn_keye / mn_vs / username）与各指令实现在
 * src/Modules/Docker/Open/ProvisionEndpoint.php，本文件只做引导与转发。
 */
@header('Content-Type: application/json; charset=UTF-8');
require_once("../src/Kernel/Common.php");

\MNBT\Modules\Docker\Open\ProvisionEndpoint::handle($_GET, $_POST);
