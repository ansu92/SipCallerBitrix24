<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

/** @var Illuminate\Foundation\Application $app */
$app = require __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);

$commands = [
    [
        'command' => 'migrate',
        '--force' => true,
    ],
];

$exitCode = 0;
$output = new Symfony\Component\Console\Output\StreamOutput(fopen('php://output', 'w'));

foreach ($commands as $command) {
    $input = new Symfony\Component\Console\Input\ArrayInput($command);
    $code = $kernel->handle($input, $output);
    if ($code !== 0) {
        $exitCode = $code;
        echo PHP_EOL.'<pre>Command failed: '.json_encode($command).' with exit code '.$code.'</pre>'.PHP_EOL;
        break;
    }
}

$kernel->terminate($input ?? new Symfony\Component\Console\Input\ArrayInput([]), $exitCode);

echo PHP_EOL.'<pre>Deploy migrate finished. Exit code: '.$exitCode.'</pre>'.PHP_EOL;
echo PHP_EOL.'<strong style="color: #b91c1c;">Importante: borra el archivo deploy-migrate.php despu�s de usarlo.</strong>'.PHP_EOL;
