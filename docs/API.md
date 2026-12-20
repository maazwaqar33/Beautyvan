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

The admin application sends requests through its own origin. The backend checks the configured origin on state-changing requests, and accepts an `X-CSRF-Token` matching the current session for sign-out and appearance publishing. The customer app only proxies health in the current development stage.

## Staff development endpoints

Use POST, GET and DELETE at `/api/v1/mobile/session` to issue, inspect and revoke the native app's opaque bearer credential. The credential lasts 20 minutes. Only driver and practitioner accounts can sign in to this audience. Staff appointment and journey routes will use the assigned-record scopes when those routes are implemented.
