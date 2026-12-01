# 01 — Production Overview

## 1. Platform Summary

**BBG (Business Management & Marketplace Platform)** serves three distinct surfaces from a single canonical origin (`https://bbg.bavdhancitizensforum.org/`):

1. **Public Marketplace** (`/`, `/businesses`, `/products`, `/promotions`, `/about`) — public discovery of verified businesses, products, and promotional offers.
2. **Merchant Storefronts** (`/store/:businessSlug/...`) — dedicated per-merchant storefronts with catalogue, reviews, WhatsApp enquiry routing, and customer authentication.
3. **Business & Platform Workspaces** (`/dashboard/...`, `/workspace`, `/business/subscriptions`) — multi-tenant business management (catalogue, orders, enquiries, promotions, team, subscriptions, PAN compliance) and Platform Admin governance (approvals, subscriptions, PAN verification, moderation, plans, categories).

## 2. Verified Technology Stack

| Layer | Verified Implementation | Source Evidence |
|---|---|---|
| Frontend | Angular 22 (`@angular/build:application`), TypeScript, SCSS, PWA (`manifest.webmanifest`, `sw.js`) | `frontend/angular.json`, `frontend/package.json` |
| Backend | Yii 3 REST API, PHP 8.4 (`ext-openssl`, `ext-curl`, `ext-filter`, `yiisoft/db-mysql`, `firebase/php-jwt`, `aws/aws-sdk-php`) | `backend/composer.json`, `backend/config/common/routes.php` |
| Database | MySQL 8.4, InnoDB, `utf8mb4`, 84 verified tables in `bbg` | `docker-compose.yml`, `backend/database/PRODUCTION_DATABASE_GUIDE.md` |
| Web Server | Nginx (reverse proxy + Angular SPA static host) | `docker/nginx/prod.conf` |
| Media Storage | AWS S3 (`ap-south-1`, private presigned URLs) | `backend/src/Utils/AwsS3Storage.php`, `.env.example` |
| Containerization | Docker + Docker Compose (`docker-compose.prod.yml`) | `docker-compose.prod.yml`, `docker/frontend/Dockerfile.prod`, `docker/php/Dockerfile.prod` |

## 3. Production Host & External Values Status

| Parameter | Status |
|---|---|
| Canonical URL | Confirmed: `https://bbg.bavdhancitizensforum.org/` |
| Hosting provider / VM / IP / Load Balancer | **Pending confirmation** |
| DNS provider | **Pending confirmation** |
| Managed MySQL endpoint vs container-managed DB | **Pending confirmation** (`docker-compose.prod.yml` supports external DB by default and optional `--profile local-db`) |
| Production TLS certificate issuer | **Pending confirmation** (Let's Encrypt / Certbot configured as baseline in `docker/nginx/prod.conf`) |
| Social OAuth production credentials (Google/Facebook/Instagram/Apple) | **Pending confirmation** |
