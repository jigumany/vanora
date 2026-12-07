# Authentication model

Phase 01 does not implement authentication. For first-party browser sessions, prefer Laravel Sanctum stateful cookie authentication with HttpOnly, Secure (outside local HTTP), SameSite cookies, CSRF protection and explicit allowed origins. Future mobile clients can use scoped/revocable Sanctum personal access tokens. Browser JavaScript must not persist bearer tokens in localStorage. Define device and token lifecycle policy in the authentication phase.
