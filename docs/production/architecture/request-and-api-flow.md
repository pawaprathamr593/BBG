# Request & API Flow

```mermaid
sequenceDiagram
    participant B as Browser (Angular 22 SPA)
    participant N as Nginx (:443)
    participant P as Yii 3 PHP-FPM (:9000)
    participant D as MySQL 8.4 (bbg)
    participant S as AWS S3 (ap-south-1)

    B->>N: GET /businesses (deep link)
    N-->>B: 200 index.html (no-cache) + hashed JS/CSS (immutable)

    B->>N: POST /api/v1/business/pan/upload-url (Bearer JWT)
    N->>P: FastCGI /var/www/html/public/index.php
    P->>D: Verify user + tenant permission (business.update)
    P->>S: Generate 10-min presigned PutObject URL
    P-->>B: $resArr SUCCESS { upload_url, object_key }

    B->>S: PUT presigned upload_url (PAN PDF/Image)
    S-->>B: 200 OK

    B->>N: POST /api/v1/business/pan/save
    N->>P: FastCGI
    P->>S: headObject + getObjectPrefix (magic bytes)
    P->>D: AES-256-GCM encrypt & insert BUSINESS_TAX_IDENTIFIERS + BUSINESS_PAN_DOCUMENTS
    P-->>B: $resArr SUCCESS { pan_masked, verification_status: PENDING }
```
