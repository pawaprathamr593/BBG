# Docker Service Inventory (`docker-compose.prod.yml`)

| Service | Image / Dockerfile | Ports | Networks | Health Check | Notes |
|---|---|---|---|---|---|
| `nginx` | `docker/frontend/Dockerfile.prod` (`node:22.14-bookworm-slim` → `nginx:1.27-alpine`) | `80:80`, `443:443` | `bbg-internal` | `wget -qO- http://127.0.0.1/healthz` | Serves Angular 22 static build + proxies `/api/` to `php:9000`; mounts `/etc/letsencrypt:ro` |
| `php` | `docker/php/Dockerfile.prod` (`composer:2.8` → `php:8.4-fpm-bookworm`) | Internal `9000` only | `bbg-internal` | `cgi-fcgi -bind -connect 127.0.0.1:9000` | Runs as `www-data`, OPcache enabled, `APP_ENV=prod`, `APP_DEBUG=false`, `--no-dev` |
| `mysql` *(optional profile `local-db`)* | `mysql:8.4` | Internal `3306` only | `bbg-internal` | `mysqladmin ping` | Disabled by default when using managed external MySQL; persistent volume `bbg_prod_mysql_data` |
