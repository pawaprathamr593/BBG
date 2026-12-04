<?php

declare(strict_types=1);

namespace App\Modules\Api\V1\Controllers;

use App\Modules\Api\V1\Services\Implementations\MarketplaceServicesV1;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Throwable;

final class MarketplaceController
{
    public function actionGetMarketplace(
        ServerRequestInterface $request,
        MarketplaceServicesV1 $services,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        $resArr = ['status' => 'FAILED', 'msgArr' => [], 'data' => []];
        $path = $request->getUri()->getPath();
        $action = match ($path) {
            '/api/v1/marketplace/businesses/list' => 'listBusinesses',
            '/api/v1/marketplace/businesses/popular' => 'listPopularBusinesses',
            '/api/v1/marketplace/businesses/recent' => 'listRecentBusinesses',
            '/api/v1/marketplace/products/recent' => 'listRecentProducts',
            '/api/v1/marketplace/businesses/detail' => 'getBusiness',
            '/api/v1/marketplace/products/list' => 'listProducts',
            '/api/v1/marketplace/products/categories' => 'listPublicProductCategories',
            '/api/v1/marketplace/products/detail' => 'getProduct',
            '/api/v1/marketplace/categories/list' => 'listPublicCategories',
            '/api/v1/marketplace/promotions/list' => 'listPublicPromotions',
            '/api/v1/marketplace/promotions/detail' => 'getPublicPromotion',
            '/api/v1/marketplace/home' => 'getHomeSummary',
            '/api/v1/marketplace/content/list' => 'listPublishedPlatformContent',
            default => '',
        };

        if ($action === '') {
            $resArr['msgArr'][] = 'Unsupported marketplace route.';
            return $this->respond($resArr, $responses, $streams);
        }

        $body = $request->getParsedBody();
        $input = is_array($body) ? $body : [];
        $param = is_array($input['marketplaceParam'] ?? null) ? $input['marketplaceParam'] : [];
        $actionData = is_array($param['actionData'] ?? null) ? $param['actionData'] : [];
        $actionData['action'] = $action;
        $param['actionType'] = $action;
        $param['actionData'] = $actionData;
        $input['marketplaceParam'] = $param;

        try {
            $resArr = $services->getMarketplace($input);
        } catch (Throwable) {
            $resArr = ['status' => 'EXCEPTION', 'msgArr' => ['Marketplace request failed unexpectedly.'], 'data' => []];
        }
        return $this->respond($resArr, $responses, $streams);
    }

    public function actionSitemap(
        ServerRequestInterface $request,
        \Yiisoft\Db\Connection\ConnectionInterface $db,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        $uri = $request->getUri();
        $scheme = $uri->getScheme() ?: 'https';
        $host = $uri->getHost() ?: 'localhost';
        $port = $uri->getPort();
        $origin = $scheme . '://' . $host . ($port !== null && !in_array($port, [80, 443], true) ? ':' . $port : '');

        $urls = [
            $origin . '/',
            $origin . '/businesses',
            $origin . '/products',
            $origin . '/categories',
            $origin . '/promotions',
            $origin . '/about',
        ];

        try {
            $businesses = $db->createCommand(
                "SELECT bp.business_slug
                 FROM BUSINESS_PROFILES bp
                 INNER JOIN TENANTS t ON t.id = bp.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                 INNER JOIN STOREFRONT_SETTINGS ss ON ss.tenant_id = bp.tenant_id AND ss.storefront_status = 'ACTIVE' AND ss.status = 'A'
                 WHERE bp.approval_status = 'APPROVED' AND bp.publication_status = 'PUBLISHED' AND bp.status = 'A'
                 ORDER BY bp.id DESC LIMIT 1000"
            )->queryAll();
            foreach ($businesses as $row) {
                $slug = trim((string) ($row['business_slug'] ?? ''));
                if ($slug !== '') {
                    $urls[] = $origin . '/store/' . rawurlencode($slug);
                }
            }

            $promotions = $db->createCommand(
                "SELECT pp.id
                 FROM PROMOTIONAL_POSTS pp
                 INNER JOIN BUSINESS_PROFILES bp ON bp.tenant_id = pp.tenant_id
                    AND bp.approval_status = 'APPROVED' AND bp.publication_status = 'PUBLISHED' AND bp.status = 'A'
                 INNER JOIN TENANTS t ON t.id = pp.tenant_id AND t.tenant_status = 'ACTIVE' AND t.status = 'A'
                 INNER JOIN STOREFRONT_SETTINGS ss ON ss.tenant_id = pp.tenant_id AND ss.storefront_status = 'ACTIVE' AND ss.status = 'A'
                 WHERE pp.publication_status = 'PUBLISHED'
                   AND pp.published_on <= CURRENT_TIMESTAMP
                   AND (pp.valid_until IS NULL OR pp.valid_until >= CURRENT_TIMESTAMP)
                   AND pp.status = 'A'
                 ORDER BY pp.id DESC LIMIT 1000"
            )->queryAll();
            foreach ($promotions as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $urls[] = $origin . '/promotions/' . $id;
                }
            }
        } catch (Throwable) {
            // Fall back to static indexable routes if DB is unavailable.
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($urls as $loc) {
            $xml[] = '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
        }
        $xml[] = '</urlset>';

        return $responses->createResponse(200)
            ->withHeader('Content-Type', 'application/xml; charset=utf-8')
            ->withBody($streams->createStream(implode("\n", $xml)));
    }

    private function respond(
        array $resArr,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        $status = $resArr['status'] ?? 'EXCEPTION';
        $httpStatus = match ($status) {
            'SUCCESS' => 200,
            'FAILED' => 400,
            default => 500,
        };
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
