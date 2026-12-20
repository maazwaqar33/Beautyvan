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

The local admin flow uses Argon2id password hashes and authenticator codes verified by [OTPHP](https://docs.spomky-labs.com/otphp/). It encrypts MFA enrollment material with Sodium and a separate environment key. Sessions use opaque host-only cookies and store only the token hash. Admin sessions have a 30-minute idle limit and an eight-hour absolute limit. The login route limits attempts and records successful and denied sign-ins for known accounts. Accepted authenticator time steps cannot be reused. The development HTTP origin is loopback-only. A configured HTTPS admin origin enables the Secure cookie flag.

Account enrollment is a synthetic CLI action. Password recovery uses a single-use, time-limited code, requires the enrolled second factor, and revokes existing sessions after a password change. The simulator stores the private message content encrypted. Native staff credentials use a different session table and expire after 20 minutes. Production enrollment, device storage and live key management remain release work.
