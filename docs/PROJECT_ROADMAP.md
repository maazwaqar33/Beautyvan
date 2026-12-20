# Project roadmap

| Phase | Scope | Release condition |
|---|---|---|
| 1 | Booking, separate admin and customer web apps, driver/practitioner mobile app, van tracking, reports and mocked deposits | Synthetic release checks, documented test coverage and handover. Client approval and provider work for any future live operation. |
| 2 | Replace Meridiq checkout with payments, receipts, compliant fiscal integration, VAT and accounting export | Explicit scope approval. Compare a complete Swedish POS with a certified fiscal service and independently verify the rules in force at launch. No custom control unit. |
| 3 | Replace Meridiq journal with clinical forms, consent, signed records, auditable corrections and record access | Explicit approval, Swedish legal and clinical review, strong authentication, retention controls and independent review. |
| 4 | Franchise licences, onboarding, brand control, local staff and central reporting | Explicit approval, site onboarding acceptance and verified company separation. |

Phase 1 follows the gates in the [feature checklist](FEATURE_CHECKLIST.md). Prioritize core API, database and admin, then customer web and staff mobile. Meridiq remains the system for clinical records and final treatment checkout. Questions about legal obligations, retention and clinical workflows require client review before implementing dependent production behavior.
