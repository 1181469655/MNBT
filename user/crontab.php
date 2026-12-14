<?php
include("../src/Kernel/Common.php");
@header('Content-Type: text/html; charset=UTF-8');
$title = '计划任务';
mnbt_user_require_login();
include_once("../src/Support/Crontab.php");
crontab_ensure_tables($DB);
mnbt_render('crontab');
