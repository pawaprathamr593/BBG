# 09 — Nginx Configuration Guide

**Production Config File:** [`docker/nginx/prod.conf`](../../docker/nginx/prod.conf)  
**Server Name:** `bbg.bavdhancitizensforum.org`

## 1. Routing Rules Summary

| Location | Behavior | Cache Policy |
|---|---|---|
| `= /healthz` | Returns `200 ok` for container/LB health probes | `access_log off` |
| `^~ /.well-known/acme-challenge/` | Serves Certbot HTTP-01 challenges on port 80 | Default |
| `~ /\.(?!well-known)` | Denies `.env`, `.git`, and hidden files (`403`) | `access_log off` |
| `^~ /api/` | FastCGI proxy to `php:9000` (`/var/www/html/public/index.php`), `HTTPS on`, forwarded headers | `no-store, no-cache, must-revalidate, private` |
| `~* ^/(index\.html\|sw\.js\|manifest\.webmanifest)$` | Serves SPA shell & PWA files without caching | `no-cache, no-store, must-revalidate` |
| `~* \.(js\|css\|png\|jpg\|jpeg\|webp\|svg\|ico\|woff2?)$` | Serves hashed Angular bundles & static assets | `public, max-age=31536000, immutable` |
| `/` | Angular SPA fallback (`try_files $uri $uri/ /index.html;`) | Inherits `/index.html` no-cache |

## 2. Security & Limits

- `server_tokens off;`
- `client_max_body_size 16m;` (matches PHP `upload_max_filesize=16M`)
- `TLSv1.2 TLSv1.3` only; `http2 on;`
- Security headers: `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`.
- API requests **never** fall through to `index.html`, and frontend deep links (`/store/acme/products`, `/dashboard/business-approval`) **never** hit PHP.

## 3. Validation Command

```bash
docker run --rm -v "$(pwd)/docker/nginx/prod.conf:/etc/nginx/conf.d/default.conf:ro" nginx:1.27-alpine nginx -t
```
*(Note: `nginx -t` requires the TLS cert files mounted at `/etc/letsencrypt/live/bbg.bavdhancitizensforum.org/` on the target host, or a temporary self-signed cert during offline CI validation.)*
