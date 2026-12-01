# 11 — Security Hardening Checklist

## 1. Infrastructure Hardening
- [ ] SSH key-only authentication, root SSH login disabled, host firewall (`ufw`/Security Group) allowing only TCP `80`, `443`, and restricted SSH.
- [ ] Only Nginx container exposes ports `80`/`443`; PHP-FPM (`9000`) and MySQL (`3306`) are internal-only.
- [ ] PHP-FPM runs as non-root `www-data` (`docker/php/Dockerfile.prod`).
- [ ] Docker socket (`/var/run/docker.sock`) is never mounted into application containers.
- [ ] NTP / `chrony` time synchronization active (required for JWT `exp`/`iat` and AWS SigV4 presigned URLs).

## 2. Application Security
- [ ] `APP_ENV=prod` and `APP_DEBUG=false` verified; PHP `display_errors=Off`, `expose_php=Off`.
- [ ] Refresh cookies enforced with `HttpOnly`, `Secure=true`, `SameSite=Lax`, scoped to `bbg.bavdhancitizensforum.org`.
- [ ] `CorsMiddleware` allowlist restricted to `https://bbg.bavdhancitizensforum.org` (no `localhost` origins in `prod`).
- [ ] Parameterized SQL enforced across all DAOs (`BusinessDao`, `AdminDao`, `PanDao`, `SubscriptionDao`, etc.).
- [ ] Multi-tenant isolation verified: `tenant_id` ownership and RBAC permissions enforced server-side on every tenant read/write.
- [ ] Platform Admin routes gated by `AdminServices::platformContext` (`business.view`, `business.approve`, `subscription.approve`, `admin.view`, etc.).
- [ ] **Action Required (AUD-12):** Configure Nginx `limit_req_zone` or cloud WAF rate limiting on `/api/v1/auth/*` endpoints before public launch.

## 3. Data Privacy & PAN Protection
- [ ] PAN numbers encrypted at rest with AES-256-GCM (`PanCrypto.php`) and fingerprinted with HMAC-SHA256; zero plaintext fallback.
- [ ] Ordinary API responses return masked PAN (`pan_masked`); full PAN decryption restricted to authorized Platform Admins (`business.approve` + explicit `include_full_pan: true`).
- [ ] PAN documents uploaded to private S3 prefix `tenants/{tenantId}/pan/*`, verified with `headObject` + magic bytes (JPG/PNG/WEBP/PDF, max 5MB), accessed only via 10-minute presigned URLs.
- [ ] S3 bucket `BlockPublicAcls` and `BlockPublicPolicy` confirmed enabled on production bucket.
- [ ] Service worker (`frontend/public/sw.js`) bypasses `/api/` and never caches private responses.
