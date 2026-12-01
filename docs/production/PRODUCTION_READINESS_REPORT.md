# BBG Production Readiness Report

**Date:** 2026-11-30  
**Target Domain:** `https://bbg.bavdhancitizensforum.org/`  
**Audited Branch:** `feature/business-onboarding-from-workspace-base`  
**Overall Release Status:** **READY WITH CONDITIONS** *(Application & production container/Nginx configs are prepared and verified locally; live cutover is blocked only on external infrastructure, DNS, TLS, production secrets, S3 bucket policy verification, and auth rate limiting.)*

---

## 1. Executive Summary

BBG's Angular 22 frontend, Yii 3 / PHP 8.4 backend, MySQL 8.4 schema (84 verified tables including PAN compliance), and new production Docker/Nginx configurations are technically prepared for production deployment. No live infrastructure, DNS records, production secrets, or production databases were modified.

## 2. Current Production-Readiness Status

- **Release State:** `READY WITH CONDITIONS`
- **Why not `READY`:** External hosting/DNS/TLS/secrets are not yet provisioned, auth rate-limiting/WAF is not yet configured, S3 production bucket policies/CORS require live AWS verification, and `backend/tests/static_api_contract_check.php` expects 155 POST routes vs 184 currently defined.

## 3. Critical Blockers Before Go-Live

1. **Hosting, DNS & TLS (`AUD-11`):** Provision host/load balancer, configure DNS for `bbg.bavdhancitizensforum.org`, and issue TLS certificates.
2. **Production Secrets (`AUD-05`, `AUD-08`):** Provision `AUTH_ACCESS_TOKEN_SECRET`, `BBG_PUBLIC_ID_SALT`, `PAN_ENCRYPTION_KEY`, `PAN_HMAC_KEY`, `MYSQL_PASSWORD`, and AWS S3 IAM credentials/role in the production secret manager.
3. **Auth Rate Limiting / WAF (`AUD-12`):** Add Nginx `limit_req_zone` or cloud WAF rules on `/api/v1/auth/*`.
4. **S3 Bucket Verification (`AUD-10`):** Confirm Block Public Access and CORS `PUT` origin `https://bbg.bavdhancitizensforum.org` on the production bucket.

## 4. Completed Production-Readiness Changes

- Created production multi-stage frontend image: `docker/frontend/Dockerfile.prod`
- Created production PHP 8.4-FPM image (OPcache, `--no-dev`, `www-data`, hardened `php.ini`): `docker/php/Dockerfile.prod`
- Created production Nginx configuration for `bbg.bavdhancitizensforum.org`: `docker/nginx/prod.conf`
- Created production Compose file (external DB default, optional `--profile local-db`, no public DB/PHP ports, log rotation): `docker-compose.prod.yml`
- Created `.dockerignore` to prevent `.git`, `.env`, local dumps, and `node_modules` from leaking into images.
- Created parameterized DB backup/restore scripts: `deploy/backup-db.sh` and `deploy/restore-db.sh`.
- Created the complete 31-file `docs/production/` documentation suite.

## 5. Verification Summary

| Check | Command | Result |
|---|---|---|
| Production Compose Validation | `docker compose -f docker-compose.prod.yml config --quiet` | **PASSED** (`COMPOSE_PROD_OK`) |
| Shell Script Syntax | `bash -n deploy/backup-db.sh deploy/restore-db.sh` | **PASSED** |
| Frontend Dist Localhost Scan | `grep -rn "localhost:8080\|localhost:4200" frontend/dist/bbg-frontend/browser/` | **PASSED** (`NO_LOCALHOST_IN_DIST`) |
| Frontend Typecheck & Build | `cd frontend && npx tsc --noEmit && npm run build` | **PASSED** (0 errors; `543.62 kB` initial warning) |
| Frontend PAN & Workspace Specs | `npx ng test --no-watch --include ...business-registration-pan.spec.ts --include ...business-workspace.spec.ts` | **PASSED** (11/11 tests) |
| Backend PHP Syntax & Unit Suite | `cd backend && find src config -name '*.php' -exec php -l {} + && ./vendor/bin/codecept run Unit` | **PASSED** (44/44 tests, 127 assertions) |
| Backend Static Route Contract | `php backend/tests/static_api_contract_check.php` | **FAILED** (`Expected 155 unique POST API routes; found 184`) — tracked in `AUD-03` |
| Live DNS / TLS / Prod DB / S3 | N/A | **NOT VERIFIED** (external infrastructure pending) |

## 6. Go-Live & Rollback References

- **Deployment Runbook:** [`16-deployment-runbook.md`](./16-deployment-runbook.md)
- **Rollback Runbook:** [`17-rollback-and-recovery-runbook.md`](./17-rollback-and-recovery-runbook.md)
- **Smoke Tests:** [`18-production-validation-and-smoke-tests.md`](./18-production-validation-and-smoke-tests.md)
- **Pending Decisions:** [`19-known-gaps-and-pending-decisions.md`](./19-known-gaps-and-pending-decisions.md)
- **Final Go-Live Checklist:** [`20-production-readiness-checklist.md`](./20-production-readiness-checklist.md)
