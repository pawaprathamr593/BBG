# Environment Variable Inventory

Verified from `.env.example`, `docker-compose.yml`, `docker-compose.prod.yml`, `backend/config/common/params.php`, `backend/src/Api/Shared/CorsMiddleware.php`, `backend/src/Utils/AwsS3Storage.php`, and `backend/src/Utils/PanCrypto.php`.

| Variable | Component | Purpose | Required | Secret | Production Source / Placeholder | Rotation Policy |
|---|---|---|---|---|---|---|
| `APP_ENV` | Backend | Runtime environment (`prod`) | Yes | No | `prod` | Static |
| `APP_DEBUG` | Backend | Yii debug mode (`false`) | Yes | No | `false` | Static |
| `DB_HOST` | Backend | MySQL hostname | Yes | No | `<SET_PROD_DB_HOST>` | On DB change |
| `DB_PORT` | Backend | MySQL port | No | No | `3306` | Static |
| `MYSQL_DATABASE` / `DB_NAME` | Backend / MySQL | Database schema name | Yes | No | `bbg` | Static |
| `MYSQL_USER` / `DB_USER` | Backend / MySQL | Least-privilege app DB user | Yes | No | `bbg_app` | Quarterly |
| `MYSQL_PASSWORD` / `DB_PASSWORD` | Backend / MySQL | App DB password | Yes | Yes | `<SET_IN_PRODUCTION_SECRET_MANAGER>` | Quarterly |
| `MYSQL_ROOT_PASSWORD` | MySQL (`local-db` only) | Root password if container DB used | Conditional | Yes | `<SET_IN_PRODUCTION_SECRET_MANAGER>` | Quarterly |
| `AUTH_ACCESS_TOKEN_SECRET` | Backend | HS256 JWT signing secret (64 hex chars) | Yes | Yes | `<SET_IN_PRODUCTION_SECRET_MANAGER>` | Quarterly |
| `AUTH_ACCESS_TOKEN_TTL` | Backend | Access token lifetime (seconds) | No | No | `900` | Policy |
| `AUTH_REFRESH_TOKEN_TTL` | Backend | Refresh session lifetime (seconds) | No | No | `2592000` | Policy |
| `AUTH_REFRESH_COOKIE_SECURE` | Backend | Enforce HTTPS-only refresh cookie | Yes | No | `true` | Static |
| `AUTH_REFRESH_COOKIE_SAMESITE` | Backend | Refresh cookie SameSite mode | No | No | `Lax` | Static |
| `AUTH_REFRESH_COOKIE_DOMAIN` | Backend | Cookie domain scope | Yes | No | `bbg.bavdhancitizensforum.org` | Static |
| `AUTH_TOKEN_ISSUER` | Backend | JWT `iss` claim | No | No | `bbg` | Static |
| `AUTH_TOKEN_AUDIENCE` | Backend | JWT `aud` claim | No | No | `bbg-web` | Static |
| `CORS_ALLOWED_ORIGINS` | Backend | Allowed CORS origins (comma-separated) | Yes | No | `https://bbg.bavdhancitizensforum.org` | Static |
| `AUTH_SOCIAL_ALLOWED_ORIGINS` | Backend | Allowed social OAuth origins | Yes | No | `https://bbg.bavdhancitizensforum.org` | Static |
| `BBG_PUBLIC_ID_SALT` | Backend | Hashids salt for public product IDs | Yes | Yes | `<SET_IN_PRODUCTION_SECRET_MANAGER>` | Do not rotate casually |
| `PAN_ENCRYPTION_KEY` | Backend | 32-byte AES-256-GCM key for PAN at rest | Yes | Yes | `<SET_IN_PRODUCTION_SECRET_MANAGER>` | Re-encrypt on rotation |
| `PAN_HMAC_KEY` | Backend | 32-byte HMAC-SHA256 key for PAN fingerprint | Yes | Yes | `<SET_IN_PRODUCTION_SECRET_MANAGER>` | Re-hash on rotation |
| `AWS_S3_BUCKET` | Backend | Private S3 bucket name | Yes | No | `bbg-839544975641-ap-south-1-an` *(verify)* | Static |
| `AWS_DEFAULT_REGION` | Backend | AWS region | Yes | No | `ap-south-1` | Static |
| `AWS_ACCESS_KEY_ID` | Backend | AWS access key (omit if using IAM role) | Conditional | Yes | `<PREFER_IAM_ROLE>` | 90 days if static |
| `AWS_SECRET_ACCESS_KEY` | Backend | AWS secret key (omit if using IAM role) | Conditional | Yes | `<PREFER_IAM_ROLE>` | 90 days if static |
| `AWS_S3_URL_TTL_MINUTES` | Backend | Presigned URL TTL (1–60 min) | No | No | `10` | Policy |
| `AWS_S3_MAX_UPLOAD_BYTES` | Backend | Max standard upload bytes | No | No | `10485760` | Policy |
| `AUTH_GOOGLE_CLIENT_ID` | Backend | Google OAuth client ID | Optional | No | `<PENDING_CONFIRMATION>` | On app rotation |
| `AUTH_FACEBOOK_APP_ID` / `_SECRET` | Backend | Meta Facebook OAuth | Optional | Yes | `<PENDING_CONFIRMATION>` | On app rotation |
| `AUTH_INSTAGRAM_APP_ID` / `_SECRET` | Backend | Meta Instagram OAuth | Optional | Yes | `<PENDING_CONFIRMATION>` | On app rotation |
| `AUTH_APPLE_CLIENT_ID` / `_TEAM_ID` / `_KEY_ID` / `_PRIVATE_KEY` | Backend | Sign in with Apple | Optional | Yes | `<PENDING_CONFIRMATION>` | Annual |
| `TLS_CERTS_DIR` | Docker / Nginx | Host directory mounted to `/etc/letsencrypt` | Yes | No | `/etc/letsencrypt` | Static |
| `CERTBOT_WEBROOT` | Docker / Nginx | Host directory mounted to `/var/www/certbot` | No | No | `/var/www/certbot` | Static |
