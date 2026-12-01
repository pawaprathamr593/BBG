# 06 — Backend Production Guide (Yii 3 / PHP 8.4)

## 1. Runtime & Extensions

- **Runtime:** PHP `8.4-fpm` (`docker/php/Dockerfile.prod`)
- **Required Extensions (verified from `backend/composer.json` and source):**
  `pdo_mysql`, `openssl`, `curl`, `filter`, `mbstring`, `intl`, `gd`, `zip`, `bcmath`, `opcache`
- **Production Dependency Install:**
  ```bash
  cd backend
  composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader
  ```
- **PHP Production Hardening (`99-bbg-production.ini`):**
  `expose_php=Off`, `display_errors=Off`, `log_errors=On`, `error_log=/proc/self/fd/2`, `memory_limit=256M`, `max_execution_time=30`, `upload_max_filesize=16M`, `post_max_size=20M`, `date.timezone=Asia/Kolkata`, `opcache.validate_timestamps=0`.

## 2. API Architecture & Contract

- **Base Path:** `/api/v1/*` (`backend/config/common/routes.php` — 186 registered routes)
- **Seven-Layer Architecture:** `InDto` → `Controller` → `Versioned Services (V1)` → `Core Services` → `DAO` → `Utils`
- **Response Contract:** Every endpoint returns `{ "status": "SUCCESS" | "FAILED" | "EXCEPTION", "msgArr": [...], "data": ... }` with HTTP `200`, `400`, or `500`.

## 3. Authentication, RBAC & Multi-Tenant Isolation

- **Access Token:** HS256 JWT signed with `AUTH_ACCESS_TOKEN_SECRET`, TTL `900s` (`AuthTokenService`).
- **Refresh Token:** Rotating `HttpOnly`, `Secure` (prod), `SameSite=Lax` cookie; one-way hashed in `USER_SESSIONS`.
- **Tenant Isolation:** Core services verify authenticated `user_id` from verified JWT, check tenant membership and permission via `TenantDao` / `requireTenantPermission`, and scope all DAO queries by `tenant_id` and `status = 'A'`.
- **Platform Admin Isolation:** `AdminServices::platformContext` enforces platform-scoped RBAC permissions (`business.view`, `business.approve`, `subscription.approve`, `admin.view`, etc.); tenant roles cannot elevate to platform admin.

## 4. S3 Storage & PAN Encryption

- **S3 Adapter (`AwsS3Storage.php`):** Uses AWS SDK default credential provider chain (prefer IAM instance/task role in production over static keys), generates presigned `PutObject`/`GetObject` URLs (`AWS_S3_URL_TTL_MINUTES=10`), and verifies uploaded objects via `headObject` + `getObjectPrefix` magic bytes.
- **PAN Compliance (`PanCrypto.php`):** AES-256-GCM authenticated encryption (`PAN_ENCRYPTION_KEY`) + keyed HMAC-SHA256 fingerprint (`PAN_HMAC_KEY`), with **no plaintext fallback**. Full PAN decryption is restricted to authorized Platform Admin verification (`business.approve`).

## 5. Verification Commands

```bash
cd backend
find src config -type f -name '*.php' -print0 | xargs -0 -n1 php -l
./vendor/bin/codecept run Unit
```
