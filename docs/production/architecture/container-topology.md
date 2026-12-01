# Container Topology (`docker-compose.prod.yml`)

```mermaid
flowchart LR
    subgraph Public["Public Network (TCP 80 / 443)"]
        Client["Browser / Mobile PWA"]
    end

    subgraph Internal["Docker Bridge: bbg-internal"]
        Nginx["nginx (nginx:1.27-alpine)\nStatic Angular 22 + Reverse Proxy"]
        PHP["php (php:8.4-fpm-bookworm)\nYii 3 API + OPcache (www-data)"]
        MySQL["mysql (Optional --profile local-db)\nMySQL 8.4 InnoDB"]
    end

    ExternalDB["Managed MySQL 8.4 (Preferred)\nPrivate VPC"]
    Certs["Host Read-Only Volume\n/etc/letsencrypt"]

    Client -->|:80 / :443| Nginx
    Certs -.-> Nginx
    Nginx -->|FastCGI :9000| PHP
    PHP -->|:3306| ExternalDB
    PHP -.->|:3306| MySQL
```
