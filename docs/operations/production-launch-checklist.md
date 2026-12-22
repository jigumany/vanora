# Production launch checklist

Status at Phase 08 engineering completion: **NO-GO for real customers until all external controls below are evidenced.**

- [ ] Production host ownership, firewall, patching and secret manager approved.
- [ ] Production administrator identity process, MFA enrollment, two-person MFA recovery, and role session revocation exercised.
- [ ] Verified mail sender/domain, deliverability, bounce handling and email verification smoke test.
- [ ] OpenAI or approved manual inventory mode selected; live key/model/terms/retention/cost limits verified.
- [ ] Mapbox or approved manual routing mode selected; live key, billing/accuracy and fallback verified.
- [ ] ClamAV signature updates, resource limits, alerting, EICAR/clean scan and queue recovery verified in the target environment.
- [ ] Domain ownership, custom-domain TLS and website publication controls verified for each tenant.
- [ ] Encrypted off-site database and media backups scheduled; RPO/RTO accepted; isolated restore measured.
- [ ] Operational monitoring, paging, queue/scanner/provider/backup dashboards and incident contacts tested.
- [ ] Query plans and expected first-pilot database volume reviewed; load test targets agreed.
- [ ] Business owner approves pilot tenant identity, lawful services, rates, availability, insurance, cancellation/refund, payment procedure and customer support.
- [ ] Privacy/legal reviewer approves terms, privacy notice, retention schedule, rights handling and required compliance analysis.
- [ ] Full browser transaction and negative cross-tenant/auth/media tests pass on the release image.
- [ ] Deployment approval, backup-before-migration, rollback limits and real production smoke test approved.

Payment scope follows the approved MVP: providers record confirmed external payments in the immutable manual ledger. No gateway, card storage, escrow, wallet or automated payout is implemented. Customer collection method, provider settlement, commission and refund procedures require explicit business-owner approval. An unpaid booking remains unpaid.
