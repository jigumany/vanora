# Phase 08 architecture learning summary

Vanora keeps platform administration, MFA and scanning inside the modular Laravel monolith because the security decisions share the same users, memberships, audit trail and database transaction boundaries. Existing platform roles remain the single authorization model. Per-session MFA markers carry a security version, so password/MFA changes, role revocation and session revocation invalidate prior assertions without relying on a hidden frontend route.

Quarantine is a data lifecycle, not a storage bucket name alone. Upload records start in a non-public state; an asynchronous scanner returns a trusted clean/infected result; only clean content proceeds to bounded re-encoding, AI use, compliance review/download or publication. A retryable unknown scanner result is not treated as clean. Keeping the scanner on the private application network avoids a public scanning endpoint.

The production Compose file is separate from the developer stack so developer bind mounts, Mailpit and public database ports cannot accidentally become production defaults. One HTTPS ingress is the only published service, and production configuration fails when essential deployment values are absent. Human approval remains the deployment control; actual secrets, TLS, provider credentials, DNS and cloud backup policies belong to the deployment environment rather than source control.

The Phase 08 controls are engineering foundations, not proof of production operations, formal penetration testing, legal compliance or a live commercial pilot. Those claims require independent external evidence listed in the launch checklist.
