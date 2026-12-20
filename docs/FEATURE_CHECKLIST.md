# Feature checklist

Allowed states are TODO, IN_PROGRESS, BLOCKED, MOCK_VERIFIED, VERIFIED and FUTURE. Check an item after its acceptance evidence passes. MOCK_VERIFIED indicates synthetic end-to-end evidence.

| ID | Feature and acceptance gate | State and evidence |
|---|---|---|
| P1.0 | [ ] Verify repository and website, document the project, install the stack from a clean checkout, repeat migrations on MySQL and pass baseline CI | BLOCKED on hosted CI. [Progress](PROGRESS.md) |
| P1.0-LOCAL | [x] Run the locked local API, MySQL migrations, mock notifications and both independent Vue builds | MOCK_VERIFIED. [Local results](PROGRESS.md#local-verification) |
| P1.1 | [ ] Admin shell, seeded dashboard, appearance, login/logout, MFA, scoped sessions and roles, audit, cross-company denial and both responsive themes | IN_PROGRESS. [Admin verification](PROGRESS.md#p11-increment) |
| P1.1-IDENTITY | [x] Company-scoped admin sign-in, mock password recovery, expiring and revocable staff sessions, overview and palette publication | MOCK_VERIFIED. [API](API.md), [verification](PROGRESS.md#p11-increment) |
| P1.1-OVERVIEW | [x] Swedish and English controls, interactive overview, period comparisons, status drill-down and mobile navigation | MOCK_VERIFIED. [Dashboard results](PROGRESS.md#bilingual-admin-dashboard) |
| P1.2 | [ ] Authorized master data, staff schedules, vans, catalogue, service areas and policies with validation and audit | IN_PROGRESS. Registers, weekly schedules, closures, policies and service-specific polygon zones exist. Map editing and booking coverage verified with synthetic data. The full gate remains open. |
| P1.3 | [ ] Admin calendars, consultation without address, guarded status transitions, consent and concurrent booking protection with bidirectional travel checks | IN_PROGRESS. Admin calendar, slot suggestions, entered bookings and conflict checks are implemented. Parallel reservation acceptance testing remains open. |
| P1.4 | [ ] Independent customer build, legacy website entry paths, eligible and ineligible addresses, private management and mobile booking | TODO. [Customer journey](CUSTOMER_JOURNEY.md) |
| P1.5 | [ ] Reminder rescheduling and deduplication, simulated deposits and refunds, expiring consultations and review requests | IN_PROGRESS. The admin can inspect booking messages and simulate deposits and refunds. Expiring consultation access remains open. |
| P1.6 | [ ] Independent Flutter staff app, assigned schedule, route/status and offline/revocation behavior on available devices | TODO |
| P1.7 | [ ] GPS allowed only for assigned active journeys during configured hours, visibility expires on arrival and links cannot cross tenant boundaries | IN_PROGRESS. The fleet map supports simulated playback, booking journeys, arrivals and zone overlays. Staff GPS and customer tracking grants remain open. |
| P1.8 | [ ] Real fixture aggregates, authorized drill-down and CSV, and synthetic import dry-run with duplicate validation | IN_PROGRESS. Booking reports, scoped CSV export and customer import validation are implemented. Booking-history import and additional metrics remain open. |
| P1.9 | [ ] Full regression, security review, backup/restore, smoke test, release check and mock handover | TODO |
| P2.0 | [ ] Swedish fiscal decision and verified checkout, export and receipts | FUTURE |
| P3.0 | [ ] Independently reviewed journal, signed records, retention and authorized record access | FUTURE |
| P4.0 | [ ] Franchise onboarding, licensing and tenant-scoped reporting | FUTURE |
| P4-REPORT-PREVIEW | [x] Owner-only branch summary with explicit per-account read grants and revocation checks | MOCK_VERIFIED. [Dashboard results](PROGRESS.md#bilingual-admin-dashboard) |
