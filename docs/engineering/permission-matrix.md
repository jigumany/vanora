# Initial permission matrix

| Permission | Owner | Administrator | Dispatcher | Driver | Finance | Viewer |
| --- | --- | --- | --- | --- | --- | --- |
| `organisation.profile.view` | yes | yes | yes | yes | yes | yes |
| `organisation.profile.update` | yes | yes | no | no | no | no |
| `organisation.members.view` | yes | yes | yes | no | no | yes |
| `organisation.members.invite` | yes | yes | no | no | no | no |
| `organisation.members.update` | yes | yes | no | no | no | no |
| `organisation.members.revoke` | yes | yes | no | no | no | no |
| `organisation.ownership.transfer` | yes | no | no | no | no | no |
| `organisation.settings.view/update` | yes / yes | yes / no | view | no | view | view |
| `organisation.audit.view` | yes | yes | no | no | no | no |
| `organisation.verification.submit` | yes | yes | no | no | no | no |

Platform permission keys are `platform.organisations.view`, `platform.organisations.review`, `platform.organisations.approve`, `platform.organisations.suspend` and `platform.audit.view`. Platform roles are super administrator, operations administrator, compliance officer, customer support and finance administrator. Assignments are separate from organisation membership. Role seeding is idempotent, and effective permissions are queried from persisted assignments so updates apply immediately. PostgreSQL feature tests cover scope separation and escalation. Production platform access additionally fails closed without confirmed MFA; enrollment and browser E2E are still outstanding release gates.
