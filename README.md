# Beauty Van

Beauty Van is building a booking and live van platform for its mobile aesthetic clinic in Stockholm. Phase 1 replaces the booking and driver workflows with a core PHP API, MySQL, an independent Vue admin app, an independent Vue customer booking app and a Flutter staff app. See the [roadmap](docs/PROJECT_ROADMAP.md) and [current progress](docs/PROGRESS.md).

The customer entry points are documented in the [website booking audit](docs/WEBSITE_BOOKING_AUDIT.md). Development uses fictional records and local integration simulators.

## Run locally

Install Docker with Compose and Node.js 24 LTS or 26 LTS. In the repository root, initialize local MySQL credentials and start the API.

```sh
node scripts/init-local.mjs
docker compose up --build --wait db api web
docker compose exec -T api composer migrate
docker compose exec -T api composer seed
node scripts/smoke.mjs
```

Use `docker compose --profile jobs up -d worker scheduler` to run the queue and scheduler. Use `docker compose exec -T api php bin/jobs.php inbox` to inspect synthetic delivery records locally.

In separate terminals, run `npm ci` and `npm run dev` in `apps/admin-web` and `apps/customer-web`. The admin app runs on [port 5173](http://127.0.0.1:5173/) and the customer app on [port 5174](http://127.0.0.1:5174/bokning/boka-tid). The customer scaffold currently checks service health. See [progress](docs/PROGRESS.md) for delivery status.

### Run a Phase 1 admin workflow

Sign in as the demo owner. Use **Tjänster**, **Personal**, **Fordon**, and **Inställningar** to set up the catalogue, resource schedules, service coverage and policies. Open **Bokningar** to create a consultation or a mobile treatment, find available times, reschedule, or cancel. For a treatment due within three hours, start the route with **På väg** and use **Flotta** to advance the mock route. Set **Framme** on the booking to close the route. Check the message queue in **Meddelanden** and download a filtered CSV from **Rapporter**.

### Create a synthetic admin

Run the migrations and seed first. Pipe a synthetic passphrase of 12 to 128 bytes on standard input to the following CLI command. It returns a one-time authenticator setup URI for that account. Use the URI or its `secret` parameter to add the time-based account in an authenticator app.

```sh
docker compose exec -T api php bin/create-admin.php demo-north staff-01 owner@example.test owner
```

Enter company code `demo-north`, the email and passphrase you enrolled, then continue to the authenticator screen. Enter the current six-digit code to finish signing in. Each staff record can have one account per company. The development demo accepts addresses ending in `.test`.

For a local password reset, request a code from the admin sign-in screen. Run the worker and read the active simulator message for that demo account.

```sh
docker compose exec -T api php bin/jobs.php worker
docker compose exec -T api php bin/recovery-inbox.php demo-north owner@example.test
```

Enter the recovery code, a new passphrase and the current authenticator code. Wait for the next authenticator code before signing in again.

## Documentation

| Topic | Files |
|---|---|
| Build and delivery | [Testing](docs/TESTING.md), [deployment](docs/DEPLOYMENT.md), [changes](CHANGELOG.md) |
| Project | [Agent instructions](AGENTS.md), [progress](docs/PROGRESS.md), [roadmap](docs/PROJECT_ROADMAP.md), [checklist](docs/FEATURE_CHECKLIST.md), [decisions](docs/DECISIONS.md) |
| Engineering | [Architecture](docs/ARCHITECTURE.md), [database](docs/DATABASE.md), [API](docs/API.md), [OpenAPI](docs/openapi.yaml), [integrations](docs/INTEGRATIONS.md) |
| UX | [Website audit](docs/WEBSITE_BOOKING_AUDIT.md), [customer journey](docs/CUSTOMER_JOURNEY.md), [design system](docs/DESIGN_SYSTEM.md), [dashboard metrics](docs/DASHBOARD_METRICS.md) |
| Security | [Reporting](SECURITY.md), [engineering](docs/SECURITY.md), [test plan](docs/SECURITY_TEST_PLAN.md), [control matrix](docs/SECURITY_CONTROLS.md) |
