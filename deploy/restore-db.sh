#!/usr/bin/env bash
set -euo pipefail

# Parameterized MySQL restore script for BBG (for verified non-production or approved DR target).
# Usage: ./deploy/restore-db.sh <path-to-backup.sql-or-.sql.gz>

if [[ $# -ne 1 ]]; then
  echo "Usage: $0 <backup-file.sql|backup-file.sql.gz>" >&2
  exit 1
fi

BACKUP_FILE="$1"
DB_PORT="${DB_PORT:-3306}"

: "${DB_HOST:?DB_HOST is required}"
: "${MYSQL_DATABASE:?MYSQL_DATABASE is required}"
: "${MYSQL_USER:?MYSQL_USER is required}"
: "${MYSQL_PASSWORD:?MYSQL_PASSWORD is required}"

if [[ ! -f "${BACKUP_FILE}" ]]; then
  echo "Backup file not found: ${BACKUP_FILE}" >&2
  exit 1
fi

if [[ "${BACKUP_FILE}" == *.gz ]]; then
  gunzip -c "${BACKUP_FILE}" | MYSQL_PWD="${MYSQL_PASSWORD}" mysql --protocol=tcp -h "${DB_HOST}" -P "${DB_PORT}" -u "${MYSQL_USER}" "${MYSQL_DATABASE}"
else
  MYSQL_PWD="${MYSQL_PASSWORD}" mysql --protocol=tcp -h "${DB_HOST}" -P "${DB_PORT}" -u "${MYSQL_USER}" "${MYSQL_DATABASE}" < "${BACKUP_FILE}"
fi

echo "Restore completed from ${BACKUP_FILE} into ${MYSQL_DATABASE}@${DB_HOST}."
