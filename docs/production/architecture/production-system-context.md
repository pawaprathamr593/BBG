# Production System Context

```mermaid
flowchart TB
    Consumer["Public Consumer / Buyer"] -->|HTTPS| BBG["BBG Platform\nhttps://bbg.bavdhancitizensforum.org/"]
    Merchant["Business Owner / Staff"] -->|HTTPS| BBG
    Admin["BBG Platform Admin"] -->|HTTPS| BBG
    BBG -->|"Presigned S3 URLs\n& Object Verification"| S3["AWS S3 (ap-south-1)\nMedia & Private PAN Docs"]
    BBG -->|"PDO MySQL 8.4"| MySQL["MySQL 8.4 (bbg)\n84 InnoDB Tables"]
    BBG -.->|"Optional OAuth\n(Pending Prod Config)"| OAuth["Google / Meta / Apple OAuth"]
```
