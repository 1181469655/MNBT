<?php
include __DIR__ . '/head.php';
$me = docker_auth_require();
$title = '应用商店';
$dockerCtx = new \MNBT\Modules\Docker\Console\ConsoleContext();
$plan = $dockerCtx->plan($me);
list(, $node) = $dockerCtx->userNode($me);
mnbt_docker_render('appstore', ['title' => $title, 'me' => $me, 'plan' => $plan, 'node' => $node]);
