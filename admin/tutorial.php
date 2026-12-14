<?php
include("../src/Kernel/Common.php");
$title = 'MN宝塔主机系统教程';
mnbt_admin_require_login();
mnbt_admin_render('tutorial');
