# 17 — Rollback & Recovery Runbook

## 1. Application Rollback (Zero Data Loss)

```mermaid
flowchart LR
    Detect["Smoke Test / Health Failure"] --> CheckoutPrev["1. Checkout Previous Release Tag"]
    CheckoutPrev --> Rebuild["2. Build/Start Previous Images"]
    Rebuild --> Verify["3. Verify /healthz & API Smoke"]
    Verify --> Incident["4. Capture Logs & Root Cause"]
```

```bash
# 1. Switch back to previous known-good release tag
git checkout <PREVIOUS_RELEASE_TAG>

# 2. Rebuild and restart containers (never run `down -v`)
docker compose --env-file .env.prod -f docker-compose.prod.yml up -d --build

# 3. Verify health
docker compose -f docker-compose.prod.yml ps
curl -fsS https://bbg.bavdhancitizensforum.org/healthz
```

## 2. Database Rollback Policy

- Prefer **forward-fix additive migrations** over destructive down-migrations in production.
- Only restore from the pre-deployment backup (`./deploy/restore-db.sh <backup.sql.gz>`) if a schema/data corruption event occurs and the owner approves restoring to the pre-deploy checkpoint.
- Always put Nginx in maintenance mode (or stop `php`) before restoring the database so no partial writes occur during restore.
