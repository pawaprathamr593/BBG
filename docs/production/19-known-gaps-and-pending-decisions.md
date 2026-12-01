# 19 — Known Gaps & Pending Decisions

## External Infrastructure & Credentials (Blocking Live Cutover)
1. **Hosting Server / Cloud Provider / Public IP:** Pending confirmation.
2. **DNS Record (`bbg.bavdhancitizensforum.org`):** Pending DNS provider access and A/CNAME creation.
3. **Production TLS Certificate:** Pending issuance via Certbot / ACM.
4. **Production Database Target:** Pending decision on managed MySQL 8.4 (RDS) vs `--profile local-db` container.
5. **Production Secrets Provisioning:** `AUTH_ACCESS_TOKEN_SECRET`, `BBG_PUBLIC_ID_SALT`, `PAN_ENCRYPTION_KEY`, `PAN_HMAC_KEY`, `MYSQL_PASSWORD`, and AWS S3 IAM role/credentials.
6. **S3 Bucket CORS & Block Public Access:** Confirm `bbg-839544975641-ap-south-1-an` (or dedicated production bucket) blocks public access and allows `PUT` from `https://bbg.bavdhancitizensforum.org`.
7. **Social Login Production OAuth Apps:** Google/Facebook/Instagram/Apple redirect URIs and client secrets pending confirmation.

## Repository / Engineering Items
1. **Static API Contract Baseline (`AUD-03`):** `backend/tests/static_api_contract_check.php` expects `155` POST routes while `routes.php` currently defines `184` POST routes. Update expected route count before enabling strict CI gating on `main`.
2. **Auth Rate Limiting (`AUD-12`):** Add Nginx `limit_req_zone` or cloud WAF rules for `/api/v1/auth/*` before opening public registration.
3. **Frontend CI & Bundle Warnings (`AUD-04`, `AUD-14`):** Add Angular `tsc`/`ng test`/`ng build` job to GitHub Actions and trim initial bundle (`543.62 kB` vs `500 kB` warning) and 4 component SCSS warnings (`> 20 kB`).
4. **Database FK Policy (`AUD-07`):** Owner sign-off on keeping logical FKs vs introducing physical foreign keys.
5. **Backup RPO/RTO Targets:** Owner approval of proposed 15-min/24-hr RPO and 60-min RTO targets.
