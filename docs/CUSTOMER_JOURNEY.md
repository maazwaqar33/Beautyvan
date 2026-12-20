# Customer journey

Version 0.1 is provisional. The [website audit](WEBSITE_BOOKING_AUDIT.md) records production behavior. This page defines the new app's proposed user-facing flow.

| Step | Physical treatment | Digital consultation | Data and errors |
|---|---|---|---|
| Entry | Shared booking page or direct treatment/address CTA | Shared booking page or consultation CTA | Optional public intent and service slug. Unknown values fall back to a valid entry screen. |
| Service and address | Address check and service/add-ons. A treatment-specific CTA may preselect a service. | Select consultation type. Skip the street address and van. | API validates service and area, preserves eligible address in a draft and rejects out-of-area addresses. |
| Time | Eligible van and practitioner | Eligible practitioner | Handle stale availability and expired holds by refreshing slots. |
| Details and policy | Contact, terms, separate marketing choice and optional mock deposit | Contact, terms and separate marketing choice | Server validates the draft, recomputes price and returns stable field errors. |
| Confirmation | Booking reference, terms and later mock tracking link | Booking reference and separate private consultation link | Booking operations accept a retry key. Messaging simulators record the outcome. |
| Manage | Authorized reschedule/cancel | Authorized reschedule/cancel | Enforce cutoffs, expire access and revoke tracking when applicable. |

The app owns step order and back navigation. The API owns draft expiry, pricing, eligibility and booking rules. Changing an address, service or time invalidates dependent choices. The API checks required state at confirmation regardless of the order in which the client called it.

Client decisions pending include treatment emphasis, exact checkout order, eligibility and cancellation wording, approved service mapping and existing booking transition. Record approval and impacts here before declaring a journey approved.
