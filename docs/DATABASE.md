# Database

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ VANS : owns
    ORGANIZATIONS ||--o{ STAFF : employs
    ORGANIZATIONS ||--o{ CUSTOMERS : serves
    ORGANIZATIONS ||--o{ SERVICES : offers
    ORGANIZATIONS ||--o{ OUTBOX_JOBS : queues
    CUSTOMERS ||--o{ BOOKINGS : places
    STAFF ||--o{ BOOKINGS : assigned
    VANS o|--o{ BOOKINGS : assigned_when_needed
    BOOKINGS ||--o{ JOURNEYS : tracks
```

Use InnoDB and utf8mb4. Tenant tables have an organization foreign key. Future booking references include organization in the foreign key so the database rejects mismatched assignments. Store money in integer öre and times in UTC. Display using Europe/Stockholm. Preserve booked duration and price in snapshots. Index availability lookups by organization, resource, time and state.

Implement bookings, resource locks, journeys, grants and event histories in the stages that use them. Booking creation and edits lock the affected resources in deterministic order before checking both neighbors and writing reservations. Notification events commit with the domain write. Outbox workers claim bounded batches with row locks, leases and retries, and record delivery idempotently.

Run migrations from a single CLI job. Deploy using forward-compatible migrations and backups. Keep fixtures repeatable under stable synthetic identifiers. Retention and cleanup rely on a client-approved policy for each category.

The admin identity migration adds company-scoped staff accounts, expiring sessions, sign-in limits, audit events and versioned appearance settings. Composite foreign keys bind accounts to staff and sessions to accounts within the same organization. The overview queries count live fixture rows within the organization associated with the active session.
