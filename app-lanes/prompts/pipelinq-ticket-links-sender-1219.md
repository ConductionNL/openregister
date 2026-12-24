# Lane pipelinq-ticket-links-sender-1219: a support ticket from a known sender is linked to its contact and client

Repository: ConductionNL/pipelinq, base `main` (0.6.0-beta.6 is out). One PR. Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026: mail to support@conduction.nl creates a ticket, and the client follows that ticket in its portal (Mijn Conduction) and starts new ones there. Measured on 19 Dec on the live instance: the website support form (`website-support`, destination ticket) created ticket PQ-2026-0009 with `client: null`, although the sender's e-mail belongs to an existing contact of an existing client. A portal shows a client only the tickets linked to that client, so this ticket never reaches the client. The lead path already resolves the visitor (pipelinq#5355: `LeadFormWrites`, contact by e-mail, client by name).

## Change
- A ticket created from a public web form AND a ticket created by mail intake (`MailIntakeService`, inbound-ticket-intake) resolves the sender: contact by e-mail (reuse the #5355 resolution / `EmailMatchService`), and the contact's client; set `contact` and `client` on the ticket. An unknown sender leaves both empty (no new contact or client from a support request; staff link it later) and keeps the reporter fields as today.
- Never link on a weak match: exact e-mail (case-insensitive) only.
- Tests: PHPUnit for web-form ticket and mail ticket with a known sender (linked), unknown sender (not linked, no contact created), two contacts with the same address (no link, logged).

## Verify and release
Full suites once, a live NC35 check of both paths, release a beta per the release process.

## Hand back
`READY pipelinq#<pr> pipelinq-ticket-links-sender-1219 <one line>` and the version in COORDINATOR-QUEUE.md. Kill processes by PID only.
