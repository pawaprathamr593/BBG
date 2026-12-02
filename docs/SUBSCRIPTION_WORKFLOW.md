# BBG Subscription Renewal, Upgrade & Platform Admin Review Workflow

**Status:** Implemented & Verified  
**Layers:** Angular 22 (`BusinessSubscriptionManagement`, `AdminSubscriptionReviewComponent`) · Yii 3 (`SubscriptionController`, `AdminController`, `SubscriptionServices`, `AdminServices`, `SubscriptionDao`, `AdminDao`) · MySQL 8.4 · AWS S3 Private Presigned Storage

---

## 1. Unified Business Owner Workflow

Both `/dashboard/subscriptions` (embedded inside `DashboardModule`) and `/business/subscriptions` follow a single staged workflow with **zero premature database writes**:

1. **Stage 1 — Select Plan (`drawerStep = 'select'`):**
   - Clicking **Renew Subscription**, **Explore Plans**, **Upgrade Plan**, or **Select & Review Plan** opens the local checkout drawer or scrolls to available plans.
   - Displays plan name, code, price, currency, billing cycle, description, positive entitlements, `CURRENT` indicator, and `SELECTED` indicator.
   - Closing or abandoning the drawer discards local state without creating, cancelling, or modifying any database record.
2. **Stage 2 — Review & Payment Instructions (`drawerStep = 'review'`):**
   - Loads active platform UPI/QR payment instructions via read-only `POST /api/v1/subscriptions/payment-instructions`.
   - Owner enters optional UTR/payment reference and selects a payment receipt (`JPG`, `PNG`, `WEBP`, or `PDF` up to 10 MB) with preview and remove/replace controls.
   - Owner can go back (`← Change Plan`) or cancel with zero database side effects.
3. **Stage 3 — Explicit Final Submission (`Submit Subscription Request`):**
   - Requests a private staged S3 upload URL (`POST /api/v1/subscriptions/application/checkout/upload-url` under `tenants/{tenant_id}/subscription-proofs/staged/{32hex}.{ext}`) — still zero database writes.
   - Uploads the receipt to S3, then calls `POST /api/v1/subscriptions/application/checkout/submit`.
   - Backend verifies S3 object existence, MIME type, magic-byte file signature, and size **before** opening a single database transaction that:
     1. Acquires a `FOR UPDATE` check (`hasPendingSubscriptionForUpdate`) preventing duplicate `PENDING` requests.
     2. Inserts `TENANT_SUBSCRIPTIONS` (`subscription_status = 'PENDING'`, linking `upgrade_from_subscription_id` when renewing or upgrading).
     3. Snapshots `TENANT_SUBSCRIPTION_PAYMENT_INSTRUCTIONS`.
     4. Inserts `SUBSCRIPTION_PAYMENT_PROOFS` (`review_status = 'PENDING'`).
   - Existing `ACTIVE` subscription and entitlements remain completely unchanged until Platform Admin approval.
   - Existing `PENDING` requests are **never** silently cancelled; cancellation requires explicit user confirmation via `POST /api/v1/subscriptions/application/cancel` (`subscription_status = 'CANCELLED'`, `status = 'A'`).

---

## 2. Rejected Subscription Visibility & Resubmission

- All `REJECTED` requests remain permanently visible to both Business Owners (`rejectedSubscriptions()` and Subscription History) and Platform Admins — a `PENDING` request never hides earlier `REJECTED` records.
- Opening a `REJECTED` request (`POST /api/v1/subscriptions/application/detail`) returns the exact `rejection_reason`, full `proofs` history, and `review_history`.
- Owners can update the UTR, optionally select a different active plan (`plan_id`), upload a revised receipt, and resubmit (`POST /api/v1/subscriptions/application/proofs/submit`).
- Resubmission reopens the existing subscription (`REJECTED -> PENDING`), preserves all prior `SUBSCRIPTION_PAYMENT_PROOFS` rows, refreshes the payment-instruction snapshot, and appends a `RESUBMITTED` entry to `TENANT_SUBSCRIPTION_REVIEW_HISTORY`.

---

## 3. Platform Admin Subscription Review & Supporting Attachments

- **Comprehensive Listing (`POST /api/v1/admin/subscriptions/list`):**
  - Supports filtering by `status` (`ALL`, `PENDING`, `RESUBMITTED`, `REJECTED`, `ACTIVE`, `GRACE_PERIOD`, `EXPIRED`, `CANCELLED`), `search` (business/owner/BCN), `tenant_identifier` (ID or `tenant_code`), `plan_id`, `submitted_from`/`submitted_to`, and `reviewed_from`/`reviewed_to` with server-side pagination.
  - Flags resubmissions (`is_resubmission`) and action lineage (`INITIAL`, `RENEWAL`, `UPGRADE`).
- **Structured Review Drawer (`POST /api/v1/admin/subscriptions/detail`):**
  - Displays Business & Owner details, side-by-side **Current/Previous Subscription** vs. **Requested Subscription**, captured payment instructions, **Owner Payment Proofs** (distinguishing latest vs. earlier receipts), **Admin Supporting Attachments**, and **Review & Audit History**.
- **Admin Supporting Attachments (`TENANT_SUBSCRIPTION_REVIEW_ATTACHMENTS`):**
  - Stored privately in S3 under `tenants/{tenant_id}/subscription-review-attachments/{subscription_id}/{32hex}.{ext}` via `POST /api/v1/admin/subscriptions/attachments/upload-url` and `POST /api/v1/admin/subscriptions/attachments/save`.
  - Validated server-side for `subscription.approve` permission, S3 path scope, file size, MIME type, and magic-byte content signature (`JPEG`, `PNG`, `WEBP`, `PDF`).
  - Kept strictly separate from owner `SUBSCRIPTION_PAYMENT_PROOFS` and linked to `TENANT_SUBSCRIPTION_REVIEW_HISTORY` on decision.
- **Decisions with Mandatory Reason & Confirmation:**
  - **Approve (`POST /api/v1/admin/subscriptions/approve`):** Requires `subscription.approve` permission, `PENDING` subscription state, a `PENDING` owner proof, and a **mandatory** `reason`. Activates the new subscription first, transitions any `upgrade_from_subscription_id` active subscription to `EXPIRED` inside the same transaction, allocates BCN, records `approval_reason`, and links any supporting attachments to `TENANT_SUBSCRIPTION_REVIEW_HISTORY`.
  - **Reject (`POST /api/v1/admin/subscriptions/reject`):** Requires `subscription.approve` permission, `PENDING` state, and a **mandatory** `reason`. Marks the subscription and pending proof `REJECTED`, preserves all proofs and attachments, and records the rejection in `TENANT_SUBSCRIPTION_REVIEW_HISTORY`.

---

## 4. State Transition Matrix

| Current State | Actor & Action | Database Result |
|---|---|---|
| `ACTIVE` / `EXPIRED` | Owner opens renewal/upgrade drawer, selects plan, or closes checkout | **No database write** |
| `ACTIVE` / `EXPIRED` / None | Owner completes Stage 3 checkout with verified S3 receipt | New `PENDING` row (`upgrade_from_subscription_id` set when replacing); active subscription unchanged |
| `PENDING` | Owner confirms Cancel Request | `CANCELLED` (`status = 'A'`), `CANCELLED` logged in `TENANT_SUBSCRIPTION_REVIEW_HISTORY` |
| `PENDING` | Admin approves with mandatory reason | `ACTIVE` + BCN allocated; previous `ACTIVE` lineage row set to `EXPIRED` in same transaction; `APPROVED` logged |
| `PENDING` | Admin rejects with mandatory reason | `REJECTED` with `rejection_reason`; `REJECTED` logged |
| `REJECTED` | Admin attempts direct approval without owner resubmission | **Blocked (`FAILED`)** — only `PENDING` requests with pending proof can be approved |
| `REJECTED` | Owner opens details or changes plan locally | Remains `REJECTED` (**no database write**) |
| `REJECTED` | Owner submits revised proof (optionally switching plan) | Reopens same record to `PENDING`; prior proofs preserved; `RESUBMITTED` logged |

---

## 5. Additive Database Schema

Migration: [`backend/database/migrations/20261201_001_subscription_admin_review_attachments.sql`](../backend/database/migrations/20261201_001_subscription_admin_review_attachments.sql)

1. `TENANT_SUBSCRIPTIONS.approval_reason VARCHAR(500) NULL` (idempotent `ALTER TABLE`).
2. `TENANT_SUBSCRIPTION_REVIEW_ATTACHMENTS` (`InnoDB`, `utf8mb4`, `status = 'A'`/`'Z'` soft-delete convention, `ON DELETE RESTRICT ON UPDATE CASCADE` foreign keys to `TENANTS`, `TENANT_SUBSCRIPTIONS`, and `USERS`).
