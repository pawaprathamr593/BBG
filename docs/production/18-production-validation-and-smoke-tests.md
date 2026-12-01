# 18 — Production Validation & Smoke Tests

Run these read-only checks immediately after deploying to `https://bbg.bavdhancitizensforum.org/`:

```bash
# 1. HTTP -> HTTPS redirect
curl -sI http://bbg.bavdhancitizensforum.org/ | grep -iE "HTTP/|location:"

# 2. Nginx health probe
curl -fsS https://bbg.bavdhancitizensforum.org/healthz

# 3. Angular SPA entry & deep-link fallback (must return 200 HTML, not 404)
curl -fsS -o /dev/null -w "%{http_code}\n" https://bbg.bavdhancitizensforum.org/
curl -fsS -o /dev/null -w "%{http_code}\n" https://bbg.bavdhancitizensforum.org/businesses
curl -fsS -o /dev/null -w "%{http_code}\n" https://bbg.bavdhancitizensforum.org/products

# 4. Public Marketplace API responds with $resArr SUCCESS (not index.html)
curl -fsS -X POST https://bbg.bavdhancitizensforum.org/api/v1/marketplace/home/get \
  -H "Content-Type: application/json" \
  -d '{"marketplaceParam":{"actionType":"getMarketplaceHome","actionData":{}}}'

# 5. Sensitive files blocked (must return 403 or 404)
curl -s -o /dev/null -w "%{http_code}\n" https://bbg.bavdhancitizensforum.org/.env
curl -s -o /dev/null -w "%{http_code}\n" https://bbg.bavdhancitizensforum.org/.git/HEAD

# 6. Verify security headers & Cache-Control on /api/
curl -sI -X POST https://bbg.bavdhancitizensforum.org/api/v1/marketplace/home/get
```

## Manual UI Verification Checklist
- [ ] Consumer sign-up/login works without PAN.
- [ ] Refresh cookie is set with `HttpOnly; Secure; SameSite=Lax`.
- [ ] Business draft save works without PAN; final submission enforces PAN + private S3 document upload.
- [ ] Platform Admin can open Business Approvals → PAN Compliance queue, view masked PAN, and verify/reject.
- [ ] Storefront deep link (`/store/<slug>/products`) loads cleanly on hard refresh.
