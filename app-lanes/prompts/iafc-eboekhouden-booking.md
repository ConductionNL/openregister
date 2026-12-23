# Lane iafc-eboekhouden-booking: shillinq books on the ledger principle, following e-Boekhouden's booking system (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. Apps: shillinq (main) and integriq (package `eboekhouden-shillinq`). Small PRs to main. e-Boekhouden itself is never called in this lane (no live token in the pool): work from unit fixtures shaped like the API answers. Load the `writing` skill before any user-facing text.

## Ruben's decision (23 Dec 2026, verbatim)

"We should follow the booking systematics of e-boekhouden for shillinq, and shillinq should of course also be based on the ledger principle."

So this is a design change in shillinq first, the e-Boekhouden mapping second. Start with an OpenSpec change in shillinq (`openspec/changes/ledger-booking-types/`): proposal, design, spec delta, tasks. Then build it. Code is generic and named by what it does (a booking type, a VAT code), never by e-Boekhouden: e-Boekhouden's system is the model, its name appears only in the integriq package.

## The ledger principle

- Every booking is one journal entry of lines on ledger accounts. Debit total equals credit total, always. An entry that does not balance is refused, not stored.
- A ledger account's balance is the sum of its lines. It is derived, never stored as truth.
- Ledgers are identified by their identity (uuid / source reference), not by their code. Codes may collide: the local e-Boekhouden read has TWO ledgers with code `1600` (Crediteuren and Voorbelasting). Lines must reference the ledger, and code uniqueness is a finding, not an assumption.

## e-Boekhouden's booking system, adopted

A booking has a type, one main ledger, and lines on other ledgers. Each line carries an amount, a VAT code and a VAT amount; the booking says whether amounts are including or excluding VAT (`inExVat`). The VAT line is generated from the VAT code; the user never books it by hand.

| Type | Main ledger | Lines (net) | Generated VAT line | Main ledger side |
|---|---|---|---|---|
| 1 Invoice received | Accounts payable | Debit | Debit on the VAT code's input-VAT ledger | Credit, gross |
| 2 Invoice sent | Accounts receivable | Credit | Credit on the VAT code's output-VAT ledger | Debit, gross |
| 3 Invoice payment received | Bank/cash | Credit (receivables) | none | Debit |
| 4 Invoice payment sent | Bank/cash | Debit (payables) | none | Credit |
| 5 Money received | Bank/cash | Credit | Credit on output-VAT ledger | Debit |
| 6 Money spent | Bank/cash | Debit | Debit on input-VAT ledger | Credit |
| 7 Memorial | none | each line its own side | as booked | none |

A negative amount (credit note) flips the sides. The current mapping's `counterLedgerSide` already matches these sides; what is missing is the separate VAT line: today the VAT is added into the revenue/cost line, so a 10,000 + 21% sale is staged as 12,100 revenue and only 4 of 10,819 mutations touch the VAT ledgers.

- VAT codes are configuration in shillinq: code, rate, direction (output/input), the VAT ledger it posts to, and reverse-charge/zero-rate behaviour. Ship the Dutch defaults (high 21, low 9, zero, exempt, reverse charge, EU/non-EU) as seed configuration, not as code. The e-Boekhouden VAT code names map onto them in the integriq package.
- shillinq's own new bookings (invoices, payments, expense claims) use the same booking types and VAT codes, so imported and native bookings are one system.

## Import

- Map e-Boekhouden mutations 1:1 onto these booking types, with the generated VAT lines. Keep `sign-rule-unverified` only until the proof below passes; keep `unbalanced-mutation` (390 locally) as findings, never forced to fit.
- Post staged accounting-source batches as journal entries (today `parse` rejects them and nothing books). Idempotent per sourceRef.

## Proof (built here, run by the coordinator on :8080)

Build a read-only reconciliation: per ledger and per year, shillinq's derived balance against the source's own balance (e-Boekhouden's ledger balance endpoint through the read-only integriq source; GET only). Output a table of differences. The rules count as proven only when every difference is zero or explained by a finding. The coordinator runs it locally; the lane only builds and unit-tests it.

When the PRs are open and green, append to `iafc/RESULTS.md` (PR numbers, what the coordinator must run on :8080), create `accounts/done/iafc-eboekhouden-booking`, say finished.
