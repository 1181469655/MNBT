<?php
include __DIR__ . '/head.php';
$me = docker_auth_require();
$title = '反向代理';
$dockerCtx = new \MNBT\Modules\Docker\Console\ConsoleContext();
$plan = $dockerCtx->plan($me);
list(, $node) = $dockerCtx->userNode($me);
mnbt_docker_render('proxy', ['title' => $title, 'me' => $me, 'plan' => $plan, 'node' => $node]);