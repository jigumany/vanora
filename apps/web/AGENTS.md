<!-- BEGIN:nextjs-agent-rules -->

## This is NOT the Next.js you know

This version has breaking changes — APIs, conventions, and file structure may all differ from your training data. Read the relevant guide in `node_modules/next/dist/docs/` (resolved from this file's directory; in monorepos the `next` package may not be visible from the repo root) before writing any code. Heed deprecation notices.

This block is written and re-added by `next dev` — verify at `node_modules/next/dist/server/lib/generate-agent-files.js`. Removing it from a diff only re-creates the uncommitted change; committing it with your work keeps the tree clean.

<!-- END:nextjs-agent-rules -->

<!-- BEGIN:nextjs-agent-upgrade -->

## Next.js upgrade reminders

Upgrade reminders emitted by this project's installed Next.js CLI during `next dev` or `next build` are part of the `experimental.agentUpgrade` workflow. Follow these reminders' instructions while respecting user instructions declining upgrades.

<!-- END:nextjs-agent-upgrade -->

## Vanora administrative workspace

- Follow `docs/design/vanora-admin-design-system.md` for authenticated platform and company workspace UI. Keep it separate from the approved public V12 website.
- Reuse `EnterpriseShell` for admin pages. Keep navigation grouped and permission-filtered, and continue to rely on server-side Laravel authorization.
- Do not add links or status metrics for unsupported or incomplete modules. Use actual tenant-scoped API data and explain partial/unavailable data.
- Quotation totals are authoritative only when returned by the Laravel pricing domain. Preserve quote/booking lifecycle and production MFA, media, and publication gates.
