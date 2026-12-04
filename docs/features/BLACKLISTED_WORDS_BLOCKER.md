# BBG Centralized Blacklisted Words Blocker

## Overview
A centralized, database-backed **Blacklisted Words Blocker** that prevents publishable user-generated content containing restricted words or phrases from being saved or published, while highlighting the exact restricted terms inline in the UI.

## Database Schema
- Migration: `backend/database/migrations/20261204_002_blacklisted_words.sql`
- Table: `BLACKLISTED_WORDS` (`id`, `term`, `normalized_term`, `match_mode` [`EXACT_WORD`, `PHRASE`, `SUBSTRING`], `is_active`, `notes`, `status` [`A`/`Z`], `created_by`, `created_on`, `updated_by`, `updated_on`).

## Matching & Normalization Strategy
Implemented in `BlacklistServices::matchText()` and `BlacklistServices::normalizeString()`:
- Unicode NFKC normalization + invisible zero-width character (`\p{Cf}`) stripping.
- Case-insensitive comparison + repeated whitespace collapse.
- Basic leetspeak / obfuscation normalization (`@`->`a`, `4`->`a`, `0`->`o`, `1`/`!`->`i`, `3`->`e`, `$`/`5`->`s`, `7`->`t`).
- Tokenized word-boundary (`EXACT_WORD`) and multi-word sequence (`PHRASE`) matching to prevent naive substring false positives (e.g., `scam` does not block `scamper`), while `SUBSTRING` matches anywhere inside tokens.
- Maps matches back to exact character `[start, end]` ranges in the original input without exposing the global blacklist to non-admin users.

## Backend Enforcement & Caching
- 7-layer module: `BlacklistInDto` -> `BlacklistController` -> `BlacklistServicesV1` -> `BlacklistServices` -> `BlacklistDao`.
- Active entries are cached in memory + temp file (`bbg_active_blacklist_v1.json`, 300s TTL) and invalidated immediately on Platform Admin create/update/toggle/delete.
- Enforced server-side before persistence in:
  - `BusinessServices` (business draft/application, storefront settings, business profile)
  - `CatalogueServices` (product create/update)
  - `PromotionServices` (promotion create/update)
  - `ProductReviewServices` (review create/update)
  - `EngagementServices` (comment create)
  - `EnquiryServices` (customer enquiry, tenant reply, customer reply)
- **Moderation Exception**: `ModerationServices::createReport` intentionally permits reporting quoted restricted terms so abuse reports are never blocked.

## API Endpoints (`/api/v1/blacklist/*`)
- `POST /api/v1/blacklist/validate` — validates submitted draft fields for authenticated users (returns only detected terms & offsets in the submitted text)
- `POST /api/v1/blacklist/admin/list` (`admin.view`)
- `POST /api/v1/blacklist/admin/create`, `/update`, `/toggle`, `/delete` (`admin.update`)

## Frontend Integration
- `BlacklistApiService`, `BlacklistFormChecker`, `BlacklistHighlightFieldComponent` (backdrop-synchronized inline `<mark>` highlighting), and `BlacklistSummaryComponent`.
- Integrated into `ProductEditorDrawerComponent`, `PromotionComposerModule` / `PromotionEditorDrawerComponent`, `ProductReviewsComponent`, `PromotionEngagementComponent`, and `BusinessRegistration`.
- Platform Admin UI at `/dashboard/blacklist` (`BlacklistAdminPageComponent`).
