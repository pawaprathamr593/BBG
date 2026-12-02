# API Route Inventory

**Source of Truth:** [`backend/config/common/routes.php`](../../../backend/config/common/routes.php)  
**Verified Route Count:** 194 routes (2 `GET` routes + 192 `POST` `/api/v1/*` routes)

## Route Modules Summary

| Module | Base Prefix | Controller | Key Capabilities |
|---|---|---|---|
| Root / Health | `GET /` | `IndexAction` | API root response |
| Auth & Sessions | `/api/v1/auth/*` | `AuthController` | Register, login, refresh cookie rotation, logout, social OAuth, active sessions, profile |
| Marketplace (Public) | `/api/v1/marketplace/*` | `MarketplaceController` | Home, businesses, products, categories, storefronts, promotions (never exposes PAN) |
| Business & PAN | `/api/v1/business/*` | `BusinessController` | Draft save, application submit/resubmit, storefront publish/unpublish, media upload, **PAN get/upload-url/save** |
| Tenant & Team | `/api/v1/tenant/*` | `TenantController` | Members, roles, permissions, team invitations |
| Catalogue | `/api/v1/catalogue/*` | `CatalogueController` | Products, variants, categories, units, product media upload |
| Promotions | `/api/v1/promotions/*` | `PromotionController` | Merchant promotional posts & post media |
| Engagement | `/api/v1/engagement/*` | `EngagementController` | Post reactions, threaded comments, reports, views |
| Product Reviews | `/api/v1/reviews/*` | `ProductReviewController` | Reviews, review media, helpful votes, review reports |
| Cart & Orders | `/api/v1/cart/*`, `/api/v1/orders/*` | `CartController`, `OrderController` | Cart operations, checkout, order fulfilment, status history |
| Enquiries | `/api/v1/enquiries/*` | `EnquiryController` | Customer-to-business enquiries & messages |
| Customers | `/api/v1/customers/*` | `CustomerController` | Customer addresses & tenant customer directory |
| Subscriptions & Payments | `/api/v1/subscriptions/*`, `/api/v1/payments/*` | `SubscriptionController`, `PaymentController` | Plans, payment instructions, staged checkout (`checkout/upload-url`, `checkout/submit`), cancel, detail, renewals, upgrades, payment proofs, invoices |
| Dashboard | `/api/v1/dashboard/*` | `DashboardController` | Business & personal dashboard summaries |
| Platform Admin | `/api/v1/admin/*` | `AdminController` | Users, business approvals, **PAN queue/detail/verify/reject/requirement**, **subscription list/detail/approve/reject/attachments**, QR config, categories, plans, moderation, analytics, `/api/v1/admin/health/summary` |

All `/api/v1/*` endpoints return the `$resArr` envelope (`status`, `msgArr`, `data`) and are reverse-proxied by Nginx with `Cache-Control: no-store`.
