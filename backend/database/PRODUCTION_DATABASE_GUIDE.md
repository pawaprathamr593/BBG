# BBG Production Database Guide

**Database Engine:** MySQL 8.4 (`InnoDB`, `utf8mb4`)  
**Schema Name:** `bbg`  
**Total Tables:** 84  
**Full SQL Dump (Schema + Data):** [`backend/database/dumps/bbg_full_dump_20261130.sql`](./dumps/bbg_full_dump_20261130.sql)

---

## 1. Global Schema Conventions

Every core table follows the BBG 5-column audit and soft-delete standard:

| Column | Type | Purpose |
|---|---|---|
| `status` | `VARCHAR(1)` / `CHAR(1)` | `'A'` = Active, `'Z'` = Soft-deleted |
| `created_by` | `INT UNSIGNED NULL` | User ID of creator |
| `created_on` | `DATETIME` | Creation timestamp (`CURRENT_TIMESTAMP`) |
| `updated_by` | `INT UNSIGNED NULL` | User ID of last updater |
| `updated_on` | `DATETIME` | Last update timestamp (`ON UPDATE CURRENT_TIMESTAMP`) |

---

## 2. Production Table Inventory (84 Tables)

### 2.1 Identity, Auth & RBAC (8 tables)
| Table | Engine | Approx. Rows | Purpose |
|---|---|---|---|
| `USERS` | InnoDB | 26 | Platform & consumer user accounts |
| `USER_IDENTITIES` | InnoDB | 0 | Linked social/OAuth login identities |
| `USER_SESSIONS` | InnoDB | 512 | Refresh-token sessions & device metadata |
| `ROLES` | InnoDB | 10 | Platform & tenant RBAC roles |
| `PERMISSIONS` | InnoDB | 76 | Granular permission catalogue |
| `ROLE_PERMISSIONS` | InnoDB | 339 | Role-to-permission mappings |
| `USER_ROLE_ASSIGNMENTS` | InnoDB | 47 | User role assignments (platform & tenant-scoped) |
| `AUDIT_LOGS` | InnoDB | 0 | Security & administrative audit trail |

### 2.2 Tenants, Business Onboarding & PAN Compliance (13 tables)
| Table | Engine | Approx. Rows | Purpose |
|---|---|---|---|
| `TENANTS` | InnoDB | 15 | Business tenant records & tenant status |
| `TENANT_MEMBERSHIPS` | InnoDB | 19 | User-to-tenant memberships & invitations |
| `TENANT_MODULES` | InnoDB | 16 | Enabled modules per tenant |
| `TENANT_SETTINGS` | InnoDB | 0 | Tenant-specific configuration |
| `BUSINESS_PROFILES` | InnoDB | 16 | Active business onboarding, approval & profile data |
| `STOREFRONT_SETTINGS` | InnoDB | 16 | Public storefront configuration & publish state |
| `BUSINESS_TAX_IDENTIFIERS` | InnoDB | 0 | Encrypted PAN (`AES-256-GCM`), HMAC fingerprint, masked PAN & verification status |
| `BUSINESS_PAN_DOCUMENTS` | InnoDB | 0 | Private S3 object keys & metadata for PAN card documents |
| `BUSINESS_PAN_REQUIREMENTS` | InnoDB | 0 | Per-business PAN compliance requirement (`NOT_REVIEWED` / `REQUIRED` / `NOT_REQUIRED`), due date & reason |
| `BBG_BCN_SERIAL_COUNTER` | InnoDB | 1 | Atomic Bavdhan Contribution Number (BCN) sequence |
| `BUSINESS_APPLICATIONS` | InnoDB | 0 | Dormant migration table (unused by active onboarding) |
| `BUSINESS_APPLICATION_DOCUMENTS` | InnoDB | 0 | Dormant migration table (unused by active onboarding) |
| `BUSINESS_APPLICATION_REVIEWS` | InnoDB | 0 | Dormant migration table (unused by active onboarding) |

### 2.3 Subscriptions, Plans & Billing (7 tables)
| Table | Engine | Approx. Rows | Purpose |
|---|---|---|---|
| `PLANS` | InnoDB | 6 | Subscription tiers & pricing |
| `PLAN_ENTITLEMENTS` | InnoDB | 44 | Feature entitlements per plan |
| `TENANT_SUBSCRIPTIONS` | InnoDB | 14 | Tenant subscription lifecycle, validity & BCN |
| `SUBSCRIPTION_PAYMENT_PROOFS` | InnoDB | 9 | Uploaded payment receipts & review state |
| `TENANT_SUBSCRIPTION_PAYMENT_INSTRUCTIONS` | InnoDB | 8 | Snapshotted UPI/QR instructions per request |
| `TENANT_SUBSCRIPTION_REVIEW_HISTORY` | InnoDB | 7 | Append-only admin verification timeline |
| `PLATFORM_PAYMENT_QR_CONFIG` | InnoDB | 0 | Versioned platform UPI/QR payment configuration |

### 2.4 Marketplace, Catalogue, Promotions & Engagement (17 tables)
| Table | Engine | Approx. Rows | Purpose |
|---|---|---|---|
| `CATEGORIES` | InnoDB | 3 | Platform business & product categories |
| `TENANT_PRODUCT_CATEGORIES` | InnoDB | 2 | Tenant-specific product categories |
| `UNITS_OF_MEASURE` | InnoDB | 3 | Product measurement units |
| `PRODUCTS` | InnoDB | 6 | Catalogue products & services |
| `PRODUCT_VARIANTS` | InnoDB | 0 | Product variant SKUs & pricing |
| `PRODUCT_MEDIA` | InnoDB | 7 | Product images/videos (S3 keys) |
| `PRODUCT_REVIEWS` | InnoDB | 6 | Customer product reviews & ratings |
| `PRODUCT_REVIEW_MEDIA` | InnoDB | 2 | Review media attachments |
| `PRODUCT_REVIEW_REPORTS` | InnoDB | 0 | Reported reviews queue |
| `PRODUCT_REVIEW_VOTES` | InnoDB | 6 | Helpful votes on reviews |
| `PROMOTIONAL_POSTS` | InnoDB | 2 | Business promotional posts & offers |
| `POST_MEDIA` | InnoDB | 1 | Promotional post media (S3 keys) |
| `COMMENTS` | InnoDB | 0 | Threaded comments on promotional posts |
| `CONTENT_LIKES` | InnoDB | 5 | Post reactions (`LIKE`, `LOVE`, `HAHA`, `WOW`, `SAD`, `ANGRY`) |
| `CONTENT_REPORTS` | InnoDB | 0 | Reported post moderation queue |
| `CONTENT_VIEWS` | InnoDB | 0 | Post view tracking |
| `MODERATION_LOGS` | InnoDB | 0 | Platform moderation audit logs |

### 2.5 Customers, Carts, Orders, Enquiries & Notifications (14 tables)
| Table | Engine | Approx. Rows | Purpose |
|---|---|---|---|
| `CUSTOMER_IDENTITIES` | InnoDB | 8 | Customer identity profiles |
| `CUSTOMER_ADDRESSES` | InnoDB | 3 | Saved delivery/billing addresses |
| `TENANT_CUSTOMERS` | InnoDB | 3 | Business-scoped customer directory |
| `CUSTOMER_ENQUIRIES` | InnoDB | 0 | Buyer-to-business enquiries |
| `ENQUIRY_MESSAGES` | InnoDB | 2 | Enquiry conversation thread |
| `CARTS` | InnoDB | 0 | Shopping carts |
| `CART_ITEMS` | InnoDB | 0 | Cart line items |
| `ORDERS` | InnoDB | 0 | Storefront orders |
| `ORDER_ITEMS` | InnoDB | 2 | Order line items |
| `ORDER_FULFILMENTS` | InnoDB | 0 | Fulfilment & dispatch tracking |
| `ORDER_STATUS_HISTORY` | InnoDB | 0 | Order status transition log |
| `PAYMENTS` | InnoDB | 0 | Order payment records |
| `PAYMENT_TRANSACTIONS` | InnoDB | 0 | Payment gateway/manual transaction log |
| `REFUNDS` | InnoDB | 0 | Refund records |
| `INVOICES` | InnoDB | 0 | Generated invoices |
| `NOTIFICATIONS` | InnoDB | 0 | User notifications |
| `NOTIFICATION_PREFERENCES` | InnoDB | 2 | User notification preferences |

### 2.6 Modules, Stores, Inventory & Expenses (22 tables)
| Table | Engine | Approx. Rows | Purpose |
|---|---|---|---|
| `MODULES` | InnoDB | 16 | Platform module registry |
| `MODULE_DEPENDENCIES` | InnoDB | 0 | Inter-module dependency rules |
| `STORES` | InnoDB | 0 | Physical store/branch records |
| `SUPPLIERS` | InnoDB | 0 | Supplier directory |
| `PURCHASE_ORDERS` | InnoDB | 0 | Supplier purchase orders |
| `PURCHASE_ORDER_ITEMS` | InnoDB | 0 | Purchase order line items |
| `GOODS_RECEIPTS` | InnoDB | 0 | Goods receipt notes |
| `GOODS_RECEIPT_ITEMS` | InnoDB | 0 | Goods receipt line items |
| `STOCK_LOCATIONS` | InnoDB | 0 | Warehouse/store stock locations |
| `STOCK_BALANCES` | InnoDB | 0 | Current stock quantities |
| `STOCK_MOVEMENTS` | InnoDB | 0 | Stock ledger movements |
| `STOCK_ADJUSTMENTS` | InnoDB | 0 | Inventory adjustments |
| `STOCK_ADJUSTMENT_ITEMS` | InnoDB | 0 | Adjustment line items |
| `STOCK_COST_LAYERS` | InnoDB | 0 | FIFO/cost layer tracking |
| `STOCK_COST_ALLOCATIONS` | InnoDB | 0 | Cost allocations |
| `STOCK_RESERVATIONS` | InnoDB | 0 | Order stock reservations |
| `STOCK_TRANSFERS` | InnoDB | 0 | Inter-location transfers |
| `STOCK_TRANSFER_ITEMS` | InnoDB | 0 | Transfer line items |
| `EXPENSE_CATEGORIES` | InnoDB | 0 | Business expense categories |
| `EXPENSES` | InnoDB | 0 | Business expense ledger |
| `CASH_SESSIONS` | InnoDB | 0 | POS cash register sessions |
| `CASH_MOVEMENTS` | InnoDB | 0 | POS cash drawer movements |

*(Total across all sections: 8 + 13 + 7 + 17 + 17 + 22 = **84 tables**.)*

---

## 3. Production Security & Required Environment Variables

Before starting the backend against production:

1. **Secrets (never commit to Git):**
   - `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`
   - `AUTH_ACCESS_TOKEN_SECRET` (`openssl rand -hex 32`)
   - `BBG_PUBLIC_ID_SALT` (`openssl rand -hex 32`)
   - `PAN_ENCRYPTION_KEY` (`openssl rand -hex 32`) — AES-256-GCM key for `BUSINESS_TAX_IDENTIFIERS.pan_number_encrypted`
   - `PAN_HMAC_KEY` (`openssl rand -hex 32`) — HMAC-SHA256 key for `BUSINESS_TAX_IDENTIFIERS.pan_fingerprint`
2. **Private S3 Bucket:**
   - Ensure `AWS_S3_BUCKET` blocks all public access (`BlockPublicAcls`, `BlockPublicPolicy`).
   - PAN documents under `tenants/*/pan/*` are accessed exclusively via short-lived presigned URLs (`AWS_S3_URL_TTL_MINUTES=10`).
3. **Production Database Hardening:**
   - Use a dedicated least-privilege MySQL application user (`SELECT`, `INSERT`, `UPDATE`, `DELETE`, `EXECUTE` only — no `SUPER`, `DROP`, or `FILE` privileges in app runtime).
   - Enable automated daily RDS/MySQL snapshots + binary logging (`binlog_format=ROW`) for point-in-time recovery.

---

## 4. Production Import & Backup Commands

### Restore Full Dump into a Fresh Production Database
> **Warning:** Only run against a fresh/target database after taking a backup.

```bash
mysql -h <PROD_HOST> -u <PROD_USER> -p <PROD_DATABASE> < backend/database/dumps/bbg_full_dump_20261130.sql
```

### Schema-Only Dump (for Clean Production Provisioning without Dev/Test Rows)
```bash
mysqldump -h <SOURCE_HOST> -u <USER> -p --no-data --no-tablespaces --routines --triggers --events --set-gtid-purged=OFF bbg > bbg_schema_only.sql
```

### Take a Consistent Production Backup
```bash
mysqldump -h <PROD_HOST> -u <USER> -p --no-tablespaces --single-transaction --routines --triggers --events --set-gtid-purged=OFF bbg | gzip > bbg_backup_$(date +%Y%m%d_%H%M%S).sql.gz
```
