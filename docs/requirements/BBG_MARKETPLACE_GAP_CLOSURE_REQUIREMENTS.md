# BBG — Marketplace & Workspace Gap-Closure Implementation Requirements

**Document ID:** BBG-REQ-MKT-001  
**Product:** BBG — Business Management & Marketplace Platform  
**Type:** Consolidated functional, technical and implementation specification  
**Target branch:** feature/business-onboarding-from-workspace-base  
**Stack:** Angular 22 · Yii 3 · PHP 8.4 · MySQL 8.4 · Nginx · PHP-FPM · AWS S3  
**Status:** Ready for repository discovery and implementation planning; unresolved product decisions remain gated  
**Date:** 2 December 2026

> This specification supplements docs/BBG_MASTER_REQUIREMENTS.md. It defines the outstanding marketplace/workspace gap-closure scope. It is not a claim that every feature is currently missing or that every documented table/API is active. Inspect the current repository, migrations and live schema before implementation.

## 1. Purpose

Close the remaining BBG gaps for public marketplace privacy, WhatsApp and directions access, web enquiries, engagement tracking, business/admin analytics, multi-device notifications, editable platform content, branding, social metadata and SEO/AEO.

The implementation must preserve existing BBG functionality, user changes, approved UI benchmarks, APIs, database conventions, tenant boundaries and architecture. Extend existing modules where possible; do not duplicate existing functionality.

## 2. Authoritative sources and precedence

Read these before planning or editing:

1. docs/BBG_MASTER_REQUIREMENTS.md.
2. BBG_Backend_Architecture_v1.0.md (use its actual repository path).
3. frontend_architecture.md (use its actual repository path).
4. BBG_Database_Design_Final_v2.0.md (use its actual repository path).
5. frontend/CODING_STANDARDS.md.
6. .agents/BBG_AGENT_SKILLS.md — current repository's consolidated and authoritative BBG agent operating rules.
7. The supplied .agents.zip contains detailed modify, new-dev and db-design skill references. Use them only if those files are present in the working tree or have been explicitly added to the project; do not assume those directories exist on the target branch.
8. Existing BBG-specific agent rules/workflows, if present.

Precedence: latest explicit owner decision → current repository/API/live-schema behaviour for modifications → approved BBG requirements → BBG architecture and coding/database standards → transferable workflow guidance → general convention. If sources conflict, report the conflict and ask; do not silently reconcile it.

The separately supplied EduNova skills kit is not BBG architecture. Do not import EduNova/SIMS assumptions, dependencies, routes, naming or component patterns into BBG.

## 3. Decision labels

- **CONFIRMED:** explicitly decided by the product owner.
- **SOURCE:** stated in a supplied BBG architecture/database source.
- **PROPOSED:** recommended design requiring validation/approval where behaviour changes.
- **OPEN:** owner decision required; do not guess.
- **VERIFY:** inspect repository/runtime/schema.
- **FUTURE:** excluded unless separately approved.

## 4. Confirmed product decisions

### 4.1 Business contact privacy — CONFIRMED

Business phone number and email must not be visible on public storefronts or marketplace pages.

| Persona | Public storefront/marketplace | Private workspace |
|---|---|---|
| Guest | Phone/email hidden | No access |
| Registered consumer | Phone/email hidden | No access to business contact data |
| Business owner | Phone/email hidden | May see own business contact details |
| Authorized business staff | Phone/email hidden | May see only if assigned permission allows |
| Platform admin | Phone/email hidden | May see in authorized admin workspace |

Enforcement requirements:
- Public APIs must not serialize business phone/email in directory, business, product, promotion, search, storefront or related-content responses.
- Hiding values in Angular is not security. Use explicit public response DTO allowlists.
- Audit HTML, network responses, metadata, structured data, caches, exports and error/log payloads for leaks.
- Private workspace endpoints must enforce authentication, role/permission and tenant ownership.
- Business contact information and customer contact information submitted in an enquiry are separate data classes.
- Enquiry customer contact details are available only to the assigned/authorized business recipients and authorized platform admins, never to the public or unrelated tenants.
- Prevent shared/public caches from replaying private workspace responses.

### 4.2 Marketplace constraints — CONFIRMED from master requirements

- Public discovery of published businesses, products and promotions remains available.
- Cart and order actions remain excluded from the approved current public marketplace experience unless separately approved.
- Preserve approved Public Marketplace Landing and Product Catalogue Table/Grid benchmarks.
- Product/business card actions follow the approved master requirements.
- Product WhatsApp message includes product context when WhatsApp is enabled.
- Missing product price displays “Contact business for price”; never fabricate a price.
- Product reviews belong on product detail pages.
- Promotions support comments and reactions.
- Marketplace/storefront use pagination, not infinite scrolling.
- Do not activate inventory/purchasing future-scope workflows.

### 4.3 Open WhatsApp access decision — OPEN

Owner must confirm: **May a registered consumer initiate a WhatsApp connection with a business while the business phone number remains hidden from the UI/API?**

Until answered:
- Guest WhatsApp initiation is denied.
- Keep business phone/email private.
- Do not enable registered-consumer WhatsApp based on assumption.
- Build event tracking so it can support the eventual approved policy, but do not enable a prohibited caller class.
- Stop only the affected WhatsApp enablement slice; independent approved work may continue.

### 4.4 Enquiry submission decision — VERIFY / OPEN

Previous audit notes indicate the enquiry-create API requires an authenticated principal, while earlier product scope included guest enquiries. Inspect current routes/services. Ask whether guest enquiry submission is required before changing authentication. Do not weaken authentication or expose customer data without approval.

## 5. Roles and access matrix

Logical personas below do not define actual role names or permission keys. Discover real roles, permissions, route guards and tenant memberships in the repository/database.

| Capability | Guest | Registered consumer | Business owner/staff | Platform admin |
|---|---|---|---|---|
| Browse published businesses/products/promotions | Allow | Allow | Allow | Allow |
| See business phone/email publicly | Deny | Deny | Deny | Deny |
| See own business contact in workspace | N/A | Deny | Allow by permission | Allow by admin permission |
| See enquiry customer contact | Deny | Own enquiry only if applicable | Assigned/tenant-authorized enquiry | Authorized admin only |
| Submit enquiry | OPEN; verify policy | Allow per current policy | Consumer persona only where applicable | No implicit bypass |
| WhatsApp connect | Deny | OPEN | Own-business workflow only if supported | No implicit bypass |
| Directions/navigation | Deny | OPEN | OPEN, permission-scoped | OPEN, permission-scoped |
| Own business analytics | Deny | Deny | Own tenant only | Platform-wide by permission |
| Global text/branding/SEO management | Deny | Deny | Deny | Authorized admin only |

All authorization must be enforced server-side. Guards, hidden buttons and disabled controls are UX only.

## 6. Gap register — implementation scope

Audit each item before editing. Classify current state as implemented, partial, missing, broken, blocked by decision or not verifiable.

| ID | Gap | Required outcome | Priority |
|---|---|---|---|
| GAP-01 | Guest WhatsApp restriction | Guests cannot initiate; authenticated access follows owner-approved policy | P0 |
| GAP-02 | Web enquiry management | Eligible businesses receive, view, respond to and manage enquiries | P0 |
| GAP-03 | Logo correction | Correct BBG logo/brand assets across public and private surfaces | P1 |
| GAP-04 | Guest directions restriction | Guests cannot invoke navigation; authenticated roles follow approved policy | P0 |
| GAP-05 | Business contact privacy | Public phone/email hidden; authorized owner/admin workspace access | P0 |
| GAP-06 | WhatsApp connect tracking | Persist each accepted WhatsApp click/redirect for analytics/security | P1 |
| GAP-07 | Business engagement aggregation | Aggregate reviews, WhatsApp connects, comments and reactions | P1 |
| GAP-08 | Product/promotion view tracking | Record valid detail views and expose metrics | P1 |
| GAP-09 | Multi-device notifications | Fan out notifications to eligible active devices securely | P1 |
| GAP-10 | Editable platform text | Admin can edit approved content without code deployment | P2 |
| GAP-11 | OG/social metadata | Page-specific Open Graph/Twitter metadata and share images | P1 |
| GAP-12 | SEO/AEO | Technical SEO and factual answer-engine-ready content | P2 |

### GAP-01 — WhatsApp access gate

- Guests cannot start WhatsApp from business cards, product cards/details, storefronts or promotions.
- Show login/register guidance or hide/disable the CTA according to existing UX patterns.
- Backend must authorize before resolving/returning the destination.
- Never return a raw business phone number through a public API as a workaround.
- Prefer a backend-controlled click/redirect flow that validates access and records the event before redirect.
- Resolve destination from trusted business data; never accept an arbitrary client redirect URL.
- Preserve product name/context in the prefilled message.
- Track initiation/click/redirect only; never claim to know whether a conversation completed.

Acceptance: guest direct API call is denied and returns no phone; approved authenticated role succeeds; product context is correct; redirect cannot be manipulated; event is recorded once according to approved deduplication.

### GAP-02 — Web enquiry management

- Eligible published businesses receive enquiries under the approved guest/authenticated submission policy.
- Enquiries and message threads are tenant-scoped.
- Authorized business users can list, filter, open and respond; close/reopen only if existing state model and approved policy support it.
- Consumers can view only their own enquiry history/responses where supported.
- Append messages; do not overwrite previous messages.
- Validate required fields, lengths, rate limits, spam controls and safe rendering.
- Attribute every business response to its authenticated actor.
- Notify appropriate recipients according to notification preferences.
- Enquiry customer contact fields are never public or available to unrelated tenants.
- Determine business eligibility from actual approved publication/activation/subscription rules; do not invent an active-subscription requirement.

Inspect existing CUSTOMER_ENQUIRIES, ENQUIRY_MESSAGES, NOTIFICATIONS and AUDIT_LOGS before schema changes.

Acceptance: valid enquiry persists against correct tenant; unrelated tenant cannot list/read/respond; consumer accesses only own thread; message history remains; notifications/audit are correct; guest submission stays disabled until decision.

### GAP-03 — Logo correction

- Audit public landing, marketplace, authentication, workspace, admin, favicon, PWA manifest and default share image.
- Use approved BBG assets in repository; do not redraw or substitute a new brand.
- Keep merchant logos separate from BBG platform logo.
- Support light/dark variants and responsive sizing.
- Use existing asset/S3 pipeline; do not hardcode S3 URLs.
- No unrelated redesign.

Acceptance: correct BBG logo appears in intended BBG surfaces; merchant branding remains distinct; no broken images/layout shifts; favicon/manifest metadata uses approved assets.

### GAP-04 — Directions/navigation restriction

- Guests cannot activate directions from cards, storefronts, maps or detail pages.
- Do not leak protected coordinates/directions URLs through a guest-only API or client payload.
- Publicly displayed address and permission to launch navigation are separate concepts.
- Private/unpublished location remains private.
- Authenticated eligibility must be based on an approved role policy.

Acceptance: guest UI and direct API cannot invoke protected navigation; permitted authenticated user can; private location is not exposed; public browsing remains functional.

OPEN: confirm which authenticated roles (consumer, owner, staff, admin) may use directions.

### GAP-05 — Business contact privacy

- Apply Section 4.1 to all public endpoints and page types: directory, business details, products, promotions, search, related results, structured data, OG metadata, exports and caches.
- Use explicit allowlisted public DTOs; never serialize full DB rows/entities.
- Private owner endpoint requires authentication, tenant membership and permission.
- Admin endpoint requires platform-admin permission.
- Do not leak values through errors, logs, analytics, HTML source, hydration payloads or S3 metadata.
- Private responses must not be cached publicly.
- Do not break enquiry handling: customer contact fields remain available only to authorized recipients.

Acceptance: automated tests prove fields absent from public responses; browser/network/source checks show no leakage; own-business workspace access is permission-scoped; cross-tenant access fails; authorized admin access works.

### GAP-06 — WhatsApp connect event tracking

- Record each accepted initiation through a backend-controlled event/redirect.
- Minimum useful fields: event ID, tenant/business ID, optional product/content ID, actor ID if authenticated, anonymous session ID only if approved, timestamp, source surface, safe device/session reference and outcome.
- Do not store phone number, raw destination URL, tokens, full prefilled message or unnecessary fingerprint/IP data.
- Apply rate limits, idempotency/deduplication and retention.
- Distinguish attempted, accepted and redirected; never label as completed conversation.
- Define total vs unique connects and deduplication window.

Inspect CONTENT_VIEWS, AUDIT_LOGS, USER_SESSIONS and existing engagement patterns. Do not overload CONTENT_VIEWS unless its schema explicitly supports event types and indexes. Any new table requires DB skill review.

Acceptance: accepted event durable; rejected/guest action not counted successful; retries do not inflate counts; tenant-safe; no PII/secrets persisted.

### GAP-07 — Business engagement aggregation

Aggregate in business workspace:
- Product reviews and count/average only where a rating model exists.
- WhatsApp attempted/accepted/unique connects.
- Promotion comments.
- Promotion reactions/likes by supported type.
- Product and promotion views (GAP-08).

Requirements:
- Separate total events from unique actors/sessions.
- Date filters and daily/weekly/monthly grouping where existing dashboard patterns support it.
- Tenant-scoped metrics; platform-wide admin metrics only with admin permission.
- No consumer PII in aggregate dashboards.
- Distinguish no data from zero.
- Define timezone/date boundaries.
- Exclude soft-deleted/unpublished/moderated content from current-public metrics unless historical reporting is explicitly intended.

Acceptance: metrics reconcile to source records; tenant A cannot retrieve tenant B; admin totals reconcile where definitions match; date/time boundaries tested; empty state distinct from zero/error.

### GAP-08 — Product and promotion view tracking

- Record a view when a product detail or promotion detail is actually presented, not when a listing is fetched.
- Existing audit indicates CONTENT_VIEWS and POST /api/v1/engagement/views/record may exist. Verify exact contract and every detail-page call site before adding code.
- Do not duplicate existing calls.
- Define valid-view rules: bot filtering, deduplication, repeat views, preview/admin views, actor/session identity and visibility threshold if supported.
- Validate content is published and belongs to resolved tenant.
- Separate total and unique views.
- Minimize PII; IP retention requires approval.

Acceptance: correct content metric increments; list fetch is not counted as detail view; repeat refresh follows documented dedupe; unpublished/deleted/cross-tenant content is rejected; dashboard reconciles.

### GAP-09 — Notifications to all active devices

- Support multiple active device registrations per user.
- Registration is explicit, authenticated, revocable and secure.
- Protect provider/device tokens at rest; never expose tokens to other users.
- Support token rotation, logout/revocation, preferences, retry and invalid-token cleanup.
- Create one logical notification and fan it out to eligible devices; do not duplicate logical records.
- Keep in-app notification state distinct from provider delivery attempts.
- Respect opt-in and notification preferences.
- Do not include sensitive enquiry/contact details in lock-screen payloads.
- Existing toast system is transient in-app feedback, not push delivery.
- Select provider only after checking existing dependencies/configuration and owner approval for credentials/costs. Never hardcode secrets.

Inspect NOTIFICATION_PREFERENCES, NOTIFICATIONS and USER_SESSIONS. New device-token table requires DB skill and approval.

Acceptance: one logical notification, delivery attempts to all eligible devices, revoked devices excluded, invalid tokens deactivated, retries do not duplicate logical notifications, preferences respected, no sensitive payload/log leakage.

### GAP-10 — Editable platform text/content

- Admin-only content management for approved text: notices, help copy, footer text, marketplace static copy and SEO fields.
- Model content key, locale, publication state, version/audit actor and timestamps; effective dates if required.
- Keep security notices, validation rules, permission names and critical workflow copy code-owned unless approved.
- Never execute arbitrary HTML/JavaScript. Default to plain text or sanitized allowlisted rich text.
- Support draft/preview/publish/revert only if consistent with current admin patterns; otherwise implement controlled edit/publish.
- Public API returns published content only; drafts remain admin-only.
- Define cache invalidation and fallback copy.
- Inspect existing settings/content mechanisms before creating a table.

Acceptance: authorized admin edits/publishes; public page updates without deployment; drafts are private; markup is sanitized; missing keys fallback safely; audit identifies actor/time.

### GAP-11 — Open Graph and social metadata

- Audit existing StorefrontSeoService and actual rendering/SSR strategy first.
- Provide title, description, canonical, robots, OG title/description/type/url/image/site name and Twitter card/title/description/image per public page.
- Canonical host comes from trusted configuration, never untrusted Host header.
- Use public/authorized media only; use BBG default share image if none exists.
- No private S3 object keys, signed URLs, contact details or unpublished content in metadata.
- Ensure metadata is present in delivered HTML for crawler clients. If client-only Angular updates are insufficient, assess SSR/prerender/server metadata response.
- Structured data must match visible, factual content.

Acceptance: crawler-like requests receive page-specific metadata; images are publicly fetchable without exposing private assets; canonical/robots are correct; no phone/email leak; social preview validated.

### GAP-12 — SEO and AEO

Technical SEO:
- Unique title/description, stable canonical, correct robots and HTTP status.
- Sitemap includes only canonical, published, indexable public pages.
- Exclude workspace, account, admin, draft, enquiry and private routes from index/sitemap.
- Semantic headings, descriptive links, alt text, crawlable content and internal links.
- Avoid duplicate/thin pages, faceted crawl traps and query-string duplication.
- Accurate structured data only (Organization/LocalBusiness/Product/BreadcrumbList where appropriate).
- Pagination/canonical rules and performance/Core Web Vitals must not regress.

AEO:
- Clear factual business/product descriptions based on verified content.
- Answer-first summaries where useful, followed by details.
- FAQs only when real and maintained.
- Do not fabricate hours, services, prices, ratings, awards or claims.
- Keep entity information consistent across profile/storefront/schema/metadata.
- Use enquiry CTAs without exposing private phone/email.
- Never include private workspace or enquiry data in generated summaries.

Acceptance: sitemap is clean; private routes are noindex and absent; schema validates and matches visible content; titles/descriptions are unique; no fabricated or private data.

## 7. Analytics definitions required before coding

| Metric | Required definition |
|---|---|
| WhatsApp connects | Attempted vs accepted/redirected; not completed conversation |
| Unique connects | Unique actor/session within an agreed deduplication window |
| Product/promotion views | Total events vs unique actor/session |
| Reviews | Active/published vs hidden/removed |
| Comments | Active vs removed/moderated |
| Reactions | Supported active types and duplicate-user policy |
| Date range | Boundary semantics and timezone |
| Business scope | Tenant-owned records only |
| Admin scope | Platform-wide only with permission |

Do not invent definitions. Surface missing definitions in the plan and request approval.

## 8. Database requirements

The supplied DB design documents 68 tables and common columns: id, status, created_by, created_on, updated_by, updated_on. It uses A/Z soft deletion. The live schema may differ.

Inspect these existing candidates first:
- BUSINESS_PROFILES
- TENANTS, TENANT_MEMBERSHIPS, USER_ROLE_ASSIGNMENTS, ROLES, PERMISSIONS, ROLE_PERMISSIONS
- CUSTOMER_ENQUIRIES, ENQUIRY_MESSAGES
- PROMOTIONAL_POSTS, POST_MEDIA
- CONTENT_LIKES, COMMENTS, CONTENT_VIEWS, CONTENT_REPORTS, MODERATION_LOGS
- NOTIFICATION_PREFERENCES, NOTIFICATIONS, USER_SESSIONS
- AUDIT_LOGS

Rules:
- A documented table is not proof of a live migration or active use.
- Inspect live schema, migrations, DAO and services before any schema change.
- Use .agents/skills/db-design/SKILL.md before DB design/migration.
- Preserve mandatory common columns, A/Z soft delete, documented constraints and tenant isolation.
- Core Services own transactions.
- Do not hard-delete business/content/audit records without approval.
- No production migration without explicit approval, backup and recovery plan.
- Any proposed table must include data dictionary, indexes, FKs, retention, tenant scope and migration/rollback plan.

## 9. Frontend implementation constraints

- Angular 22 and frontend/CODING_STANDARDS.md are authoritative.
- Reuse current BBG routes, components, services, stores, theme tokens and design system.
- Preserve Modern Enterprise SaaS A, light/dark themes, approved BBG palette and benchmark screens.
- Smart/container components own API orchestration and permissions; presentational components remain reusable and HTTP-free.
- Typed models/DTOs; avoid any.
- Use existing Signals/RxJS patterns; no new state library without approval.
- Use stable @for tracking keys and simple templates.
- Include loading, empty, error/retry, permission-denied, success and partial-failure states.
- Confirm destructive actions; prevent duplicate submits; no success toast on failure.
- No private contact data in browser storage, logs, analytics or public state.
- Use existing S3 media upload and URL resolution; never hardcode S3 URLs/object keys.
- Responsive/mobile and keyboard accessibility required.

## 10. Backend implementation constraints

Preserve the seven logical layers exactly:
1. InDto — input/default structure; no business logic.
2. Controller — HTTP endpoint and request forwarding.
3. Versioned Services — DTO mapping, Core Services invocation and response.
4. Core Services — action validation, authorization, tenant scope, business rules and transaction ownership.
5. DAO — parameterized persistence using supplied DB connection/scalar args.
6. Model — legacy/reference only for new work unless repository proves otherwise.
7. Utils — reusable helpers, not business/persistence services.

Also:
- Preserve existing $resArr contract: status, msgArr, data.
- Preserve existing request envelopes and API versioning.
- Do not invent endpoints, fields, permissions, role names or response shapes.
- Use explicit public DTO allowlists; never serialize full entities.
- Enforce tenant scope before filtering/counting/pagination.
- Add rate limits/idempotency to event and enquiry endpoints.
- Never log passwords, tokens, phone/email, private messages, signed URLs or secrets.
- Test unauthorized, cross-tenant, IDOR and privacy cases.

## 11. Security and privacy

Deny by default. Server-side authorization is mandatory. Separate public and private DTOs. Test with at least two tenants. Minimize personal data. Document retention. Protect push tokens and private media. Keep sensitive details out of push payloads. Sanitize comments, enquiries and editable rich text. Prevent XSS, CSRF where applicable, SQL injection, IDOR, open redirects, mass assignment and cache leakage. Respect notification consent/preferences. Do not infer completed WhatsApp conversations from clicks.

## 12. Mandatory Antigravity workflow and skills

### Stage A — Read-only discovery

1. Confirm repo root, branch, HEAD and working tree using git status --short, git branch --show-current and git rev-parse HEAD.
2. Preserve all local modifications. Never stash, reset, checkout, clean, commit or push.
3. Read Section 2 source files and relevant BBG skills.
4. Read .agents/BBG_AGENT_SKILLS.md first; it is the current branch's consolidated BBG skill and operating-rule source.
5. If the detailed .agents/skills/new-dev, modify or db-design skill files are present in the working tree, load the applicable SKILL.md plus linked rules/resources/examples. If absent, follow the corresponding workflow in .agents/BBG_AGENT_SKILLS.md; do not invent a path or claim the detailed skill was loaded.
6. For DB changes, follow the Database Design workflow in .agents/BBG_AGENT_SKILLS.md and inspect any available detailed db-design skill before schema design.
7. Inspect actual Angular routes/components/services/stores/permissions, Yii routes/controllers/DTOs/versioned services/core services/DAOs, migrations, live schema and tests.
8. Search for existing WhatsAppService, enquiry endpoints, CONTENT_VIEWS, engagement view endpoint/call sites, COMMENTS, CONTENT_LIKES, moderation, dashboards, StorefrontSeoService, notification infrastructure and S3 media resolution.
9. Classify each gap: implemented / partial / missing / broken / blocked / not verifiable.
10. Provide evidence: exact file paths, endpoint names, table/migration references. Never claim an item exists without locating it.

### Stage B — Readiness and plan; no code edits

For every gap provide:
- User story and actors.
- Existing behaviour and evidence.
- Target behaviour.
- Role/permission matrix.
- Screens/routes/components.
- Existing/new API operations; mark UNKNOWN if not found.
- Request/response DTO mapping.
- State ownership.
- DB impact/migration.
- Security/privacy/tenant controls.
- Acceptance criteria and test plan.
- Files to create/modify.
- Risks, dependencies and open decisions.

Split into small reviewable slices. Present the plan and wait for owner approval before editing. If a slice is blocked by an OPEN decision, stop that slice; independent approved slices may proceed only if they do not depend on it.

### Stage C — Implementation

Follow applicable BBG skill. Implement approved slices end-to-end. Extend existing modules instead of duplicating. Preserve API compatibility unless approved. No speculative endpoints, permission keys, tables or columns. No unrelated refactor. No production migration without approval. Do not overwrite local changes. Do not commit/push unless separately requested.

### Stage D — Verification

Frontend: actual configured Angular build, scoped tests, lint/type checks if configured, responsive/light-dark/accessibility checks, loading/error/empty/permission states, and public contact leak checks across DOM/network/metadata/logs.

Backend: configured PHP syntax/static checks, unit/DAO/API tests, $resArr and request-envelope compatibility, authorization, cross-tenant/IDOR, rate limit/idempotency and transaction rollback.

Database: migration test/dry run, schema diff, indexes/FKs/unique constraints, common columns, A/Z soft deletion and tenant isolation.

SEO/social: crawler-like HTML inspection, canonical/robots/sitemap/OG/Twitter/structured data and private-route exclusion.

Report exact commands and results. Mark NOT RUN with reason when blocked. Never claim a test/build passed unless actually run.

### Stage E — Review and handover

Review full diff for scope, architecture, security, privacy, accessibility, compatibility and tests. Fix must-fix findings. Append implementation log. Report files, APIs, permissions, tables, migrations, decisions, verification and open risks. Leave Git commit/push to the owner unless separately requested.

## 13. Release acceptance checklist

### Privacy/access
- [ ] Business phone/email absent from every public API and public HTML/metadata.
- [ ] Owner sees own business contact only in authorized workspace.
- [ ] Admin sees contact only in authorized admin workspace.
- [ ] Staff access permission-scoped.
- [ ] Enquiry contact data tenant/actor-scoped.
- [ ] Guest WhatsApp and directions blocked.
- [ ] Registered-consumer WhatsApp and authenticated directions policies decided and tested.

### Enquiries
- [ ] Eligible businesses receive enquiries under approved submission policy.
- [ ] Enquiry list/detail/respond is tenant-safe.
- [ ] Consumer sees only own thread.
- [ ] Message history preserved and responses attributed.
- [ ] Notifications and audit records correct.

### Engagement/analytics
- [ ] WhatsApp initiation events recorded.
- [ ] Product/promotion detail views recorded with documented dedupe.
- [ ] Business metrics include reviews, WhatsApp, comments, reactions and views.
- [ ] Total/unique counts distinct and documented.
- [ ] Admin aggregates reconcile.
- [ ] Soft-deleted/unpublished/moderated content follows defined metric policy.

### Notifications
- [ ] One logical notification fans out to eligible devices.
- [ ] Device registration/revocation/token rotation work.
- [ ] Preferences, retries and invalid tokens handled.
- [ ] Sensitive details excluded from push payloads.

### Content/brand/discoverability
- [ ] Correct BBG logo across relevant surfaces.
- [ ] Admin edits approved text without deployment.
- [ ] Draft content is private.
- [ ] OG/Twitter metadata is page-specific and crawler-readable.
- [ ] Sitemap/robots/canonical/structured data accurate.
- [ ] SEO/AEO factual; no private data or fabricated claims.

### Engineering
- [ ] BBG skills and seven-layer architecture followed.
- [ ] Existing APIs/schema/UI benchmarks preserved unless approved.
- [ ] No secrets/PII in logs/public DTOs.
- [ ] No unapproved dependencies.
- [ ] Build/tests/lint/manual checks reported truthfully.
- [ ] No unrelated files or local changes overwritten.

## 14. Suggested delivery order

1. P0 privacy/access: GAP-05, GAP-01, GAP-04.
2. P0 enquiries: GAP-02 after submission and business-eligibility decisions.
3. P1 event tracking: GAP-06 and GAP-08.
4. P1 analytics: GAP-07 after metric definitions.
5. P1 logo/social metadata: GAP-03 and GAP-11.
6. P1 multi-device notifications: GAP-09 after provider/token decisions.
7. P2 editable content: GAP-10.
8. P2 SEO/AEO: GAP-12.

This is a proposed dependency order, not blanket authorization.

## 15. Open decisions register

| ID | Decision | Needed before |
|---|---|---|
| DEC-01 | May registered consumers initiate WhatsApp while phone remains hidden? | GAP-01/GAP-06 enablement |
| DEC-02 | Can guests submit web enquiries? | GAP-02 guest flow |
| DEC-03 | Which authenticated roles can use directions? | GAP-04 |
| DEC-04 | What exactly makes a business eligible/active for enquiries? | GAP-02 |
| DEC-05 | WhatsApp/view deduplication window and unique-event definition | GAP-06/GAP-08/GAP-07 |
| DEC-06 | Business timezone and reporting period boundaries | GAP-07 |
| DEC-07 | Push provider, consent and credentials/cost approval | GAP-09 |
| DEC-08 | Device token retention/revocation policy | GAP-09 |
| DEC-09 | Editable content scope, locales and rich-text policy | GAP-10 |
| DEC-10 | SSR/prerender/server metadata approach if crawler HTML is incomplete | GAP-11/GAP-12 |
| DEC-11 | Analytics event retention period | GAP-06/GAP-08 |
| DEC-12 | Admin access to aggregates only vs individual event detail | GAP-07 |

Do not invent answers. Record owner decisions in this document or an approved decision log.

## 16. Implementation log

Append entries; never rewrite earlier entries.

### YYYY-MM-DD — Antigravity — branch name
- Requirement slice:
- Plan approved: yes/no; decision reference:
- Current-state evidence:
- Files created/modified:
- APIs/permissions/tables affected:
- Migration: none / proposed / approved / applied (environment):
- Decisions and deviations:
- Acceptance criteria: AC-01 PASS / AC-02 FAIL / AC-03 NOT RUN (reason):
- Verification commands and exact results:
- Review findings and resolution:
- Open items/risks:
- Git commit/push: not performed unless separately requested.

---

**End of BBG Marketplace & Workspace Gap-Closure Implementation Requirements.**
