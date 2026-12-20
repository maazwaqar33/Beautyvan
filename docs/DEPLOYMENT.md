# Deployment

Use isolated local, test, staging and EU production environments. Place only the PHP public directory behind the reverse proxy. Deploy the admin and customer builds independently with route-level API allowlists and HTTPS. Keep the database and worker internal.

Run migrations through an authorized release job. Take a backup, rehearse restore on a clean instance and verify recovery before cutover. Keep deployable versions available for rollback and treat irreversible migration rollback as a data recovery procedure.

Before a live release, obtain provider and client approvals, exercise real and mock environment isolation, review EU data location and access, and verify the handoff in the [website booking audit](WEBSITE_BOOKING_AUDIT.md). Local Compose is for synthetic development.
