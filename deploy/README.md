# BBG Deployment Guide (Local & AWS)

This repository supports **local development**, **local production preview**, and **AWS server deployment** using the same codebase and environment-driven Docker Compose + Nginx configuration.

---

## 1. Local Development

Uses hot-reloading Angular (`:4200`), Nginx + PHP-FPM (`:8080`), MySQL 8.4, and phpMyAdmin (`:8081`).

```bash
cp .env.example .env
# Edit .env and fill secrets (openssl rand -hex 32)
docker compose up -d
```

- Frontend: `http://localhost:4200`
- Backend API: `http://localhost:8080`

---

## 2. Local Production Preview (Docker Prod Stack)

Tests the exact production Angular bundle + Nginx reverse proxy + hardened PHP-FPM container locally over HTTP:

```bash
cp .env.prod.example .env.prod
# In .env.prod set:
#   APP_DOMAIN=_
#   DB_HOST=mysql
#   AUTH_REFRESH_COOKIE_SECURE=false
#   CORS_ALLOWED_ORIGINS=http://localhost
#   AUTH_SOCIAL_ALLOWED_ORIGINS=http://localhost
docker compose --env-file .env.prod -f docker-compose.prod.yml --profile local-db up -d --build
```

- App & API (same-origin): `http://localhost`
- Health probe: `http://localhost/healthz`

---

## 3. AWS Server Deployment (EC2 + RDS or Container MySQL)

### Option A: AWS EC2 with Domain + Let's Encrypt TLS
1. Point your domain DNS `A` record to the EC2 public IP and open security group ports `80` and `443`.
2. Issue Let's Encrypt certificates on the host (e.g., `/etc/letsencrypt/live/<APP_DOMAIN>/fullchain.pem`).
3. Create `.env.prod` from `.env.prod.example`:
   - `APP_DOMAIN=bbg.bavdhancitizensforum.org`
   - `DB_HOST=<your-rds-endpoint>` (or `mysql` with `--profile local-db`)
   - `AUTH_REFRESH_COOKIE_SECURE=true`
   - `CORS_ALLOWED_ORIGINS=https://bbg.bavdhancitizensforum.org`
   - `AUTH_SOCIAL_ALLOWED_ORIGINS=https://bbg.bavdhancitizensforum.org`
   - `AWS_S3_BUCKET` & `AWS_DEFAULT_REGION` (attach an EC2 IAM role or supply `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY`)
4. Start the stack:
   ```bash
   docker compose --env-file .env.prod -f docker-compose.prod.yml up -d --build
   ```
   Nginx automatically detects `/etc/letsencrypt/live/${APP_DOMAIN}/fullchain.pem` and enables HTTPS (`443`) + HTTP->HTTPS redirect (`80`).

### Option B: AWS EC2 Behind an Application Load Balancer (ALB)
1. Terminate HTTPS on the ALB (ACM certificate) and forward port `80` to EC2 port `80` with health check `/healthz`.
2. In `.env.prod`, set `APP_DOMAIN=_` (or your domain without local Let's Encrypt certs), `AUTH_REFRESH_COOKIE_SECURE=true`, and your `https://` `CORS_ALLOWED_ORIGINS` / `AUTH_SOCIAL_ALLOWED_ORIGINS`.
3. Run `docker compose --env-file .env.prod -f docker-compose.prod.yml up -d --build` (Nginx starts in HTTP mode cleanly).

---

## 4. Database Backups & Restore
- Backup: `./deploy/backup-db.sh`
- Restore: `./deploy/restore-db.sh`
