# Security control matrix

Use [ASVS 5.0.0](https://asvs.owasp.org/) Level 2 as the web baseline, with risk-driven Level 3 for privileged operations, [OWASP API Security](https://api-security.owasp.org/) for priority API threats and [MASVS](https://mas.owasp.org/MASVS/) for the staff app. Map exact requirement identifiers as affected controls are implemented and record residual risk.

| Reference | Scope | Test | Evidence and residual risk |
|---|---|---|---|
| ASVS V2, V4 | Validation, documented HTTP contract and default-deny routing | SEC-HTTP-01 | Pending implementation and route tests |
| ASVS V6–V8, API1/API5 | Authentication, web sessions, tenant/object authorization | SEC-ROLE-01, SEC-SESSION-01 | Local admin and recovery checks passed. Booking and fleet policies remain pending. |
| ASVS V9, MASVS-AUTH/STORAGE | Mobile credentials and secure storage | SEC-MOBILE-01 | Native API role, expiry and revocation passed locally. On-device storage and Flutter flows remain pending. |
| ASVS V2, API6 | Booking business rules and concurrency | SEC-BOOK-01 | Pending booking stage |
| ASVS V8/V14, MASVS-PRIVACY | Tracking link scope and location privacy | SEC-GPS-01 | Pending fleet stage |
| ASVS V14/V16 | Data protection, failure responses and logging | SEC-DATA-01 | Pending end-to-end verification |
