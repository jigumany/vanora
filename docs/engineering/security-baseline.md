# Security baseline

Do not commit secrets. Keep databases private to Compose by default. Validate request input; use authorization policies and tenant-aware query boundaries when business data is introduced. Use secure HttpOnly session cookies for browser auth in a future phase; never default to localStorage tokens. Avoid returning stack traces or infrastructure details. Apply rate limits to sensitive future routes and correlate logs with non-secret request IDs.
