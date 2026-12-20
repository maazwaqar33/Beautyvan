# API

The REST API uses JSON under `/api/v1`. See [OpenAPI](openapi.yaml) for endpoint definitions. Every route declares audience and authorization; errors use `code`, `message` and `requestId`. Clients should branch on stable codes rather than message wording.

| Group | Intended audience |
|---|---|
| `/api/v1/health` | Infrastructure and both web clients |
| `/api/v1/admin/` | Staff in the admin web application |
| `/api/v1/customer/` | Customer web app |
| `/api/v1/mobile/` | Scoped mobile staff credentials |
| `/api/v1/public/` | Explicitly reviewed public booking or tracking actions |

Add routes to the contract and tests before using them. Preserve backwards compatibility when customer screen ordering changes. Drafts, booking references and scoped access links are separate capabilities.

## Admin development endpoints

| Method and path under `/api/v1/admin` | Behavior |
|---|---|
| POST `/session` | Verify organization slug, email, password and authenticator code. Send the server-side session cookie and return the authorized profile. |
| GET `/session` | Restore the current profile and session-bound CSRF token. |
| DELETE `/session` | Revoke the current session. |
| POST `/recovery` | Request a password recovery code through the simulator. Returns the same acknowledgement for known and unknown accounts. |
| PUT `/recovery` | Consume the recovery code and an authenticator code, change the password and revoke earlier sessions. |
| GET `/overview` | Count vehicles, staff, customers and services for the signed-in company. |
| GET `/appearance` | Read the signed-in company's palette and version. |
| PUT `/appearance` | Publish an allowlisted palette as the owner. Supply the current version to avoid overwriting another update. |

The admin application sends requests through its own origin. An authenticated write must include the configured origin and the current session's `X-CSRF-Token`. The customer app currently proxies health.

## Phase 1 operations

Paths in this table are relative to `/api/v1/admin/operations`. The session determines company scope. Owners and operations can manage company operations. Branch comparison is owner-only. Reception can manage customers and bookings and view messages. Accountants can read and export local reports.

| Method and path | Behavior |
|---|---|
| GET `/data` | Return company registers and booking policy. |
| POST `/records/{resource}` and PUT `/records/{resource}/{id}` | Create or version-update categories, services, add-ons, staff, vans, customers and service areas. Set `active` to false to archive a record. |
| PUT `/policy` | Update versioned booking buffers, lead time, customer policy, test deposit and simulated communication settings. |
| GET `/appointments` | List bookings between inclusive Stockholm calendar dates `first` and `last`. Filter by `practitioner`, `van` or `customer` ID. |
| POST `/coverage` | Send `service_id`, `latitude` and `longitude` with the admin session and CSRF header. Returns matching active zone IDs and names in `areas`. An empty list means no coverage. |
| POST `/availability` | Return valid half-hour starts on the date in `starts_at` for the selected resources. Include `appointment_id` when rescheduling. Suggestions remain subject to validation at save time. |
| POST `/appointments` and PUT `/appointments/{id}` | Create or reschedule a visit. Send a stable UUID as `request_key` for retries and send the current `version` when editing. |
| POST `/appointments/{id}/status` | Change a booking's status with the current version. Starting a route and marking arrival require owner or operations access. |
| POST `/appointments/{id}/payments` | Record a simulated approval, decline or refund as owner or operations. |
| GET `/fleet` and POST `/fleet/{id}/advance` | List unexpired simulated routes including van ID, destination coordinates, start, version and expiry. Advance a route by appointment ID. |
| GET `/notifications` and POST `/notifications/{id}/retry` | Inspect booking notification jobs and retry a failed job as owner or operations. |
| GET `/reports` and GET `/reports.csv` | View and export company bookings by date, vehicle and practitioner. |
| GET `/branches` | Owners can compare their own company and branches explicitly granted to their account. Accepts only `first` and `last`. Returns summary counts and booked value. Each read creates an audit entry. |
| GET `/customers/{id}/export` | Export a synthetic customer's stored details, bookings and consent events. |
| POST `/import-check` | Validate up to 20 synthetic customer rows and flag duplicates. This endpoint performs a dry run. |

For `records/areas`, send a name, active flag, and `boundary` with 3–64 distinct [longitude, latitude] pairs. Omit the repeated closing point. The API rejects self-intersections and zero-area shapes. Legacy rectangles use `south`, `north`, `west` and `east`. Set `service_ids` to up to 100 treatment IDs or an empty array for all treatments. Omitting the list on update preserves the existing selection. An active zone covers its edges. Where zones overlap, a single matching zone suffices for that treatment. Coverage checks location only. Availability and booking saves also check the schedule and required resources.

Appointment request times use `YYYY-MM-DDTHH:mm` in Stockholm. Calendar records return UTC database timestamps. Digital consultations require a practitioner and omit vehicle, driver and address fields. Invalid input returns `422`, resource or version conflicts return `409`, and unsupported roles return `403`.

## Staff development endpoints

Use POST, GET and DELETE at `/api/v1/mobile/session` to issue, inspect and revoke the native app's opaque bearer credential. The credential lasts 20 minutes. Only driver and practitioner accounts can sign in to this audience. Staff appointment and journey routes will use the assigned-record scopes when those routes are implemented.
