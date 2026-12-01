# 05 — Frontend Production Guide (Angular 22)

## 1. Verified Build Configuration

- **Builder:** `@angular/build:application` (`frontend/angular.json`)
- **Production Environment Replacement:** `frontend/src/environments/environment.ts` → `frontend/src/environments/environment.production.ts`
- **Production `apiBaseUrl`:** `''` (same-origin `/api/v1/*` via Nginx reverse proxy — no `localhost` URLs in production bundles)
- **Output Directory:** `frontend/dist/bbg-frontend/browser`
- **Output Hashing:** `all` (cache-busted JS/CSS bundles)
- **Source Maps:** Disabled in production (`development` only)

## 2. Exact Build, Typecheck & Test Commands

```bash
cd frontend
npm ci --no-audit --no-fund
npx tsc --noEmit
npm run build -- --configuration=production
npx ng test --no-watch
```

## 3. PWA & Service Worker Policy

- Manifest: `frontend/public/manifest.webmanifest` (`start_url: "/"`, `display: "standalone"`, icons `192x192` & `512x512`).
- Service Worker: `frontend/public/sw.js` explicitly bypasses all `/api/` routes (`url.pathname.startsWith('/api/')`) so private authenticated responses and PAN data are **never** cached.
- Nginx serves `/index.html`, `/sw.js`, and `/manifest.webmanifest` with `Cache-Control: no-cache, no-store, must-revalidate` so releases propagate immediately.

## 4. Frontend Security & Performance Notes

- No secrets or AWS credentials exist in `environment.production.ts`.
- S3 uploads use short-lived presigned URLs issued by the backend (`S3UploadService`), and in production (`environment.production === true`) upload directly to `https://bbg-839544975641-ap-south-1-an.s3.ap-south-1.amazonaws.com` (requires S3 bucket CORS allowing `PUT` from `https://bbg.bavdhancitizensforum.org`).
- Public Marketplace & Merchant Storefront use on-scroll infinite loading (`InfiniteScrollSentinelComponent`), while Workspace modules retain structured server-side pagination.
- **Known Budget Warning:** Initial bundle is `543.62 kB` (warning at `500 kB`, error at `1 MB`). Four feature SCSS files exceed `20 kB` warning but stay under `25 kB` error.
