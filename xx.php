<?php
//显示MNBT版本信息文档，请勿删除！
//这很重要，请勿删除！
include("./src/Kernel/Version.php");
$cd=array('code'=>200,'vs'=>$WEBQB/100);
exit(json_encode($cd,256));
?>