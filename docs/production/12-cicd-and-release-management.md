# 12 — CI/CD & Release Management

## 1. Current CI Workflow

Verified file: [`.github/workflows/backend-validation.yml`](../../.github/workflows/backend-validation.yml)
- Runs `php -l` across `backend/src`, `backend/config`, and `backend/yii`.
- Runs `php backend/tests/static_api_contract_check.php` (note: currently expects `155` POST routes while `routes.php` has `184`; update baseline before merging to `main`).
- Applies additive SQL migrations to a fresh MySQL 8.4 service container and verifies schema assertions.

## 2. Recommended Production Release Pipeline

```mermaid
flowchart LR
    Checkout["1. Checkout Tag / Commit"] --> BackendChecks["2. Backend Lint & Codecept Unit"]
    Checkout --> FrontendChecks["3. Frontend npm ci, tsc, ng test, ng build"]
    BackendChecks --> DockerBuild["4. Build & Tag Immutable Images\n(bbg-php:vX.Y.Z, bbg-nginx:vX.Y.Z)"]
    FrontendChecks --> DockerBuild
    DockerBuild --> Staging["5. Deploy to Staging & Smoke Tests"]
    Staging --> Approval["6. Manual Production Approval Gate"]
    Approval --> Backup["7. Pre-Deploy DB Backup"]
    Backup --> Migrate["8. Apply Approved Additive Migrations"]
    Migrate --> ProdDeploy["9. Deploy Production Compose"]
    ProdDeploy --> Smoke["10. Post-Deploy Smoke & Health Checks"]
```

## 3. Branching & Release Rules

- Current active feature branch: `feature/business-onboarding-from-workspace-base`.
- Tag immutable release images with Git SHA or SemVer (`v1.0.0`, never `:latest` in production).
- Require explicit owner approval before merging to `main`, running production migrations, or deploying to `https://bbg.bavdhancitizensforum.org/`.
