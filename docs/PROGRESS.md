# Progress

The Phase 1 admin operations increment is active. The temporary public development repository is accepted for synthetic work while the client repository is pending.

- Work is on `feature/phase-1-foundation`. The foundation is recorded in local commit `1b5bd0a`.
- Read the project brief locally. Reviewed 28 public sitemap URLs and confirmed Cliento on the booking route and the separate address page.
- Recorded provisional architecture, scope, controls and website cutover plan.
- Built the PHP API and Nginx gateway, local MySQL migrations and fixtures, mock outbox worker and scheduler, and two independent Vue projects. The customer build includes both legacy booking paths and currently checks API availability.
- Implemented company-scoped admin authentication, TOTP, mock password recovery, revocable mobile staff credentials, a database-backed admin overview and owner-controlled palettes.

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

## P1.1 increment

- Clean MySQL migrations and fixtures passed twice. PHPUnit passed 12 tests and 65 assertions. The tests cover both audiences, recovery delivery and revocation, tenant isolation and appearance authorization.
- PHP formatting and static analysis passed. Both Vue projects passed lint, type checking, 2 unit tests each and production builds. Three admin Playwright tests passed with simulated API responses.
- Composer and npm audit reported no advisories in the checked lockfiles. The API smoke check passed through the local reverse proxy, including request size and JSON handling.
- A local Chrome run completed authenticator sign-in, rendered the MySQL dashboard and signed out successfully.
- The admin overview counts scoped customers, staff, vehicles and service types. The owner can publish a predefined palette with version checks. Richer booking metrics and cross-app branding remain pending. The native staff session endpoint is ready for a future Flutter client.

## Phase 1 admin operations

- Manage services, categories, add-ons, eligible practitioners, customer contacts and marketing consent, vehicles, weekly shifts, breaks, closures, service zones and booking policies.
- Create appointments for treatments and digital consultations, view the calendar, search valid start times, reschedule and track booking status. The API checks service area, shifts, preparation, parking, cleanup and travel time before saving.
- Record simulated deposits and refunds, manage test dispatch with an arrival estimate, inspect scheduled messages, export filtered reports and run a synthetic customer CSV validation.
- PHPUnit passed 14 tests and 114 assertions on MySQL. Admin lint, build, two unit tests and four Playwright regressions passed. A separate Chrome run signed in through the real API and verified ten operational screens, booking time suggestions, a CSV download and a 390 px viewport.
- Customer booking and appointment management on the two legacy website paths, staff device workflows, consultation links, live GPS and customer tracking, and booking-history imports remain open. The client still needs to approve the production cutover and handling of existing bookings.

See the [feature checklist](FEATURE_CHECKLIST.md) for pending gates.

## Bilingual admin dashboard

The admin now supports Swedish and English with a persistent language switch, role-filtered navigation, a mobile menu and light, dark or system appearance. The overview compares equivalent periods using stored synthetic visits. Cards, chart points, daily tables and status links open scoped booking records or reports. The report cards select the metric shown in the time breakdown.

The owner comparison page shows the current company plus branches listed in the owner's reporting grants. A local grant links the North demo owner to the South demo summary. Fresh checkouts start with local-only reporting. Branch onboarding, licence billing and central policy management remain future work.

Local checks passed with 15 PHP tests and 126 assertions, two admin unit tests and five Playwright scenarios. A separate Chrome walkthrough exercised the real local API, branch comparison, language persistence, period and status filters, narrow dark mode and the new booking action.

## Fleet and service zone demo

- Live fleet at `/flotta` shows three simulated vans. Select a route, pause, step, simulate arrival or replay. Booking routes use scoped, unexpired journeys and simulated paths. The offline Stockholm illustration uses fictional roads. GPS and routing providers remain pending.
- In Zones at `/zoner`, name a new area, place at least three points, drag corners and select treatments before saving. Use Check coverage at latitude 59.311, longitude 18.065. With the supplied fixtures, Södermalm accepts Glow facial (Demo) and excludes Demo Treatment. Bookings can pin a visit on the same map. The API enforces geographic coverage during availability searches and saves.
- PHP lint, static analysis, 16 MySQL-backed tests with 153 assertions, admin lint, build, two unit tests and six Playwright scenarios passed. A separate Chrome walkthrough exercised the running API, map controls, drawing, treatment-specific coverage and 390-pixel layouts.
