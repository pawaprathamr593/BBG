# 04 — Domain, DNS & HTTPS Specification

**Canonical Production URL:** `https://bbg.bavdhancitizensforum.org/`

## 1. DNS Requirements

| Field | Value / Requirement |
|---|---|
| Hostname | `bbg.bavdhancitizensforum.org` |
| Record Type | `A` (pointing to production server IPv4) or `CNAME` (pointing to load balancer DNS name) |
| Target IP / Load Balancer | **Pending confirmation** |
| DNS Provider | **Pending confirmation** |
| TTL | `300` seconds during cutover; `3600` seconds after stabilization |
| Additional API Subdomain | **Not required** — frontend uses same-origin `apiBaseUrl: ''` (`/api/v1/*`) |

### Verification Commands (Post-DNS Change)
```bash
dig +short bbg.bavdhancitizensforum.org A
dig +short bbg.bavdhancitizensforum.org CNAME
```

## 2. HTTPS & TLS Configuration

- **Protocols:** `TLSv1.2` and `TLSv1.3` only (`docker/nginx/prod.conf`).
- **Certificate Issuance:** Let's Encrypt via Certbot (`/.well-known/acme-challenge/` webroot served on port 80) or managed load-balancer ACM certificate (**Pending confirmation**).
- **Certificate Mount:** Read-only `/etc/letsencrypt:/etc/letsencrypt:ro` in `docker-compose.prod.yml`.
- **HTTP-to-HTTPS Redirect:** Port 80 returns `301 https://bbg.bavdhancitizensforum.org$request_uri` for all non-ACME, non-`/healthz` paths.
- **Renewal Monitoring:** Schedule `certbot renew --quiet` twice daily via systemd timer/cron with reload hook (`docker compose -f docker-compose.prod.yml exec nginx nginx -s reload`) and alert if certificate expires in `< 21 days`.
- **HSTS Policy:** Do **not** enable `includeSubDomains` or `preload` until all sibling subdomains under `bavdhancitizensforum.org` are confirmed HTTPS-only. Start with `max-age=300` during initial rollout before raising to `31536000`.

## 3. Canonical URL & Cookie Alignment

- `AUTH_REFRESH_COOKIE_SECURE=true`
- `AUTH_REFRESH_COOKIE_SAMESITE=Lax`
- `AUTH_REFRESH_COOKIE_DOMAIN=bbg.bavdhancitizensforum.org`
- `CORS_ALLOWED_ORIGINS=https://bbg.bavdhancitizensforum.org`
- `AUTH_SOCIAL_ALLOWED_ORIGINS=https://bbg.bavdhancitizensforum.org`
