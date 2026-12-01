# 20 — Production Readiness Checklist

| # | Area | Verification Item | Status |
|---|---|---|---|
| 1 | Frontend | `npx tsc --noEmit` & `npm run build -- --configuration=production` pass | **READY** |
| 2 | Frontend | `environment.production.ts` uses `apiBaseUrl: ''` (no localhost) | **READY** |
| 3 | Backend | PHP 8.4 syntax lint & 44/44 Codeception Unit tests pass | **READY** |
| 4 | Backend | Seven-layer architecture, `$resArr` contract, RBAC & tenant isolation verified | **READY** |
| 5 | PAN Compliance | AES-256-GCM encryption, HMAC fingerprint, private S3 upload, admin queue & UI | **READY WITH CONDITIONS** *(requires prod keys)* |
| 6 | Database | 84 tables verified locally; dump & additive migrations ready | **READY WITH CONDITIONS** *(live prod DB not provisioned)* |
| 7 | Docker | `docker-compose.prod.yml`, `Dockerfile.prod` (frontend & php), `.dockerignore` validated | **READY** |
| 8 | Nginx | `docker/nginx/prod.conf` SPA fallback, `/api/` FastCGI, TLS, security headers | **READY WITH CONDITIONS** *(requires TLS certs on host)* |
| 9 | DNS & HTTPS | DNS record & TLS cert for `bbg.bavdhancitizensforum.org` | **PENDING EXTERNAL ACTION** |
| 10 | Security | Rate limiting / WAF on `/api/v1/auth/*` & prod secret manager | **BLOCKED / PENDING EXTERNAL ACTION** |
| 11 | S3 Storage | Production bucket Block Public Access, IAM role & CORS | **NOT VERIFIED** |
| 12 | Backups & Monitoring | Automated nightly backup schedule, uptime & TLS expiry alerts | **PENDING EXTERNAL ACTION** |
