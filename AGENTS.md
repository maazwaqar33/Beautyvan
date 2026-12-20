# Beauty Van repository instructions

Read [README.md](README.md), [progress](docs/PROGRESS.md), [architecture](docs/ARCHITECTURE.md) and the [feature checklist](docs/FEATURE_CHECKLIST.md) before choosing the next unfinished item. Phase 1 is active. Use synthetic data and mocked external services. Keep the confidential source files and local configurations out of Git.

Build modular core PHP, MySQL, separate Vue builds and a single role-based Flutter staff app when its stage begins. Keep authorization and booking decisions on the server. Require explicit tenant ownership on all business operations. Use transactions and database constraints for concurrent reservations.

Use the commands in [testing](docs/TESTING.md). Exercise the normal entry points and document expected and failing outcomes. Mark a gate complete after its required evidence exists. Update progress and the checklist with each increment. Work on a feature branch and verify repository visibility before any upload. The public website is a read-only reference during development.
