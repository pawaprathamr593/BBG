#!/usr/bin/env bash
set -euo pipefail

# Parameterized MySQL backup script for BBG.
# Required env vars: DB_HOST, DB_PORT (optional, default 3306), MYSQL_DATABASE, MYSQL_USER, MYSQL_PASSWORD
# Optional env var: BACKUP_DIR (default ./backups)

BACKUP_DIR="${BACKUP_DIR:-./backups}"
DB_PORT="${DB_PORT:-3306}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
OUT_FILE="${BACKUP_DIR}/bbg_${TIMESTAMP}.sql.gz"

: "${DB_HOST:?DB_HOST is required}"
: "${MYSQL_DATABASE:?MYSQL_DATABASE is required}"
: "${MYSQL_USER:?MYSQL_USER is required}"
: "${MYSQL_PASSWORD:?MYSQL_PASSWORD is required}"

mkdir -p "${BACKUP_DIR}"
MYSQL_PWD="${MYSQL_PASSWORD}" mysqldump \
  --protocol=tcp \
  -h "${DB_HOST}" \
  -P "${DB_PORT}" \
  -u "${MYSQL_USER}" \
  --no-tablespaces \
  --single-transaction \
  --routines \
  --triggers \
  --events \
  --set-gtid-purged=OFF \
  "${MYSQL_DATABASE}" | gzip -9 > "${OUT_FILE}"

echo "Backup created: ${OUT_FILE}"
