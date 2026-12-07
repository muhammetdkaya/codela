# Customer acquisition — current workflow (7 December 2026)

The private Codela.dev module is external-research-only. The former WordPress map/feed discovery, automated inbox polling, AI/Google providers and legacy rollback were retired by #171 (commit 67f9f9d0; successful live deployment 47614368082). Do not restore them. Historical documentation is available in Git history.

## Responsibilities

- Ulak is the coordinator: it triggers specialist research or development agents, tracks progress and failures, and reports results and approval requests. It does not perform the research or implementation itself.
- The specialist research agent finds suitable independent businesses, verifies evidence and corporate contact details, and prepares candidate data and optional mail drafts.
- Muhammet approves the candidates and individual outbound communications.
- Codela Brain stores approved candidates and manages the communication workflow. A direct Ulak integration is future work, not a deployed capability. Frontend Brain and homepage scrolling are owner-accepted; do not reopen or redesign them without a new request.

## Current import and mail contract

An administrator opens Brain → Firmalar → Onaylı adayları aktar and pastes a JSON array of 1–50 candidates (up to 64 KB). Each row requires name, website, service (a catalog key or label), finding, evidence_url and approval_ref. Website and evidence URLs must be HTTPS. Optional mail includes recipient, contact_url, subject and body; the published corporate contact must belong to the company website. Preview is not persistence. Select valid new candidates and confirm; duplicate domains are rejected. Import performs no network research, creates no outgoing mail and schedules no task.

An approved candidate with a prepared email may be separately moved into the Brain approval queue after recording the legal basis and confirming eligibility. Sending requires another explicit, revision-bound administrator approval. The module reuses WordPress wp_mail and the existing contact identity. SMTP is the only cost-guard provider: 20 attempts/day UTC, no paid fallback, owner attestation or explicit server policy for included/no extra charge. Acceptance is not delivery; verify applicable commercial messaging, opt-out and privacy obligations before any send. Do not use personal mailboxes. Keep existing suppression records and historical data intact; never erase records or credentials merely to tidy source files.

The former discovery-named lock still serializes approved import, draft preparation and record removal. The retired cron-hook names exist only to cancel old scheduled jobs. Retain those compatibility safeguards.

Real approved candidate import and actual agent-triggered coordination have not yet been verified end to end. Do not report them as complete.
