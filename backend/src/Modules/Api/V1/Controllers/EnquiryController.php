<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Controllers;

use App\Modules\Api\V1\Services\Implementations\EnquiryServicesV1;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Throwable;

final class EnquiryController
{
    public function actionGetEnquiry(
        ServerRequestInterface $request,
        EnquiryServicesV1 $services,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        return $this->dispatch($request, $services, $responses, $streams, false);
    }

    public function actionStream(
        ServerRequestInterface $request,
        EnquiryServicesV1 $services,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        $query = $request->getQueryParams();
        $authorization = $request->getHeaderLine('Authorization');
        $token = str_starts_with($authorization, 'Bearer ')
            ? trim(substr($authorization, 7))
            : trim((string) ($query['token'] ?? ''));

        $enquiryId = (int) ($query['enquiry_id'] ?? 0);
        $tenantId = isset($query['tenant_id']) && (int) $query['tenant_id'] > 0 ? (int) $query['tenant_id'] : null;
        $lastEventId = trim($request->getHeaderLine('Last-Event-ID'));
        $cursor = $lastEventId !== '' && ctype_digit($lastEventId)
            ? (int) $lastEventId
            : (int) ($query['after_message_id'] ?? 0);

        $buildInput = static fn (int $afterId): array => [
            'enquiryParam' => [
                'actionType' => 'getEnquiryUpdates',
                'actionData' => array_filter([
                    'action' => 'getEnquiryUpdates',
                    '_accessToken' => $token,
                    'enquiry_id' => $enquiryId,
                    'tenant_id' => $tenantId,
                    'after_message_id' => $afterId,
                ], static fn ($v): bool => $v !== null),
            ],
        ];

        $initial = $services->getEnquiry($buildInput($cursor));
        if (($initial['status'] ?? '') !== 'SUCCESS') {
            return $this->respond($initial, $responses, $streams);
        }

        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }

        $chunks = [];
        $emit = static function (string $event, array $payload, ?int $id = null) use (&$chunks): void {
            $block = '';
            if ($id !== null && $id > 0) {
                $block .= "id: {$id}\n";
            }
            $block .= "event: {$event}\n";
            $block .= 'data: ' . json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n\n";
            $chunks[] = $block;
        };

        $messages = $initial['data']['messages'] ?? [];
        if (is_array($messages) && $messages !== []) {
            $last = end($messages);
            $lastId = (int) ($last['id'] ?? $cursor);
            $cursor = max($cursor, $lastId);
            $emit('enquiry_update', $initial['data'], $cursor);
        } else {
            $emit('connected', [
                'enquiry_id' => $enquiryId,
                'enquiry_status' => $initial['data']['enquiry_status'] ?? 'PENDING',
                'customer_last_read_msg_id' => $initial['data']['customer_last_read_msg_id'] ?? null,
                'tenant_last_read_msg_id' => $initial['data']['tenant_last_read_msg_id'] ?? null,
            ], $cursor > 0 ? $cursor : null);
        }

        $chunks[] = "retry: 2000\n\n";

        return $responses->createResponse(200)
            ->withHeader('Content-Type', 'text/event-stream; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache, no-transform')
            ->withHeader('X-Accel-Buffering', 'no')
            ->withBody($streams->createStream(implode('', $chunks)));
    }

    public function actionManageEnquiry(
        ServerRequestInterface $request,
        EnquiryServicesV1 $services,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        return $this->dispatch($request, $services, $responses, $streams, true);
    }

    private function dispatch(
        ServerRequestInterface $request,
        EnquiryServicesV1 $services,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
        bool $manage,
    ): ResponseInterface {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $getActions = [
            '/api/v1/enquiries/mine/list' => 'listMyEnquiries',
            '/api/v1/enquiries/mine/detail' => 'getMyEnquiry',
            '/api/v1/enquiries/tenant/list' => 'listTenantEnquiries',
            '/api/v1/enquiries/tenant/detail' => 'getTenantEnquiry',
            '/api/v1/enquiries/updates' => 'getEnquiryUpdates',
        ];
        $manageActions = [
            '/api/v1/enquiries/create' => 'createCustomerEnquiry',
            '/api/v1/enquiries/mine/reply' => 'replyToMyEnquiry',
            '/api/v1/enquiries/read' => 'markEnquiryRead',
            '/api/v1/enquiries/tenant/respond' => 'respondToEnquiry',
            '/api/v1/enquiries/tenant/close' => 'closeEnquiry',
            '/api/v1/enquiries/tenant/reopen' => 'reopenEnquiry',
        ];
        $path = $request->getUri()->getPath();
        $action = $manage ? ($manageActions[$path] ?? '') : ($getActions[$path] ?? '');
        if ($action === '') {
            $resArr['msgArr'][] = 'Unsupported enquiry route.';
            return $this->respond($resArr, $responses, $streams);
        }

        $body = $request->getParsedBody();
        $input = is_array($body) ? $body : [];
        $param = is_array($input['enquiryParam'] ?? null) ? $input['enquiryParam'] : [];
        $data = is_array($param['actionData'] ?? null) ? $param['actionData'] : [];
        $authorization = $request->getHeaderLine('Authorization');
        $data['_accessToken'] = str_starts_with($authorization, 'Bearer ') ? trim(substr($authorization, 7)) : '';
        $data['action'] = $action;
        $param['actionType'] = $action;
        $param['actionData'] = $data;
        $input['enquiryParam'] = $param;

        try {
            $resArr = $manage ? $services->manageEnquiry($input) : $services->getEnquiry($input);
        } catch (Throwable) {
            $resArr = ['status' => 'EXCEPTION', 'msgArr' => ['Enquiry request failed unexpectedly.'], 'data' => []];
        }
        return $this->respond($resArr, $responses, $streams);
    }

    private function respond(array $resArr, ResponseFactoryInterface $responses, StreamFactoryInterface $streams): ResponseInterface
    {
        $status = $resArr['status'] ?? 'EXCEPTION';
        $httpStatus = $status === 'SUCCESS' ? 200 : ($status === 'FAILED' ? 400 : 500);
        try {
            $json = json_encode($resArr, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (Throwable) {
            $httpStatus = 500;
            $json = '{"status":"EXCEPTION","msgArr":["Unable to serialize API response."],"data":[]}';
        }
        return $responses->createResponse($httpStatus)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withBody($streams->createStream($json));
    }
}
