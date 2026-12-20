<?php

use Bita\Message\Exception\BitaException;
use Bita\Message\Service\FarazSmsService;
use Bita\Message\SmsAdapter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class FarazSmsServiceTest extends TestCase
{
    private $history = [];

    protected function setUp(): void
    {
        $this->history = [];
        config([
            'bitamessage.driver' => 'farazsms',
            'bitamessage.logs' => false,
            'bitamessage.farazsms' => [
                'name' => 'FarazSms',
                'endPoint' => 'https://api.iranpayamak.com',
                'apiKey' => 'test-api-key',
                'originator' => '3000505',
            ],
            'bitamessage.drivers.farazsms' => FarazSmsService::class,
        ]);
    }

    public function testDriverIsRegistered()
    {
        $config = require __DIR__ . '/../config/bitamessage.php';

        $this->assertArrayHasKey('farazsms', $config);
        $this->assertSame('FarazSms', $config['farazsms']['name']);
        $this->assertSame('https://api.iranpayamak.com', $config['farazsms']['endPoint']);
        $this->assertSame(FarazSmsService::class, $config['drivers']['farazsms']);
    }

    public function testSendPostsSimpleSmsPayload()
    {
        $service = $this->makeService([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'data' => ['id' => 407328, 'type' => 'simple', 'status' => 'in-queue'],
                'message' => '',
            ])),
        ]);

        $result = $service->send('Message text', ['09120000000', '۰۹۱۲۰۰۰۰۰۰۱']);

        $this->assertTrue($result['status']);
        $this->assertSame(407328, $result['packId']);
        $this->assertSame([407328], $result['messageIds']);

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/ws/v1/sms/simple', $request->getUri()->getPath());
        $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame('', $request->getHeaderLine('Authorization'));

        $payload = json_decode((string)$request->getBody(), true);
        $this->assertSame('Message text', $payload['text']);
        $this->assertSame(['09120000000', '09120000001'], $payload['recipients']);
        $this->assertSame('3000505', $payload['line_number']);
        $this->assertSame('english', $payload['number_format']);
        $this->assertArrayNotHasKey('username', $payload);
        $this->assertArrayNotHasKey('password', $payload);
    }

    public function testSendByPatternPostsPatternPayload()
    {
        $service = $this->makeService([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'data' => ['id' => 99],
                'message' => '',
            ])),
        ]);

        $result = $service->sendByPattern('pattern_code', '09120000000', ['code' => '12345']);

        $this->assertTrue($result['status']);
        $this->assertSame(99, $result['messageId']);

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/ws/v1/sms/pattern', $request->getUri()->getPath());
        $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));

        $payload = json_decode((string)$request->getBody(), true);
        $this->assertSame('pattern_code', $payload['code']);
        $this->assertSame('09120000000', $payload['recipient']);
        $this->assertSame(['code' => '12345'], $payload['attributes']);
        $this->assertSame('3000505', $payload['line_number']);
        $this->assertSame('english', $payload['number_format']);
    }

    public function testCreditReadsAccountBalance()
    {
        $service = $this->makeService([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'message' => null,
                'data' => [
                    'balanceAmount' => 5000,
                    'balanceCount' => 25,
                    'details' => [],
                ],
            ])),
        ]);

        $result = $service->credit();

        $this->assertSame(5000, $result['credit']);
        $request = $this->history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/ws/v1/account/balance', $request->getUri()->getPath());
        $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));
    }

    public function testCheckDeliveryReadsSendRequestItems()
    {
        $service = $this->makeService([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'message' => '',
                'data' => [
                    'data' => [
                        ['recipient' => '09120000000', 'status' => 'delivered'],
                    ],
                ],
            ])),
        ]);

        $result = $service->checkDelivery(407328);

        $this->assertSame('success', $result['status']);
        $this->assertSame('delivered', $result['data']['data'][0]['status']);
        $request = $this->history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/ws/v1/send_request/407328/items', $request->getUri()->getPath());
    }

    public function testSendThrowsWhenApiReturnsError()
    {
        $service = $this->makeService([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'error',
                'data' => null,
                'message' => 'Unauthorized',
            ])),
        ]);

        $this->expectException(BitaException::class);
        $this->expectExceptionMessage('Unauthorized');
        $service->send('Message text', ['09120000000']);
    }

    public function testAdapterResolvesFarazSmsDriver()
    {
        $adapter = new SmsAdapter();
        $this->assertInstanceOf(FarazSmsService::class, $this->invokeGetService($adapter));
    }

    private function makeService(array $responses)
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));

        $client = new Client([
            'handler' => $stack,
            'base_uri' => 'https://api.iranpayamak.com/',
            'headers' => [
                'Api-Key' => 'test-api-key',
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'http_errors' => true,
        ]);

        return new FarazSmsService($client);
    }

    private function invokeGetService(SmsAdapter $adapter)
    {
        $method = new ReflectionMethod(SmsAdapter::class, 'getService');
        $method->setAccessible(true);
        return $method->invoke($adapter);
    }
}
