# 03 — Architecture & Deployment Topology

## 1. Production Architecture Principles

- **Single Canonical Origin:** `https://bbg.bavdhancitizensforum.org/` serves both the Angular 22 SPA and the Yii 3 `/api/v1/*` REST API via Nginx, eliminating cross-origin cookie issues (`SameSite=Lax`, `HttpOnly`, `Secure`).
- **Network Isolation:** Only Nginx binds public ports `80` and `443`. PHP-FPM (`php:9000`) and MySQL (`3306`) remain strictly on private/internal networks.
- **Preserved Backend Seven-Layer Design:** `InDto` → `Controller` → `Versioned Services (V1)` → `Core Services` → `DAO` → `Utils` (`Models` legacy/reference only), returning the `$resArr` envelope (`status`, `msgArr`, `data`).

## 2. Deployment Topology

```mermaid
flowchart LR
    User["Browser / PWA Client"] -->|HTTPS 443| Nginx["Nginx Reverse Proxy & SPA Host\n(docker/frontend/Dockerfile.prod)"]
    Nginx -->|"Static Assets & SPA Fallback\n(/, /businesses, /store/*, /dashboard/*)"| Static["Angular 22 Static Bundle\n(/usr/share/nginx/html)"]
    Nginx -->|"FastCGI /api/v1/*\n(no-store)"| PHP["Yii 3 PHP 8.4-FPM\n(docker/php/Dockerfile.prod)"]
    PHP -->|"PDO MySQL (utf8mb4)"| DB["MySQL 8.4 (InnoDB)\nManaged RDS or local-db profile"]
    PHP -->|"Presigned PutObject / GetObject\n& headObject"| S3["AWS S3 (ap-south-1)\nPrivate Media & PAN Docs"]
    User -->|"Direct Presigned PUT/GET"| S3
```

See detailed diagrams in:
- [`architecture/production-system-context.md`](./architecture/production-system-context.md)
- [`architecture/container-topology.md`](./architecture/container-topology.md)
- [`architecture/request-and-api-flow.md`](./architecture/request-and-api-flow.md)
- [`architecture/deployment-sequence.md`](./architecture/deployment-sequence.md)
