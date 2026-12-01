# 15 — Performance & Capacity Planning

## 1. Verified Application Performance Baseline

- **Frontend Production Bundle (verified `ng build`):**
  - Initial total: `543.62 kB` raw / `127.32 kB` estimated transfer size.
  - Lazy-loaded feature chunks: 40+ lazy chunks (`dashboard-module`, `storefront-product-detail`, `catalogue`, `marketplace-home`, `business-registration`, etc.).
- **Backend Runtime:**
  - PHP 8.4-FPM with OPcache enabled (`opcache.validate_timestamps=0`, `128 MB` memory, `10,000` files).
  - Server-side pagination across marketplace, storefront, and workspace endpoints.

## 2. Proposed Baseline Capacity *(Pending Real Workload Benchmarks)*

| Resource | Proposed Starter Production Sizing |
|---|---|
| App Host (Nginx + PHP-FPM) | 2 vCPU, 4 GB RAM, 40 GB SSD |
| Database (MySQL 8.4) | 2 vCPU, 4 GB RAM, 50 GB SSD (managed RDS preferred) |
| PHP-FPM `pm.max_children` | `20`–`30` (assuming ~60–80 MB peak per worker) |
| MySQL `max_connections` | `150` |

## 3. Pre-Launch Load-Testing Plan

Before scaling announcements, run a controlled load test against **staging** (never production) measuring:
1. Public Marketplace Home & Product Directory p50/p95/p99 latency under 50–100 concurrent users.
2. Auth login/refresh throughput and DB connection pool headroom.
3. Presigned S3 upload URL generation under concurrent merchant uploads.
4. `EXPLAIN` query plans on `PRODUCTS`, `BUSINESS_PROFILES`, `PROMOTIONAL_POSTS`, and `BUSINESS_TAX_IDENTIFIERS`.
