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
| `organisation.website.view` | yes | yes | no | no | no | no |
| `organisation.website.update` | yes | yes | no | no | no | no |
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

## Phase 04 permissions

| Permission | Purpose |
| --- | --- |
| `platform.inventory.view` | Read the global catalogue in the platform workspace |
| `platform.inventory.manage` | Create, update and deactivate catalogue categories, items and variants; requires the existing platform MFA gate |
| `organisation.quote-requests.view` | Read quote requests scoped to the active provider organisation |
| `organisation.quote-requests.manage` | Create assisted requests and add, edit, remove or confirm request inventory |
| `organisation.pricing.view` | Read provider-owned rate cards and version history |
| `organisation.pricing.manage` | Create/edit draft rates and preview rates |
| `organisation.pricing.publish` | Publish and retire immutable rate versions |
| `organisation.quotations.view` | Read tenant quotations and customer-safe request details |
| `organisation.quotations.create` | Create a quotation draft from a tenant-owned request |
| `organisation.quotations.calculate` | Calculate a draft and record a reasoned manual route |
| `organisation.quotations.override` | Apply price adjustments, manual price and review resolution with audit reasons |
| `organisation.quotations.issue` | Issue an immutable, valid quotation revision |
| `organisation.quotations.revise` | Supersede an issued revision with a new draft |
| `organisation.quotations.withdraw` | Withdraw a current issued quotation |

Customers use their own verified identity or a request-specific email-verified guest credential. Guest credentials do not grant provider permissions. These capabilities do not include booking, dispatch, reservation or payment rights.

## Phase 05 booking and dispatch

| Capability | Permission or relationship | Scope |
| --- | --- | --- |
| View/manage provider bookings | `organisation.bookings.view` / `organisation.bookings.manage` | Active organisation membership and provider organisation ID |
| Dispatch candidates and allocation | `organisation.dispatch.view` / `organisation.dispatch.manage` | Provider booking; eligible tenant resources; explicit schedule |
| Resolve fulfilment exceptions | `organisation.fulfilment.manage` | Provider booking and exception ID |
| View/record financial entries | `organisation.payments.view` / `organisation.payments.manage` | Provider booking; no customer or driver financial access |
| Customer booking access | Authenticated customer ownership or verified guest quote credential | Own accepted quotation request and resulting booking |
| Driver job and milestones | Active, assigned, driving-verified workforce membership | Current allocation only; minimum stop/contact details |

## Phase 07 public website

| Capability | Permission or relationship | Scope |
| --- | --- | --- |
| View website settings and private media preview | `organisation.website.view` | Active membership, current organisation; media ownership constrained by organisation ID |
| Edit website settings, manage domains and media | `organisation.website.update` | Active membership, current organisation; every update is audited |
| Configure public service card description and visibility | `organisation.services.manage` plus website permission | Existing tenant service record; does not change operational eligibility or pricing |
| Public website content | Exact verified hostname or exact non-production preview mapping | Active/approved published organisation only; no private tenant IDs in request-selected resolution |
| Public image | Current published host plus approved organization-owned media | Approved marketing media only; customer quote photos and compliance files remain private |
