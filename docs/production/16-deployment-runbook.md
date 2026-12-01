# 16 — Deployment Runbook

**Target:** `https://bbg.bavdhancitizensforum.org/`  
**Prerequisite:** Explicit owner approval, DNS pointing to host, TLS certificate issued, and production secrets provisioned.

## Step-by-Step Deployment

1. **Take Pre-Deployment Backup**
   ```bash
   ./deploy/backup-db.sh
   ```
2. **Pull Approved Release Tag**
   ```bash
   git fetch --tags
   git checkout <RELEASE_TAG>
   ```
3. **Verify Production Environment File** (outside repo, `chmod 600 .env.prod`)
   - Confirm `APP_ENV=prod`, `APP_DEBUG=false`, `AUTH_REFRESH_COOKIE_SECURE=true`, `CORS_ALLOWED_ORIGINS=https://bbg.bavdhancitizensforum.org`, `PAN_ENCRYPTION_KEY`, `PAN_HMAC_KEY`, `AWS_S3_BUCKET`, and DB credentials.
4. **Validate Compose Configuration**
   ```bash
   docker compose --env-file .env.prod -f docker-compose.prod.yml config --quiet
   ```
5. **Apply Approved Additive Database Migrations (if any)**
   ```bash
   MYSQL_PWD="$MIGRATOR_PASSWORD" mysql --protocol=tcp -h "$DB_HOST" -u bbg_migrator "$MYSQL_DATABASE" < backend/database/migrations/<migration>.sql
   ```
6. **Build & Start Production Containers**
   ```bash
   docker compose --env-file .env.prod -f docker-compose.prod.yml build
   docker compose --env-file .env.prod -f docker-compose.prod.yml up -d
   ```
7. **Run Post-Deploy Smoke Tests**
   Follow [`18-production-validation-and-smoke-tests.md`](./18-production-validation-and-smoke-tests.md).
