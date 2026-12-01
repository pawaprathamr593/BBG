# 07 — Database Production Guide (MySQL 8.4)

## 1. Verified Schema State

- **Engine:** MySQL `8.4`, `InnoDB`, `utf8mb4`
- **Configured Database Name:** `bbg` (`backend/config/common/params.php` & `.env.example`)
- **Verified Table Count (local `bbg-mysql`):** **84 tables** (see [`reference/database-schema-inventory.md`](./reference/database-schema-inventory.md) and [`backend/database/PRODUCTION_DATABASE_GUIDE.md`](../../backend/database/PRODUCTION_DATABASE_GUIDE.md))
- **Latest Full Dump:** `backend/database/dumps/bbg_full_dump_20261130.sql` (84 `CREATE TABLE` statements + seed/dev data)
- **Live Production DB Verification:** **NOT VERIFIED** (no live production DB access; pending infrastructure provisioning)

## 2. Schema & Migration Conventions

- **Mandatory 5 Audit Columns:** `status` (`'A'` active / `'Z'` soft-deleted), `created_by`, `created_on`, `updated_by`, `updated_on`. Do not add `deleted_at`.
- **Foreign-Key Policy:** Logical relationships enforced by application/DAO layer (preserving existing schema convention; physical FK rollout requires explicit owner approval).
- **Dormant Tables:** `BUSINESS_APPLICATIONS`, `BUSINESS_APPLICATION_DOCUMENTS`, and `BUSINESS_APPLICATION_REVIEWS` exist from an earlier migration and remain unused by active onboarding (`BUSINESS_PROFILES` + `BUSINESS_TAX_IDENTIFIERS` + `BUSINESS_PAN_DOCUMENTS` are active).

## 3. Production Database User Privileges (Least Privilege)

Create separate accounts for runtime vs migrations:

```sql
-- Application runtime user (no DDL/DROP/SUPER)
CREATE USER 'bbg_app'@'%' IDENTIFIED BY '<SET_IN_PRODUCTION_SECRET_MANAGER>';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON bbg.* TO 'bbg_app'@'%';

-- Migration user (controlled release window only)
CREATE USER 'bbg_migrator'@'%' IDENTIFIED BY '<SET_IN_PRODUCTION_SECRET_MANAGER>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, EXECUTE ON bbg.* TO 'bbg_migrator'@'%';

-- Backup user (read-only)
CREATE USER 'bbg_backup'@'%' IDENTIFIED BY '<SET_IN_PRODUCTION_SECRET_MANAGER>';
GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER ON bbg.* TO 'bbg_backup'@'%';
FLUSH PRIVILEGES;
```

## 4. Safe Production Migration Procedure

1. Take a pre-migration backup (`./deploy/backup-db.sh`).
2. Review additive SQL migration files in `backend/database/migrations/` on staging first.
3. Apply approved additive migration with the migration user (`mysql -h <PROD_HOST> -u bbg_migrator -p bbg < backend/database/migrations/<file>.sql`).
4. Verify table/index creation via `INFORMATION_SCHEMA`.
5. Never run destructive `DROP TABLE` / `TRUNCATE` statements in production releases.
