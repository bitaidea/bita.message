<?php

require __DIR__ . '/../vendor/autoload.php';

$app = new Illuminate\Container\Container();
Illuminate\Container\Container::setInstance($app);
Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$app->instance('config', new Illuminate\Config\Repository([
    'bitamessage' => [
        'driver' => 'farazsms',
        'farazsms' => [
            'name' => 'FarazSms',
            'endPoint' => 'https://api.iranpayamak.com',
            'apiKey' => 'test-api-key',
            'originator' => '3000505',
        ],
        'logs' => false,
        'tableName' => 'sms_logs',
        'drivers' => [
            'farazsms' => Bita\Message\Service\FarazSmsService::class,
        ],
    ],
]));
