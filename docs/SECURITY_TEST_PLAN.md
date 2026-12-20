# Security verification plan

Run controls verification against local or client-authorized isolated environments with synthetic data. Use defensive code review, static and dependency analysis, secret checks and acceptance tests for invalid or unauthorized operations. Use approved private storage for detailed results. Production and third-party services are outside the test scope.

| ID | Expected result |
|---|---|
| SEC-HTTP-01 | Documented methods and routes operate as declared. Unregistered routes and unsupported methods return consistent safe errors. Private files stay outside the document root. |
| SEC-ROLE-01 | Another tenant, unassigned staff or a role missing its permission is denied at write, read, report and export surfaces. |
| SEC-BRANCH-01 | Branch summaries require an owner session and an explicit per-account reporting grant for each additional branch. Test revocation, forged scope parameters, unauthorized roles and withheld customer details. |
| SEC-SESSION-01 | Admin and customer sessions stay isolated. Logout, expiry and revocation remove access. CSRF validation is enforced on state changes. |
| SEC-MOBILE-01 | Scoped credentials are stored securely, expire and revoke, and do not cross audiences. |
| SEC-BOOK-01 | Conflicting reservations are serialized and invalid transitions or stale quote confirmations are rejected. |
| SEC-ZONE-01 | Reject coverage requests with missing CSRF, unauthorized roles or foreign services. Validate zone ownership, point lists, treatment references and update versions. Coverage, availability and saved visits must respect inactive zones and exact polygon edges. |
| SEC-GPS-01 | Tracking access is restricted to an authorized active journey and stops on arrival or revocation. |
| SEC-DATA-01 | Logs, artifacts, backups and client caches respect data classification and redaction rules. |

Record scope, tools, evidence and remediation status. Keep the release gate open when a required check remains unverified.
