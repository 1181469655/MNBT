<?php
include("../src/Kernel/Common.php");
$title = 'MN宝塔主机系统后台登录';
mnbt_admin_guest_only();
mnbt_admin_render('login');
