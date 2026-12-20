# Testing

Run PHP formatting, static analysis and unit checks, then migrations, fixture loading and HTTP checks against a clean MySQL instance. Run lint, type checks, unit tests and build separately in each web app. Add browser journey tests alongside working customer screens and Flutter tests when the staff app lands.

Cover booking time boundaries, concurrent reservation, stale drafts, role scope and tenant isolation, address and consultation behavior, integration retries and revocation. See the [security test plan](SECURITY_TEST_PLAN.md).

Record command outcomes and evidence in [progress](PROGRESS.md). Record unavailable device checks as pending.

## Foundation checks

After starting the local stack and loading fixtures per the [README](../README.md), run these commands from the repository root.

```sh
docker compose exec -T api composer validate
docker compose exec -T api composer audit --locked
docker compose exec -T api composer lint
docker compose exec -T api composer analyse
docker compose exec -T api composer test
node scripts/smoke.mjs
```

In each web app run `npm ci`, `npm run lint`, `npm run typecheck`, `npm test`, `npm run build` and `npm audit`. The backend tests marked `mysql` require the local MySQL service. Run migrations and seed twice to test repeatability. The queue tests expect the standalone test services, with the background worker stopped while tests own the queue.

The admin tests cover tenant isolation, sign-in with a real local TOTP enrollment, denial after replay or rate limiting, owner permissions, CSRF and logout on MySQL. The admin browser tests use synthetic responses to exercise the UI independently. Install Chromium with `npx playwright install chromium`, then run `npm run e2e` from `apps/admin-web`. On a machine with Chrome already installed, set `PLAYWRIGHT_CHROME=1` for the test process.
