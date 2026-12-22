# External integrations configuration matrix

| Capability | Provider/configuration | Safe fallback | Local engineering check | External release evidence |
|---|---|---|---|---|
| Inventory recognition | `INTELLIGENCE_PROVIDER=openai`, `OPENAI_API_KEY`, `OPENAI_API_ENDPOINT`, `INTELLIGENCE_MODEL`, `INTELLIGENCE_CIRCUIT_FAILURE_THRESHOLD`, `INTELLIGENCE_CIRCUIT_OPEN_SECONDS` | Customer/provider manually enter and confirm inventory; AI is advisory only | Fake provider, strict schema, bounded retry and shared-cache circuit-breaker tests; scanned images only | Authorized test key, approved model/terms, cost limit, retention and live smoke test |
| Routing | `ROUTING_PROVIDER=mapbox`, `MAPBOX_ACCESS_TOKEN`, `MAPBOX_DIRECTIONS_URL` | Provider records a manual route and quotation | Fixture and unavailable-provider tests | Authorized key, billing limits, route accuracy review and live smoke test |
| Transactional email | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS` | Queue/outbox retries and operator-visible failed jobs; email delivery is not claimed | Mailpit captures local verification and transactional messages | Verified sender/domain, SPF/DKIM/DMARC, credential, deliverability and bounce/complaint handling |
| Malware scanning | Internal `clamav` service, `CLAMD_HOST`, `CLAMD_PORT`, timeout and security queue | Fail closed: media remains private and cannot be analyzed, reviewed as clean or published | Clean/EICAR protocol tests and queue retry behavior | Production sizing, signature updates, alerts, restore and incident tests |
| Off-site backup | `BACKUP_BUCKET`, `BACKUP_AGE_RECIPIENT`, `BACKUP_KMS_KEY_ARN`, AWS workload identity | No production backup is claimed until object upload and restore evidence exist | Encrypted export and isolated restore exercise | Cloud role, KMS policy, retention/lifecycle, off-site object and scheduled restore proof |

Blank credentials mean unavailable, not simulated success. Automated tests use deterministic fakes; do not place live credentials in test configuration. The production console reports only whether expected provider configuration exists, never key values.
