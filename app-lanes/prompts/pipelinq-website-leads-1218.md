# Lane pipelinq-website-leads-1218: website contact and partner forms create a lead with its contact

Repository: ConductionNL/pipelinq, base `main`. One PR. Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026 (supersedes decision 179 for these forms): contact, demo and partner forms on conduction.nl and commonground.nu land as LEADS in Pipelinq; the support form stays a TICKET (as do mails to support@). On cloud.conduction.nl the published web forms `website-contact`, `website-partner` and `website-support` all have destination `pipelinq/ticket` and map the visitor to ticket fields (`reporterName`, `reporterEmail`, `reporterPhone`, `reporterOrganisation`, `description`, `sourceUrl`). A `lead` requires `title` and `pipeline` and has no reporter fields: it refers to a `contact` (and `client`).

## Change
- A web form with destination `pipelinq/lead` resolves the visitor to a contact before it creates the lead: match by e-mail (reuse `EmailMatchService` / the contact-first create in `ContactSyncController`, which provisions the Nextcloud Contacts card and `contactsUid`), create the contact when none matches, and the client from the organisation field when given (match by name, else create). The lead gets `title` (fallbacks as today), `description` (the message), `source` (the form key), `contact`, `client`, `pipeline` (the default pipeline, or a `fixed.pipeline` on the form), `status: open`.
- Field mapping for a lead form supports mapping visitor fields onto the contact (`contact.name`, `contact.email`, `contact.phone`) and the client (`client.name`) next to lead properties.
- Ship the forms: `website-contact` and `website-partner` default to destination lead; `website-support` stays ticket. A repair step updates an installation's published forms ONLY when they still equal the shipped ticket defaults (never touch a customised form).
- The website's EnquiryForm needs no change (same endpoint and `source`).
- Tests: PHPUnit for the contact match/create, the client match/create, the lead created with contact and pipeline, idempotency (Idempotency-Key), the repair step's "only untouched forms" rule; the public endpoint still refuses unknown keys.

## Verify and release
Full suites once; a live NC35 submit of each form (contact -> lead with contact, partner -> lead, support -> ticket). Release a beta per the release process.

## Hand back
`READY pipelinq#<pr> pipelinq-website-leads-1218 <one line>` and the version in COORDINATOR-QUEUE.md; the coordinator updates cloud and proves it with a real submit on conduction.nl. Kill processes by PID only.
