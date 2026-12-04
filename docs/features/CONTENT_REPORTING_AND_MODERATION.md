# BBG Centralized Content Reporting & Moderation System

## Overview
One centralized reporting and moderation system covering all five reportable content types (`BUSINESS`, `PRODUCT`, `POST`, `REVIEW`, `COMMENT`), serving both **Business Owners** (tenant-scoped) and **Platform Admins** (platform-wide) through a shared backend 7-layer module and shared Angular 22 standalone UI components.

## Reportable Content Types & Entry Points
- **Business** (`BUSINESS`): Business cards (`BusinessCardComponent`) and Storefront Home (`StorefrontHome`)
- **Product** (`PRODUCT`): Product cards (`ProductCardComponent`) and Storefront Product Detail (`StorefrontProductDetail`)
- **Promotion** (`POST`): Promotion cards (`PromotionCard`) and Promotion Detail (`PromotionDetail`)
- **Review** (`REVIEW`): Product Reviews (`ProductReviewsComponent`)
- **Comment** (`COMMENT`): Promotion Engagement Comments (`PromotionEngagementComponent`)

All report triggers open the dedicated `ContentReportDialogComponent` modal via `ContentReportModalService` (never inline).

## Report Lifecycle
`OPEN` / `PENDING` -> `UNDER_REVIEW` -> `RESOLVED` | `ACTION_TAKEN` | `REJECTED` | `DISMISSED` | `ESCALATED` -> `CLOSED`

Every status transition and content action is persisted atomically in `CONTENT_REPORTS` and appended to `MODERATION_LOGS` without overwriting the reporter's original `report_title` or `report_details`.

## Database Migration
- `backend/database/migrations/20261204_001_centralized_moderation.sql`:
  - `CONTENT_REPORTS`: added `report_title`, `resolution_reason`, `internal_note`, `assigned_moderator_id`, `escalated_on`, `escalated_by`, and composite indexes.
  - `MODERATION_LOGS`: added `report_id`, `moderator_scope`, `previous_status`, `new_status`, `internal_note`, and lookup indexes.

## API Endpoints (`/api/v1/moderation/*`)
- `POST /api/v1/moderation/reasons` — report reason catalog
- `POST /api/v1/moderation/reports/create` — submit report (`createReport`)
- `POST /api/v1/moderation/owner/reports/list` — tenant-scoped report queue
- `POST /api/v1/moderation/owner/reports/detail` — tenant-scoped report detail + content snapshot + history
- `POST /api/v1/moderation/owner/reports/action` — owner moderation action (`MARK_UNDER_REVIEW`, `RESOLVE_REPORT`, `REJECT_REPORT`, `ESCALATE_TO_ADMIN`, `HIDE_CONTENT` / `RESTORE_CONTENT` for non-`BUSINESS` content, `ADD_INTERNAL_NOTE`)
- `POST /api/v1/moderation/admin/reports/list` — platform-wide report queue (`admin.view`)
- `POST /api/v1/moderation/admin/reports/detail` — platform-wide report detail (`admin.view`)
- `POST /api/v1/moderation/admin/reports/action` — platform-wide moderation action (`admin.update`, including `BUSINESS` hide/restore, `DISMISS_REPORT`, `CLOSE_REPORT`)

## Frontend Routes & Components
- Shared components (`frontend/src/app/features/moderation/`):
  - `ContentReportDialogComponent` & `ContentReportModalService`
  - `ReportDetailsDialogComponent` (always opens in a dedicated modal; never inline)
  - `ModerationQueueComponent` (shared by both Business Owner and Platform Admin)
  - `ModerationPageComponent`
- Routes:
  - `/dashboard/business-moderation` (`scope: 'OWNER'`, guarded by `business.update`)
  - `/dashboard/moderation` (`scope: 'ADMIN'`, guarded by `admin.view`)

## Security Controls
- Server-side principal resolution, tenant membership/permission verification (`TENANT_MEMBERSHIPS`, `USER_ROLE_ASSIGNMENTS`, `ROLE_PERMISSIONS`), and platform permission checks (`admin.view` / `admin.update`).
- Self-reporting prevention, duplicate active report prevention, and per-user rate limiting (10 reports per 15 minutes).
- Parameterized SQL queries, strict state-transition validation, and append-only `MODERATION_LOGS`.
