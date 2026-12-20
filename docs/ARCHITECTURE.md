# Architecture

```mermaid
flowchart LR
    Website[Beauty Van website] --> Customer[Customer Vue app]
    Customer --> Gateway[Scoped HTTP routes]
    Admin[Admin Vue app] --> Gateway
    Mobile[Flutter staff app] --> Gateway
    Gateway --> PHP[Core PHP API]
    PHP --> DB[(MySQL)]
    Workers[PHP worker and scheduler] --> DB
    Workers --> Simulators[Local provider simulators]
```

The browser builds deploy independently. The admin origin proxies only admin endpoints plus health. The booking origin proxies customer and explicitly public booking/tracking groups plus health. Mobile uses a separate API audience. Each business route must authenticate principals where required, enforce tenant and object scope and return documented response DTOs.

| Module | Responsibility |
|---|---|
| HTTP and security | PSR request/response handling, routing, errors, validation, authentication and policy enforcement |
| Identity | Companies, staff memberships, roles, sessions and revocable credentials |
| Scheduling and booking | Catalogue, working hours, live capacity, travel, slot locks, booking state and price snapshots |
| Provider adapters | Address and routing simulations, notifications, consultation and deposits |
| Fleet | Staff assignments, working-hour location intake, current journey and expiring customer access |
| Operations | Audit, reporting, export and retention jobs |

Use PDO and enforce table relationships and transactional invariants described in [database](DATABASE.md). Run the outbox and scheduled tasks as separate CLI processes. Use the [OpenAPI contract](openapi.yaml) to keep clients independent of PHP implementation details.

The [development images](../compose.yaml) and [PHP image](../infra/docker/php.Dockerfile) pin the MySQL 8.4 LTS, Nginx and PHP 8.6 images by digest. The [CI workflow](../.github/workflows/foundation.yml) pins Node.js 24 LTS and reusable actions. Each application owns its dependency lockfile. Confirm the Flutter stable toolchain and available Android and iOS targets when the staff app begins.
