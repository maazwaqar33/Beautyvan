# Security and privacy

Booking and location data are sensitive. Use synthetic records for development, staging and smoke tests. Limit access to the real production system to authorized client personnel and review EU hosting, incident ownership and processor agreements before launch.

| Threat | Control |
|---|---|
| Cross-company or role access | Scope by server-derived tenant and object permissions. Add database constraints and negative authorization tests. |
| Booking race or stale draft | Transactional resource locks, idempotent writes, bounded expiry and expected state transitions. |
| Session confusion | Distinct host-only web sessions and cookie names, CSRF, privilege checks and revocable mobile scopes. |
| Location exposure | Allow only current assigned journey, use expiring scoped links and deny requests on arrival or revocation. |
| Sensitive data leakage | Minimal outputs, input schemas, redacted logs and restricted audit access. Keep personal data out of links and analytics. |
| Integration failure or replay | Verify callbacks, deduplicate by provider/event, and use an outbox with bounded retries and leases. |
| Supply chain changes | Lock and audit dependencies, review licences and verify image and action versions. |

The public security reporting process is documented [at the repository root](../SECURITY.md). Keep raw security results in authorized private storage.
