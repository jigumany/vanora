# Organisation lifecycle

Organisations begin operationally `active` and with verification `draft`; these are separate state machines. Active/draft organisations are private workspaces and are not eligible for future marketplace work. Application submission transitions a draft or information-requested organisation to `submitted`. Review, approval, rejection, information request and suspension transitions require distinct authorized platform actions and audit reasons. Approval in this phase is administrative approval only, not proof of transport compliance.

Organisation creation currently runs in a database transaction and creates the creator's active owner membership, audit event and outbox record in the same transaction. The shared database uses explicit organisation ownership and memberships; users can join multiple organisations. Independently operating drivers are represented by a single-member organisation.

```mermaid
stateDiagram-v2
  [*] --> Draft
  Draft --> Submitted
  MoreInformationRequired --> Submitted
  Submitted --> UnderReview
  UnderReview --> Approved
  UnderReview --> Rejected
  UnderReview --> MoreInformationRequired
  Active --> Suspended: platform action
  Suspended --> Active: authorized reactivation
```

Membership lifecycle, invitation issuance/acceptance, ownership transfer, audit access and platform review transitions are implemented under `/api/v1`. Tenant route middleware resolves the organisation and membership before controller actions; nested resources are fetched with both selected-organisation and resource IDs. Owner-changing operations lock the organisation row before locking the membership. Platform state transitions are separate from organisation operational status and require a reason for sensitive administrative changes. Feature, independent PostgreSQL process and real-browser tests exercise these transitions. Full MFA remains a production launch prerequisite; privileged platform administration is blocked outside local/testing until it is implemented.
