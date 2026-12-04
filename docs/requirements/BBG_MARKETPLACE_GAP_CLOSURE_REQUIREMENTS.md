# BBG — Incremental New Requirements

**Project:** BBG — Business Management & Marketplace Platform  
**Branch:** `feature/business-onboarding-from-workspace-base`  
**Stack:** Angular 22, Yii 3, PHP 8.4, MySQL 8.4

## Scope

All existing BBG functionality is considered working. This document specifies additions only. Do not perform a broad gap analysis, rebuild working features, redesign unrelated screens, or refactor unrelated modules. Inspect only the code and schema directly involved in each requirement, then extend existing implementations.

Before work, read:
- `.agents/BBG_AGENT_SKILLS.md`
- `frontend/CODING_STANDARDS.md`
- `docs/BBG_MASTER_REQUIREMENTS.md`
- Relevant backend/frontend/database architecture documents and applicable detailed skills present in the repository.

Preserve BBG's seven backend layers: InDto → Controller → Versioned Services → Core Services → DAO → Model (legacy/reference only for new work) → Utils. Preserve the existing `$resArr` contract, API envelopes, RBAC, tenant isolation, A/Z soft deletion, mandatory audit columns, Angular patterns, theme and S3 media handling. Reuse existing endpoints, tables, services and components wherever possible.

## New requirements

### RQ-01 — Business contact privacy
- Business phone number and email must never be displayed or exposed on public marketplace/storefront pages or public API responses.
- Business owners may view their own business contact details in their private workspace.
- Platform admins may view business contact details in their authorized admin workspace.
- Business staff may view them only when their permissions allow it.
- Enforce this in backend public DTOs, not merely by hiding frontend fields. Check API responses, page source, metadata and caches.
- Customer contact information from enquiries is separate and must be visible only to the relevant authorized business users and platform admins.

### RQ-02 — WhatsApp access restriction and tracking
- Guests cannot initiate WhatsApp contact with a business.
- Do not expose the business phone number through public APIs.
- Registered-consumer WhatsApp access remains subject to owner confirmation (see Decisions).
- Record each accepted WhatsApp initiation for business analytics/security, including business, optional product context, timestamp, source surface and authenticated actor where applicable.
- Do not store unnecessary PII, raw phone numbers, tokens or full message contents.
- Track initiation/click/redirect only; do not claim that a WhatsApp conversation was completed.
- Preserve product-specific prefilled message context.

### RQ-03 — Guest directions restriction
- Guests cannot launch directions/navigation to a business.
- Enforce in UI and relevant backend access/data paths.
- Do not expose private/unpublished location details.
- Authenticated-role access requires owner confirmation.

### RQ-04 — Web enquiry management
- Eligible active businesses can receive and manage web enquiries.
- Authorized business users can list, view and respond only to enquiries belonging to their business.
- Preserve message history and attribute responses to the authenticated actor.
- Consumers can access only their own enquiries/responses.
- Never expose enquiry contact details publicly or to unrelated tenants.
- Reuse the existing enquiry module; do not create a duplicate.
- Apply validation, spam/rate limiting, authorization and tenant isolation.

### RQ-05 — Business engagement analytics
Aggregate, for each business:
- Product reviews.
- WhatsApp initiation/connect events.
- Promotion comments.
- Promotion reactions.
- Product views.
- Promotion views.

Provide useful totals and unique counts where the existing data supports them, plus date filters/time summaries consistent with the current dashboard. Scope all business data to its tenant. Do not fabricate historical data. Follow BBG visibility/soft-delete rules.

### RQ-06 — Product and promotion view tracking
- Record a view when a product/promotion detail is actually opened, not when a listing is fetched.
- Extend existing view tracking and avoid duplicate calls.
- Validate publication status and tenant ownership.
- Apply documented deduplication to repeat views.
- Make the metrics available to business analytics.

### RQ-07 — Notifications across active devices
- Deliver eligible notifications to all active devices registered to a user.
- Reuse existing notification records/preferences.
- Maintain one logical notification with per-device delivery attempts.
- Support device registration/revocation, token refresh, retries and invalid-token cleanup.
- Respect consent/preferences; protect device tokens; exclude sensitive enquiry/contact data from push payloads.
- Use an existing configured provider where available. Obtain approval before adding paid providers or credentials.

### RQ-08 — Editable platform text
- Authorized platform admins can edit approved public-facing text (for example notices, help copy, footer and marketplace static content) without code deployment.
- Public users receive published content only; drafts are admin-only.
- Sanitize rich text; never execute arbitrary HTML/JavaScript.
- Keep security-critical messages, validation and permission logic code-controlled unless approved.
- Maintain audit history and safe fallback text. Reuse existing settings/content mechanisms.

### RQ-09 — BBG logo correction
- Correct the BBG platform logo across relevant public, authentication, workspace and admin surfaces, favicon and PWA assets.
- Use approved BBG assets already in the repository.
- Do not replace business/merchant logos.
- Preserve responsive layout and light/dark themes. No unrelated redesign.

### RQ-10 — Open Graph/social metadata
- Add page-specific Open Graph and Twitter metadata for public business, product and promotion pages: title, description, canonical URL, image and card type.
- Use public images or the approved BBG fallback.
- Never expose private contact data, private S3 keys or signed URLs.
- Ensure metadata is present in crawler-delivered HTML using the existing rendering approach or the smallest justified change.

### RQ-11 — SEO and AEO
- Provide unique, accurate titles/descriptions, canonical URLs, correct robots directives and HTTP status codes.
- Sitemap includes only published, canonical, indexable public pages.
- Exclude workspace, admin, account, enquiry and private routes from indexing/sitemap.
- Use semantic headings, descriptive links, image alt text and crawlable content.
- Add structured data only when supported by visible factual content (e.g. Organization/LocalBusiness, Product, BreadcrumbList).
- Use clear, factual, answer-ready descriptions and genuine FAQs where useful.
- Never invent prices, ratings, hours, services or claims; never include private data.

## Access and decisions

| Action | Guest | Registered consumer | Business owner/staff | Platform admin |
|---|---|---|---|---|
| Browse published marketplace | Yes | Yes | Yes | Yes |
| See business phone/email publicly | No | No | No | No |
| See own business contact in workspace | No | No | Permission-scoped | Admin permission |
| Initiate WhatsApp | No | **Pending owner decision** | Existing authorized workflow | No implicit bypass |
| Launch directions | No | **Pending owner decision** | **Pending owner decision** | **Pending owner decision** |
| View enquiry contact data | No | Own enquiry only | Authorized own-business enquiries | Authorized admin only |
| Business analytics | No | No | Own business only | Platform-wide if authorized |
| Edit global platform text | No | No | No | Authorized admin only |

Owner confirmation required before implementing affected flows:
1. Can registered consumers initiate WhatsApp while the phone number remains hidden?
2. Which authenticated roles can use directions?
3. Can guests submit web enquiries, or must they log in?
4. What business status/subscription conditions qualify a business to receive enquiries?

Do not guess. Continue independent requirements while decision-dependent work is paused.

## Implementation workflow

1. Check current branch, HEAD and `git status --short`; preserve all local changes. Do not switch branches, stash, reset, clean, commit or push.
2. Read the BBG skills and coding standards above.
3. Inspect only the existing integration points for RQ-01 to RQ-11. Do not produce a full project gap analysis.
4. Return a concise plan listing requirement IDs, files/services to extend, API/DB impact, permissions, tests and blocking decisions. Wait for approval before editing.
5. Implement only approved additions. Reuse existing modules; do not duplicate APIs/tables/services or invent permissions/columns/business rules. Follow DB skill before proposing schema changes. No production migrations without approval.
6. Test only affected areas: relevant Angular build/tests, PHP checks/tests, API authorization and cross-tenant tests, public contact-data leakage, migration validation if applicable, and crawler metadata.
7. Report exact commands/results, files changed, APIs/permissions/tables affected and remaining decisions. Never claim a check passed unless actually run.

## Acceptance checklist

- [ ] Business phone/email absent from all public APIs and public pages.
- [ ] Owner/admin contact access works only in authorized private workspaces.
- [ ] Guest WhatsApp and directions are blocked.
- [ ] Registered-consumer WhatsApp and authenticated directions policies are confirmed and enforced.
- [ ] Eligible businesses manage enquiries with tenant isolation.
- [ ] WhatsApp initiation events are recorded accurately.
- [ ] Business analytics aggregate reviews, connects, comments, reactions and views.
- [ ] Product/promotion detail views are recorded without duplicate counting.
- [ ] Notifications reach all eligible active devices.
- [ ] Admins can safely edit approved platform text.
- [ ] Correct BBG logo is used without replacing merchant logos.
- [ ] OG/Twitter metadata is page-specific and crawler-readable.
- [ ] SEO/AEO is factual and excludes private data.
- [ ] Existing functionality and local changes remain intact.

### RQ-12 — Complete Enquiry Submission & Management Experience
- Improve public Send Enquiry experience across business storefront, business profile, and product detail pages with a responsive modal/drawer, business/product context, auto-populated authenticated user fields, validation, duplicate-submission prevention, and confirmation with tracking link.
- Upgrade the business workspace `/dashboard/enquiries` view into a split-panel customer communication inbox with status/unread filters, search, sorting, pagination, customer/product context, and authorized tenant-scoped actions.

### RQ-13 — Real-Time Enquiry Messaging & Chat Experience
- Transform enquiry replies into a two-way chat experience for both business users and customers (distinct incoming/outgoing bubbles, day separators, timestamps, fixed composer with Enter/Shift+Enter, load older messages, and read/unread tracking).
- Deliver real-time message updates via authenticated SSE (`GET /api/v1/enquiries/stream`) with `last_message_id` cursor synchronization and automatic reconnect/fallback polling, scoped strictly to authorized conversation participants.

### RQ-14 — Business Workspace Analytics Dashboard
- Upgrade the business workspace analytics section into a visual dashboard with date-range presets (`7d`, `30d`, `90d`, custom), KPI cards with honest period-over-period comparisons, theme-aware SVG charts (engagement over time line chart, enquiry status bar chart, engagement breakdown donut chart), ranked product/promotion performance tables, and a sanitized recent activity feed.

**Handover:** List completed RQ IDs, files changed, APIs/permissions/database changes, actual test results and unresolved decisions. Do not commit or push unless separately requested.
