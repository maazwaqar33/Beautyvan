# Progress

Current stage is P1.0. Local foundation verification passed. Hosted CI requires an authorized private repository before the next stage.

- Cloned the verified GitHub URL. The repository had no existing commits. Work is on `feature/phase-1-foundation`. GitHub reports public visibility, so the work stays in the local checkout and hosted CI is pending.
- Read the project brief locally. Reviewed 28 public sitemap URLs and confirmed Cliento on the booking route and the separate address page.
- Recorded provisional architecture, scope, controls and website cutover plan.
- Built the PHP API and Nginx gateway, local MySQL migrations and fixtures, mock outbox worker and scheduler, and two independent Vue projects. The customer build includes both legacy booking paths and currently checks API availability.

## Local verification

Checks ran on 20 December 2026 using PHP 8.6.1, the pinned MySQL 8.4 LTS image and Node.js 24.24.0.

| Check | Result |
|---|---|
| `composer validate`, `lint` and `analyse` | Passed. Composer emits an upstream PHP 8.6 deprecation and warns that the project's licence field is unset. |
| `composer migrate` and `composer seed` twice | Passed on a fresh MySQL instance. A repeat retained the two tenant fixture sets. |
| `composer test` | 5 tests and 13 assertions passed, including MySQL fixtures and the local notification worker. |
| `node scripts/smoke.mjs` | API health, default-deny routing and reverse-proxy boundaries passed. |
| `npm ci`, lint, typecheck, test and build in both Vue projects | Passed. 2 Vitest cases per app, and HTTP preview checks passed for the admin root and both customer booking routes. |
| Composer and npm dependency audit | No known advisories reported in these checks. |
| Staged Gitleaks scan | Passed with secrets redacted. |

The website cutover remains a proposal. Client approval is pending for the website routing method, CTA service mappings, provisional journey and handling of existing Cliento bookings. The next implementation stage is P1.1, with admin authentication, role boundaries, theme and the first API-backed dashboard.

See the [feature checklist](FEATURE_CHECKLIST.md) for pending gates.
