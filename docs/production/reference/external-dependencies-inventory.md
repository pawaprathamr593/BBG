# External Dependencies Inventory

| Dependency | Usage in BBG | Source Evidence | Production Readiness Status |
|---|---|---|---|
| AWS S3 (`ap-south-1`) | Product/promotion/logo media, payment proofs, private PAN card documents | `backend/src/Utils/AwsS3Storage.php`, `frontend/src/environments/environment.production.ts` | **Pending verification** (confirm prod bucket, IAM role, CORS, Block Public Access) |
| Google Fonts (`Inter`, `Outfit`) | Typography loaded in `index.html` | `frontend/src/index.html` | Active external CDN (fallback system fonts configured) |
| OpenStreetMap Nominatim | Reverse geocoding when merchant clicks "Use my location" in business registration | `frontend/src/app/features/business-registration/business-registration.ts` | Optional; manual address entry works if unavailable |
| WhatsApp Deep Links (`wa.me`) | Direct buyer-to-merchant enquiry links on marketplace & storefronts | `frontend/src/app/core/whatsapp/whatsapp.service.ts` | Stateless client-side URL; no API key required |
| Google / Facebook / Instagram / Apple OAuth | Optional social login providers | `backend/src/Services/Implementations/AuthServices.php`, `.env.example` | **Pending confirmation** (production client IDs/secrets & redirect URIs required) |
| DNS & TLS Provider (`bbg.bavdhancitizensforum.org`) | Public domain resolution & HTTPS certificate | `docker/nginx/prod.conf` | **Pending external action** |
