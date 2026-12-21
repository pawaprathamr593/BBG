# BBG Frontend Implementation Notes

## Scope implemented on this branch

- The BBG public marketplace remains the discovery entry point, with homepage business search, category discovery, published business cards, promotions and a business-owner registration call to action.
- Business storefronts use a separate layout with business branding, their own header/navigation/footer, and dedicated Home, About, Products, Promotions and Contact routes.
- Storefronts reuse the existing public business, product and promotion records. No duplicate catalogue or business records are created.
- Storefront contact pages support direct phone, email and enabled WhatsApp links. Signed-in customers can submit enquiries using the existing POST /api/v1/enquiries/create contract. The customer must sign in before submitting; the originating storefront URL is retained.
- Product pages support variant selection, quantity input and authenticated add-to-cart using the existing cart API. Variant selection is required for variant products.
- Each business has a separate customer cart. The cart page supports quantity updates, item removal, clearing and checkout with the backend-required shipping-address fields. Checkout confirmation explicitly shows the order as UNPAID; no payment is collected or implied.
- Storefront customer sign-in/registration returns to the originating storefront. Signed-in storefront customers can open their account and sign out.
- Authentication route guards restore the rotating refresh-token session before deciding access.
- Entrepreneur workspace loads the user's active tenant memberships and provides a business selector. Tenant-scoped actions receive the selected tenant_id automatically, while the backend remains responsible for membership, permission and resource checks. Switching business context clears the previous response/payload state and invalidates in-flight requests so a late response cannot repopulate data from the previous tenant.
- Permission context retains verified platform permissions while clearing the previous tenant snapshot before a context change. The client applies only the latest in-flight permission response, rejects a response whose returned `tenant_id` does not match the requested context (platform request `0` maps to response `null`), and invalidates outstanding permission requests on logout or a new authentication response. Tenant activation also ignores late responses from an older selection. The platform-admin route remains protected by verified PLATFORM scope; navigation does not expose admin links to users without that verified scope.
- Light/dark/system theme preference is supported across public, authentication, storefront and workspace layouts.
- Route metadata, canonical URLs, Open Graph metadata, private-route noindex directives and JSON-LD are managed centrally. Storefront pages use public business details; product and promotion pages use their existing public API data.
- A sitemap generator is available as npm run generate:sitemap. It reads public businesses, products and promotions from the existing API, writes public/sitemap.xml, and adds the configured sitemap URL to public/robots.txt.
- PWA manifest, icon, offline fallback and a public-shell service worker are included. The service worker excludes API and sensitive/private paths from caching.
- Responsive styling, keyboard skip links, visible focus states and reduced-motion handling are retained or applied to the updated layouts.

## Consumer account profile

- Added the authenticated `/consumer/profile` page and linked it from the Consumer workspace Profile section.
- The form reads the current account through `POST /api/v1/auth/profile` and saves through `POST /api/v1/auth/profile/update`.
- The request contains only the backend-confirmed `full_name`, `email` and `mobile` fields. The UI applies the checked-in validation limits and keeps the server response as the authoritative updated account snapshot.
- This is the global BBG user profile. The separate customer identity record is created lazily by the backend on first read; its workspace read action is deliberately not auto-run when the Profile section opens. The address-book routes are tenant-scoped and remain generic until integrated into a storefront with the correct tenant context.
- Profile image editing is not exposed because the update route does not accept a profile-image field.
- The checked-in update service does not perform an email OTP check or reset the existing email-verification timestamp when an email is changed; confirm the intended account-verification policy before production use.

## Customer identity and address-book boundary

- `POST /api/v1/customers/profile` resolves the signed-in user from the bearer token and creates a `CUSTOMER_IDENTITIES` record from the Auth profile if one does not already exist. It returns the customer identity `id`, `user_id`, `full_name`, `email` and `mobile`; this is separate from the global Auth profile.
- Address list/create/update/delete/default operations require a positive `tenant_id`. The backend verifies the tenant is eligible and resolves or creates a `TENANT_CUSTOMERS` record for the signed-in customer. The address book is therefore scoped to each business/storefront, not global.
- The confirmed address fields are `address_label`, `recipient_name`, `mobile`, `address_line_1`, `address_line_2`, `city`, `state`, `postal_code`, `country_code` and `is_default`. `address_line_1` is required (190 characters); optional limits are label 50, recipient 150, mobile 25, line 2 190, city/state 100 and postal code 15. Country defaults to `IN` and must be two characters.
- Update/delete/default also require a positive `address_id`. Delete is a soft delete. Default changes are transactional and clear the prior default for that tenant-customer pair.
- A dedicated address book should be integrated into the business-specific storefront/checkout flow once the frontend has a trustworthy selected tenant ID. Do not create a global address list or trust a manually entered tenant ID.

## Tenant-scoped customer address API client

- Added `CustomerAddressService` with typed address/list/mutation contracts for the registered Customer API actions.
- Every operation requires a positive tenant context; update, delete and default additionally require a positive address ID. The service sends only the confirmed `customerParam` envelope and exact backend action names.
- The backend service resolves the authenticated customer's tenant-customer record and verifies tenant eligibility; the frontend-supplied tenant ID is context only and is never treated as authorization.
- Unit tests cover list/create/update/delete/default request payloads, invalid identifiers and backend failure propagation.
- This is an API foundation only. No global address book or standalone address screen was added. Storefront checkout must pass the `tenant_id` from its loaded `MarketplaceBusiness` record, and backend eligibility checks remain authoritative.

## Data and contract constraints

The public home-summary response exposes categories, businesses and promotions. It does not provide verified monthly business rankings or monthly product rankings. The homepage therefore does not invent a "top business" or "top product" list, rank, rating, sales count or popularity score. A ranking feature still needs an approved ranking methodology and backend response.

The current business-directory contract supports search, category, city and state filters, but not locality-specific filtering. Locality discovery needs an approved API contract extension.

The current public product queries do not return product media records. The public business detail API returns logo and cover image fields, but no full gallery or service catalogue endpoint was identified. Product image galleries, business gallery pages and structured service catalogues therefore remain unavailable until the public API exposes those records.

The management workspace uses the registered backend routes and module envelopes. Actions with contract-dependent request fields retain a JSON payload editor rather than guessing DTO fields. The backend status documentation marks broader tenant member management, notifications, expense/cash workflows, invoice generation, payment gateway integration and OAuth provider integration as unimplemented or guarded. Those are not presented as completed frontend capabilities. Inventory and purchasing remain future scope and have no active frontend routes.

No backend endpoint, DTO, database table, authentication policy, permission seed, tenant policy or business rule was changed by this frontend work.

## Local API development

The development environment uses a same-origin API base (`apiBaseUrl: ''`). Running `npm start` attaches `proxy.conf.json` to the Angular development server; requests under `/api/**` are forwarded to `http://localhost:8080`. Keep the Yii API running at that address. This avoids browser CORS preflights during local development without changing API paths, methods, request envelopes, cookies or CSRF headers.

The proxy is development-only. The production environment also uses relative API paths and expects the deployment web server/reverse proxy to forward `/api` to Yii. If a deployment intentionally uses different origins, configure credentialed CORS in the backend with an explicit allowed origin; do not use `Access-Control-Allow-Origin: *` with refresh cookies.

## PWA cache policy

The service worker caches only the static application shell, approved /assets/ and /icons/ files, and hashed application bundles. Requests with query strings, API paths and URL paths containing authentication, token, payment, proof, admin, tenant, upload or media markers are excluded. No runtime caching of API responses, user profiles, tenant records, order state or payment information is enabled. The worker does not force immediate activation over an existing open application; the updated worker takes control after the previous worker's clients close.

## SEO / AEO / GEO release requirements still requiring deployment configuration

- Set BBG_PUBLIC_ORIGIN and BBG_API_BASE_URL, then run npm run generate:sitemap during a release build. The generator has not been run against production data in this implementation session.
- Verify server-side rendering or prerendering for public discovery and storefront routes. This Angular client-rendered change alone does not guarantee crawler-visible dynamic business content.
- Configure server fallback for Angular routes and verify robots, canonical, JSON-LD, Open Graph and 404 responses with production URLs.
- Add business-specific structured-data types only when the business category and verified fields support them; generic LocalBusiness is the current conservative fallback.
- Build substantial city/locality/category landing pages only when there is unique, useful content and an approved public data contract; avoid thin or duplicate programmatic SEO pages.

## Verification

GitHub Actions Frontend validation run 43561809920 completed successfully on 14 November 2026 for commit `4ced0488c8b753c496fe2275cd536ff1ffb27264`:
- npm ci: passed
- Sitemap generator syntax check: passed
- Angular production build: passed
- Unit tests: passed

The build has non-blocking component stylesheet budget warnings, including the storefront cart and existing business directory/home styles. Browser accessibility review, Lighthouse/SEO audit, end-to-end user journeys, real-device PWA install/offline testing and production URL verification remain outstanding. No merge or deployment was performed.

## Storefront checkout saved addresses

- The existing cart page loads the selected storefront business detail and uses `business.tenant_id` as the context for saved address operations.
- Checkout loads the current business's saved addresses, applies the default address when one exists, and allows the customer to select another saved address or enter a different delivery address.
- Customers can explicitly save the current shipping details for that business or set the selected saved address as that business's default. Address-book failures are shown separately and do not block manual checkout address entry.
- Checkout continues to submit the existing `shipping_address` object to the Cart API. It does not send a new address ID or alter the checkout contract. The backend remains authoritative for tenant eligibility and ownership.
