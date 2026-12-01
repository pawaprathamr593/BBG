# Deployment Sequence

```mermaid
sequenceDiagram
    participant Ops as Release Operator
    participant DB as Production MySQL
    participant Host as Production Host (Docker)
    participant Site as bbg.bavdhancitizensforum.org

    Ops->>DB: 1. Run deploy/backup-db.sh
    DB-->>Ops: Verified .sql.gz backup
    Ops->>Host: 2. Checkout release tag & verify .env.prod
    Ops->>DB: 3. Apply approved additive migrations (if any)
    Ops->>Host: 4. docker compose -f docker-compose.prod.yml up -d --build
    Ops->>Site: 5. Run smoke tests (/healthz, SPA, /api/v1/marketplace/home/get)
    alt Smoke Test Fails
        Ops->>Host: 6a. Checkout previous tag & up -d --build
    else Smoke Test Passes
        Ops-->>Ops: 6b. Monitor logs & error rate for 30 min
    end
```
