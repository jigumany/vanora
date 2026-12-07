# System context

Vanora serves customers, independent drivers, transport operators and platform administrators. The MVP uses a Next.js web application and Laravel JSON API, backed by PostgreSQL/PostGIS and Redis. External email and AI integrations are future boundaries.

```mermaid
flowchart LR
  Users[Customers and operators] --> Web[Next.js web]
  Web --> API[Laravel API]
  API --> DB[(PostgreSQL + PostGIS)]
  API --> Redis[(Redis)]
  Redis --> Horizon[Horizon workers]
  API --> Mail[Mail transport]
```
