# BBG Production Deployment & Operations Documentation

**Canonical Production URL:** `https://bbg.bavdhancitizensforum.org/`  
**Repository:** `pawaprathamr593/BBG`  
**Stack:** Angular 22 · Yii 3 (PHP 8.4 / PHP-FPM) · MySQL 8.4 (`InnoDB`, `utf8mb4`) · Nginx · Docker Compose · AWS S3

## Entry Points

- **Executive Summary & Verdict:** [`PRODUCTION_READINESS_REPORT.md`](./PRODUCTION_READINESS_REPORT.md)
- **Go-Live Checklist:** [`20-production-readiness-checklist.md`](./20-production-readiness-checklist.md)
- **Current-State Audit:** [`02-current-state-audit.md`](./02-current-state-audit.md)

## Core Guides

1. [01 — Production Overview](./01-production-overview.md)
2. [02 — Current-State Production Audit](./02-current-state-audit.md)
3. [03 — Architecture & Deployment Topology](./03-architecture-and-deployment-topology.md)
4. [04 — Domain, DNS & HTTPS Specification](./04-domain-dns-and-https.md)
5. [05 — Frontend Production Guide (Angular 22)](./05-frontend-production-guide.md)
6. [06 — Backend Production Guide (Yii 3 / PHP 8.4)](./06-backend-production-guide.md)
7. [07 — Database Production Guide (MySQL 8.4)](./07-database-production-guide.md)
8. [08 — Docker Production Guide](./08-docker-production-guide.md)
9. [09 — Nginx Configuration Guide](./09-nginx-configuration-guide.md)
10. [10 — Environment Variables & Secrets](./10-environment-and-secrets.md)
11. [11 — Security Hardening Checklist](./11-security-hardening-checklist.md)
12. [12 — CI/CD & Release Management](./12-cicd-and-release-management.md)
13. [13 — Backup & Disaster Recovery](./13-backup-and-disaster-recovery.md)
14. [14 — Monitoring & Operations](./14-monitoring-and-operations.md)
15. [15 — Performance & Capacity Planning](./15-performance-and-capacity-planning.md)
16. [16 — Deployment Runbook](./16-deployment-runbook.md)
17. [17 — Rollback & Recovery Runbook](./17-rollback-and-recovery-runbook.md)
18. [18 — Production Validation & Smoke Tests](./18-production-validation-and-smoke-tests.md)
19. [19 — Known Gaps & Pending Decisions](./19-known-gaps-and-pending-decisions.md)
20. [20 — Production Readiness Checklist](./20-production-readiness-checklist.md)

## Architecture Diagrams

- [Production System Context](./architecture/production-system-context.md)
- [Container Topology](./architecture/container-topology.md)
- [Request & API Flow](./architecture/request-and-api-flow.md)
- [Deployment Sequence](./architecture/deployment-sequence.md)

## Technical Reference Inventories

- [Environment Variable Inventory](./reference/environment-variable-inventory.md)
- [API Route Inventory](./reference/api-route-inventory.md)
- [Database Schema Inventory](./reference/database-schema-inventory.md)
- [Docker Service Inventory](./reference/docker-service-inventory.md)
- [External Dependencies Inventory](./reference/external-dependencies-inventory.md)
