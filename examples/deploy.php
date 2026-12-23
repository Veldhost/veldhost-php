<?php

// VELDHOST_TOKEN=mpc_… php examples/deploy.php my-shop main   (scopes: read, deploy)

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$slug = $argv[1] ?? exit("usage: deploy.php <site> [ref]\n");

$veldhost = new Veldhost\Veldhost((string) getenv('VELDHOST_TOKEN'));
$deploy = $veldhost->deployAndWait($slug, $argv[2] ?? null);
echo "$slug: {$deploy['status']} (".($deploy['commit'] ?? 'no commit').")\n";
exit($deploy['status'] === 'failed' ? 1 : 0);
