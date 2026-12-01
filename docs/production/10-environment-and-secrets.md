# 10 — Environment Variables & Secrets

Full variable-by-variable reference: [`reference/environment-variable-inventory.md`](./reference/environment-variable-inventory.md).

## 1. Secret Management Rules

- **Never commit `.env`** or real secrets to Git, Docker images, or frontend bundles.
- Provision all production secrets via a secret manager (AWS Secrets Manager / SSM Parameter Store / host-protected `0600` `.env.prod` outside the webroot).
- Generate every cryptographic secret independently:
  ```bash
  openssl rand -hex 32   # AUTH_ACCESS_TOKEN_SECRET
  openssl rand -hex 32   # BBG_PUBLIC_ID_SALT
  openssl rand -hex 32   # PAN_ENCRYPTION_KEY
  openssl rand -hex 32   # PAN_HMAC_KEY
  ```

## 2. Mandatory Production Overrides vs Development

| Variable | Dev Default | Required Production Value |
|---|---|---|
| `APP_ENV` | `dev` | `prod` |
| `APP_DEBUG` | `true` | `false` |
| `AUTH_REFRESH_COOKIE_SECURE` | `false` | `true` |
| `AUTH_REFRESH_COOKIE_DOMAIN` | *(empty)* | `bbg.bavdhancitizensforum.org` |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:4200` | `https://bbg.bavdhancitizensforum.org` |
| `AUTH_SOCIAL_ALLOWED_ORIGINS` | `http://localhost:4200` | `https://bbg.bavdhancitizensforum.org` |
| `PAN_ENCRYPTION_KEY` | *(placeholder)* | `<SET_IN_PRODUCTION_SECRET_MANAGER>` |
| `PAN_HMAC_KEY` | *(placeholder)* | `<SET_IN_PRODUCTION_SECRET_MANAGER>` |
| `AWS_S3_BUCKET` | `bbg-839544975641-ap-south-1-an` | Verify production bucket + IAM role |

## 3. Secret Rotation Impact

- **Rotating `AUTH_ACCESS_TOKEN_SECRET`:** Invalidates active 15-minute access tokens; users transparently refresh via refresh cookie.
- **Rotating `PAN_ENCRYPTION_KEY`:** Requires a controlled re-encryption migration of `BUSINESS_TAX_IDENTIFIERS.pan_number_encrypted` (never discard the old key before re-encrypting).
- **Rotating `BBG_PUBLIC_ID_SALT`:** Changes public product Hashids URLs; avoid rotating without redirect strategy.
