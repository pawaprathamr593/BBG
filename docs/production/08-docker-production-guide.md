# 08 — Docker Production Guide

## 1. Production vs Development Separation

| Aspect | Development (`docker-compose.yml`) | Production (`docker-compose.prod.yml`) |
|---|---|---|
| Frontend | `node:26-bookworm-slim` running `ng serve` on `4200` | Multi-stage `node:22.14-bookworm-slim` → `nginx:1.27-alpine` static build |
| Backend | `bbc-php:8.4` with host bind-mount & `APP_DEBUG=true` | `docker/php/Dockerfile.prod` (`php:8.4-fpm-bookworm`, OPcache, `--no-dev`, `www-data`, `APP_DEBUG=false`) |
| Database | Local MySQL `8.4` + `phpmyadmin` on `8081` | External managed MySQL `8.4` by default (optional `--profile local-db`, no public port, no phpMyAdmin) |
| Public Ports | `8080`, `8081`, `4200` | Only `80` and `443` on `nginx` |

## 2. Production Container Operations

```bash
# Validate Compose file (requires production env vars loaded)
docker compose -f docker-compose.prod.yml config --quiet

# Build immutable production images
docker compose -f docker-compose.prod.yml build

# Start with managed external MySQL
docker compose -f docker-compose.prod.yml up -d

# Start with container-managed MySQL (only if not using managed RDS)
docker compose -f docker-compose.prod.yml --profile local-db up -d

# Inspect health & logs
docker compose -f docker-compose.prod.yml ps
docker compose -f docker-compose.prod.yml logs -f --tail=100 nginx php

# Graceful restart / reload Nginx after TLS cert renewal
docker compose -f docker-compose.prod.yml exec nginx nginx -t
docker compose -f docker-compose.prod.yml exec nginx nginx -s reload

# Stop services safely (never run `down -v` in production!)
docker compose -f docker-compose.prod.yml stop
```
