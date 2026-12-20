<?php

use Bita\Message\Service\FarazSmsService;
use Bita\Message\Service\IpPanelService;
use Bita\Message\Service\KavenegarService;
use Bita\Message\Service\SmsIrService;
use Bita\Message\Service\SmsIrV2Service;
use Bita\Message\Service\TestService;

return [
    'driver' => 'kavenegar', //default service is kavenegar
    'ipPanel' => [
        'name' => 'IpPanel',
        'endPoint' => env('BITA_MESSAGE_IP_PANEL_ENDPOINT'),
        'originator' => env('BITA_MESSAGE_IP_PANEL_ORIGINATOR'),
        'apiKey' => env('BITA_MESSAGE_IP_PAENL_API_KEY')
    ],
    'smsIr' => [
        'name' => 'SmsIr',
        'endPoint' => env('BITA_MESSAGE_SMS_IR_ENDPOINT'),
        'originator' => env('BITA_MESSAGE_SMS_IR_ORIGINATOR'),
        'apiKey' => env('BITA_MESSAGE_SMS_IR_API_KEY'),
        'secretKey' => env('BITA_MESSAGE_SMS_IR_SECRET_KEY')
    ],
    'smsIrV2' => [
        'name' => 'SmsIrV2',
        'endPoint' => env('BITA_MESSAGE_SMS_IR_V2_ENDPOINT','https://api.sms.ir/v1/'),
        'apiKey' => env('BITA_MESSAGE_SMS_IR_V2_API_KEY'),
        'originator' => env('BITA_MESSAGE_SMS_IR_V2_ORIGINATOR')
    ],
    'kavenegar' => [
        'name' => 'Kavenegar',
        'endPoint' => env('BITA_MESSAGE_KAVENEGAR_ENDPOINT','https://api.kavenegar.com/v1/'),
        'apiKey' => env('BITA_MESSAGE_KAVENEGAR_API_KEY'),
        'originator' => env('BITA_MESSAGE_KAVENEGAR_ORIGINATOR')
    ],
    'farazsms' => [
        'name' => 'FarazSms',
        'endPoint' => env('BITA_MESSAGE_FARAZSMS_ENDPOINT', 'https://api.iranpayamak.com'),
        'apiKey' => env('BITA_MESSAGE_FARAZSMS_API_KEY'),
        'originator' => env('BITA_MESSAGE_FARAZSMS_ORIGINATOR')
    ],
    'logs' => false,
    'tableName' => 'sms_logs', //default name is sms_logs
    //you can add driver here and set the key in driver
    'drivers' => [
        'ippanel' => IpPanelService::class,
        'smsir' => SmsIrService::class,
        'smsirv2' => SmsIrV2Service::class,
        'kavenegar' => KavenegarService::class,
        'farazsms' => FarazSmsService::class,
        'test' => TestService::class
    ]
];
