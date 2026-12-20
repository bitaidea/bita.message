<?php

namespace Bita\Message\Service;

use Bita\Message\Contract\Response\GetCreditResponse;
use Bita\Message\Contract\Response\SendByPatternResponse;
use Bita\Message\Contract\Response\SendResponse;
use Bita\Message\Contract\SmsServiceInterface;
use Bita\Message\Exception\BitaException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Config;

class FarazSmsService extends SmsBaseService implements SmsServiceInterface
{
    public function __construct($client = null)
    {
        if ($client instanceof Client) {
            $this->client = $client;
            return;
        }

        $this->client = new Client([
            'base_uri' => rtrim($this->getEndPoint(), '/') . '/',
            'headers' => $this->getHeader(),
            'verify' => false,
        ]);
    }

    public function log($res, $param)
    {
        if (!Config::get('bitamessage.logs')) return;

        $tracker_id = $this->extractSendRequestId($res);
        $numbers = [];

        if (isset($param['recipient'])) {
            $numbers[] = ['ID' => $tracker_id, 'MobileNo' => $param['recipient']];
            $message = isset($param['code']) ? $param['code'] : '';
        } else {
            $recipients = isset($param['recipients']) ? $param['recipients'] : [];
            foreach ($recipients as $number) {
                $numbers[] = ['ID' => $tracker_id, 'MobileNo' => $number];
            }
            $message = isset($param['text']) ? $param['text'] : '';
        }

        $status = (isset($res['status']) && $res['status'] === 'success') ? 1 : 0;
        $this->DBLog($numbers, $this->getOriginator(), $message, $status, $this->getServiceName());
    }

    public function send($message, $numbers)
    {
        $nms = (array)$numbers;
        $recipients = [];
        foreach ($nms as $number) {
            $recipients[] = $this->pn2en($number);
        }

        $param = [
            'text' => $message,
            'recipients' => $recipients,
            'line_number' => $this->getOriginator(),
            'number_format' => 'english',
        ];

        $res = $this->request('POST', 'ws/v1/sms/simple', $param);
        $this->getException($res);
        $this->log($res, $param);

        $sendRequestId = $this->extractSendRequestId($res);
        $responseMessage = $this->extractMessage($res, 'SMS request is enqueued successfully.');

        return (new SendResponse(true, $sendRequestId, $responseMessage, 0, $sendRequestId ? [$sendRequestId] : []))->toArray();
    }

    public function sendByPattern($pattern, $number, $parameters)
    {
        $number = $this->pn2en($number);
        $param = [
            'code' => $pattern,
            'recipient' => $number,
            'attributes' => (object)$parameters,
            'line_number' => $this->getOriginator(),
            'number_format' => 'english',
        ];

        $res = $this->request('POST', 'ws/v1/sms/pattern', $param);
        $this->getException($res);
        $this->log($res, $param);

        $sendRequestId = $this->extractSendRequestId($res);
        $responseMessage = $this->extractMessage($res, 'your verification code is sent');

        return (new SendByPatternResponse(true, $sendRequestId, $responseMessage))->toArray();
    }

    public function checkDelivery($tracker_id)
    {
        $res = $this->request('GET', 'ws/v1/send_request/' . $tracker_id . '/items');
        $this->getException($res);
        return $res;
    }

    public function credit()
    {
        $res = $this->request('GET', 'ws/v1/account/balance');
        $this->getException($res);

        $credit = 0;
        if (isset($res['data']['balanceAmount'])) {
            $credit = $res['data']['balanceAmount'];
        } elseif (isset($res['data']['balanceCount'])) {
            $credit = $res['data']['balanceCount'];
        } elseif (isset($res['data']) && is_numeric($res['data'])) {
            $credit = $res['data'];
        }

        return (new GetCreditResponse($credit))->toArray();
    }

    public function getEndPoint()
    {
        return Config::get('bitamessage.farazsms')['endPoint'];
    }

    public function getOriginator()
    {
        return Config::get('bitamessage.farazsms')['originator'];
    }

    public function getApiKey()
    {
        return Config::get('bitamessage.farazsms')['apiKey'];
    }

    public function getServiceName()
    {
        return Config::get('bitamessage.farazsms')['name'];
    }

    public function getHeader()
    {
        return [
            'Api-Key' => $this->getApiKey(),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    public function getException($res)
    {
        if (!isset($res['status']) || $res['status'] !== 'success') {
            throw new BitaException($this->extractMessage($res, 'خطا'));
        }
    }

    private function request($method, $uri, $param = null)
    {
        $options = ['headers' => $this->getHeader()];
        if ($param !== null) {
            $options['json'] = $param;
        }

        try {
            $response = $this->client->request($method, $uri, $options);
            return json_decode($response->getBody()->getContents(), true);
        } catch (RequestException $e) {
            $body = $e->hasResponse() ? json_decode($e->getResponse()->getBody()->getContents(), true) : null;
            throw new BitaException($this->extractMessage($body, $e->getMessage()), (int)$e->getCode());
        } catch (GuzzleException $e) {
            throw new BitaException($e->getMessage(), (int)$e->getCode());
        }
    }

    private function extractSendRequestId($res)
    {
        if (!isset($res['data'])) {
            return null;
        }

        if (is_array($res['data']) && isset($res['data']['id'])) {
            return $res['data']['id'];
        }

        if (is_numeric($res['data'])) {
            return $res['data'];
        }

        return null;
    }

    private function extractMessage($res, $fallback)
    {
        if (!is_array($res)) {
            return $fallback;
        }

        if (isset($res['message']) && $res['message'] !== '' && $res['message'] !== null) {
            if (is_array($res['message'])) {
                return implode(' ', $res['message']);
            }
            return (string)$res['message'];
        }

        if (isset($res['messages']) && $res['messages'] !== '' && $res['messages'] !== null) {
            if (is_array($res['messages'])) {
                return implode(' ', $this->flattenMessages($res['messages']));
            }
            return (string)$res['messages'];
        }

        return $fallback;
    }

    private function flattenMessages($messages)
    {
        $flat = [];
        foreach ($messages as $message) {
            if (is_array($message)) {
                $flat = array_merge($flat, $this->flattenMessages($message));
            } else {
                $flat[] = $message;
            }
        }
        return $flat;
    }
}
