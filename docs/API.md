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
