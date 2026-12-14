<?php
include("../src/Kernel/Common.php");
$title = '站点统计';
mnbt_user_require_login();
mnbt_render('site_stats');
