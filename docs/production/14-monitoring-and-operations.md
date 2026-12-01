# 14 — Monitoring & Operations

## 1. Health Checks & Log Streams

| Component | Health Check | Log Destination |
|---|---|---|
| Nginx | `GET /healthz` (`200 ok`) | Container stdout/stderr (`json-file`, `10m x 5`) |
| PHP-FPM | FastCGI `/ping` (`Dockerfile.prod` `HEALTHCHECK`) | `error_log = /proc/self/fd/2` + `backend/runtime/logs/` |
| Backend Admin Health | `POST /api/v1/admin/health/summary` (Platform Admin `admin.view`) | Standard `$resArr` (no secrets exposed) |
| MySQL 8.4 | `mysqladmin ping` (if container-managed) or cloud RDS metrics | Slow query log & error log |

## 2. Recommended Alerts *(External Setup Required)*

- HTTP 5xx rate `> 1%` over 5 minutes on `https://bbg.bavdhancitizensforum.org/`.
- External uptime probe failure on `https://bbg.bavdhancitizensforum.org/healthz`.
- Host disk utilization `> 80%` (critical at `90%`).
- TLS certificate expiry `< 21 days`.
- Nightly database backup job failure or zero-byte backup file.

## 3. Operational Incident Runbooks

| Incident | Immediate Triage | Recovery Action |
|---|---|---|
| Frontend unavailable (`502`/`503`) | `docker compose -f docker-compose.prod.yml ps` and `logs --tail=100 nginx` | Verify `nginx` container healthy and TLS certs mounted; restart `nginx`. |
| Backend API `502 Bad Gateway` | `docker compose -f docker-compose.prod.yml logs --tail=100 php` | Verify `php:9000` listening and env vars valid; restart `php` container. |
| Database unavailable / connection exhaustion | Check MySQL reachability, `SHOW PROCESSLIST`, `max_connections` | Kill idle long-running queries or scale DB instance; verify `DB_HOST`/`DB_USER`. |
| Disk full | `df -h` and `docker system df` | Prune old rotated backups/unused images (`docker image prune -f` — **never** `volume prune`). |
| S3 upload failure (`403`/`500`) | Check `php` logs for `AwsS3Storage` errors & verify server clock (`date -u`) | Verify IAM role/keys, bucket name, and S3 CORS for `https://bbg.bavdhancitizensforum.org`. |
| Expired TLS certificate | `openssl s_client -connect bbg.bavdhancitizensforum.org:443 -servername bbg.bavdhancitizensforum.org` | Run `certbot renew` and `docker compose -f docker-compose.prod.yml exec nginx nginx -s reload`. |
