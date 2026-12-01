# 13 — Backup & Disaster Recovery

## 1. Proposed Backup Policy *(Pending Owner Approval)*

| Parameter | Proposed Target |
|---|---|
| Full Daily Backup | Daily at 02:00 IST via `./deploy/backup-db.sh` (or RDS automated snapshots) |
| Point-in-Time Recovery | MySQL binary logging (`binlog_format=ROW`, 7-day retention) |
| Retention | 14 daily, 8 weekly, 6 monthly encrypted backups in off-server S3 bucket |
| Proposed RPO | **15 minutes** (with binlog/RDS PITR) or **24 hours** (daily dump only) — *Pending owner approval* |
| Proposed RTO | **60 minutes** — *Pending owner approval* |
| Restore Drill Frequency | Monthly restore test into an isolated non-production MySQL instance |

## 2. Verified Backup & Restore Scripts

- **Backup:** [`deploy/backup-db.sh`](../../deploy/backup-db.sh)
  ```bash
  DB_HOST=<PROD_DB_HOST> MYSQL_DATABASE=bbg MYSQL_USER=bbg_backup MYSQL_PASSWORD='<SECRET>' ./deploy/backup-db.sh
  ```
- **Restore (staging/DR target only):** [`deploy/restore-db.sh`](../../deploy/restore-db.sh)
  ```bash
  DB_HOST=<DR_DB_HOST> MYSQL_DATABASE=bbg MYSQL_USER=bbg_migrator MYSQL_PASSWORD='<SECRET>' ./deploy/restore-db.sh ./backups/bbg_YYYYMMDD_HHMMSS.sql.gz
  ```

## 3. Critical Secret Backup

Because `BUSINESS_TAX_IDENTIFIERS.pan_number_encrypted` is encrypted with `PAN_ENCRYPTION_KEY`, losing `PAN_ENCRYPTION_KEY` makes all stored PAN records unrecoverable. Maintain redundant, access-controlled backups of `PAN_ENCRYPTION_KEY` and `PAN_HMAC_KEY` in the production secret manager separately from database dumps.

## 4. Backup & Restore Flow

```mermaid
flowchart LR
    ProdDB["Production MySQL 8.4"] -->|"mysqldump --single-transaction"| Gzip["Compressed SQL (.sql.gz)"]
    Gzip -->|"SSE-KMS Encrypted Upload"| BackupS3["Off-Server Backup S3 Bucket"]
    BackupS3 -->|"Monthly Drill / DR"| Restore["deploy/restore-db.sh"]
    Restore --> Verify["Verify Table Count (84) & Smoke Queries"]
```
