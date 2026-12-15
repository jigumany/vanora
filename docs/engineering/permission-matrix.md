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
| `organisation.services.view/manage` | yes / yes | yes / yes | view | no | no | view |
| `organisation.depots.view/manage` | yes / yes | yes / yes | view | no | no | view |
| `organisation.service-areas.view/manage` | yes / yes | yes / yes | view | no | no | view |
| `organisation.vehicles.view/manage` | yes / yes | yes / yes | view | no | no | view |
| `organisation.workforce.view/manage` | yes / yes | yes / yes | no | no | no | no |
| `organisation.availability.view/manage` | yes / yes | yes / yes | no | no | no | no |
| `organisation.compliance.view` | yes | yes | yes | no | no | yes |
| `organisation.compliance.upload` | yes | yes | no | no | no | no |
| `organisation.compliance.review` | yes | yes | no | no | no | no |
| `organisation.compliance.download` | yes | yes | no | no | no | no |
| `organisation.compliance.requirements.manage` | yes | yes | no | no | no | no |
| `organisation.eligibility.view` | yes | yes | yes | no | no | no |

Platform compliance officers have `platform.compliance.review`, including MFA guarded private-document review/download routes. Platform permission keys also include `platform.services.manage`, `platform.vehicle-types.manage`, `platform.equipment-types.manage`, `platform.organisations.view`, `platform.organisations.review`, `platform.organisations.approve`, `platform.organisations.suspend` and `platform.audit.view`. Platform roles are super administrator, operations administrator, compliance officer, customer support and finance administrator. Assignments are separate from organisation membership. Role seeding is idempotent, and effective permissions are queried from persisted assignments so updates apply immediately. Production platform access fails closed outside local/testing until per-session MFA and recovery exist; an enrollment timestamp alone is insufficient.
