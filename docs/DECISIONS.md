# Architecture decisions

| ID and date | Decision | Reason and consequences |
|---|---|---|
| ADR-001 · 2026-12-20 | Standalone core PHP API, independent Vue builds and one role-based Flutter app | Keep business rules authoritative and boundaries deployable independently. Shared UI must remain presentational. |
| ADR-002 · 2026-12-20 | Keep both existing public booking URLs | Preserve site entry points and deep links while removing the Cliento dependency. Confirm host path routing or use a reviewed first-party handoff. |
| ADR-003 · 2026-12-20 | Phase 1 uses mock providers and fictional data | Support deterministic verification and vendor review without external messages or charges. |
| ADR-004 · 2026-12-20 | Address validation persists in a server-side draft; digital consultation bypasses coverage | Match the treatment requirement and the address-free digital consultation in the brief. |
