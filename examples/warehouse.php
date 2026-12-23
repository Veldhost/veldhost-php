<?php

// VELDHOST_TOKEN=mpc_… php examples/warehouse.php   (scopes: read, data)

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$veldhost = new Veldhost\Veldhost((string) getenv('VELDHOST_TOKEN'));
/** @var array{id: int, name: string, can_query: bool} $database */
foreach ($veldhost->paginate('/data/databases') as $database) {
    if ($database['can_query']) {
        echo $database['name'], ' ', json_encode($veldhost->query($database['id'], 'SELECT version()')['rows']), "\n";
    }
}
