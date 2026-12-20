# Integrations

| Boundary | Contract and mock behavior |
|---|---|
| Address and coverage | Suggest fictional addresses, resolve a stable address ID and return canonical location and coverage status. |
| Routing | Estimate duration for two resolved points. Supply deterministic routes, delay and unavailability; represent units explicitly. |
| Notifications | Send by message ID and record local delivery, failure or retry. Never deliver to external recipients in mock mode. |
| Deposits | Simulate create, settle, reject, cancel and refund. Verify callback signatures with a maintained implementation and enforce unique event IDs. |
| Consultation | Issue short-lived scoped participant access to a local join screen. |
| GPS | Accept authorized timestamped device or simulator events while the assigned journey is active. |
| Imports | Validate synthetic CSV records, report duplicates and preserve idempotency. |

Only mock mode is permitted in the development stack. Future production adapters require client approval, verified credentials and distinct configuration. The switch from existing providers is covered in the [website audit](WEBSITE_BOOKING_AUDIT.md).
