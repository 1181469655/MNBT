<?php
include("../src/Kernel/Common.php");
require_once ROOT . 'src/Support/Node.php';
$title = 'MNBT节点管理';
mnbt_admin_require_login();
mnbt_admin_render('node');
