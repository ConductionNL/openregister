# shillinq-payment-term-setting-1223 (coordinator, 23 Dec 2026)

Ruben, 23 Dec: "the payment term should be configurable; it is ok to test on 30 days, but configure the Conduction environment (cloud.conduction.nl) to use 14 days."

Today (shillinq#4152, merged 22 Dec) the default payment term is a constant: `OCA\Shillinq\Service\PaymentTerm::DEFAULT_DAYS = 14`. Every invoice path uses it: the time-and-expense generator, `InvoiceDraft`, batch create, quick draft and object-request invoice. New customers also get 14 as a schema default (`lib/Settings/register.d/zzzzzzz-customer-payment-term-default.json`). OpenSpec change: `openspec/changes/payment-term-default-14/`.

## Goal
The default payment term becomes an app setting, so each environment chooses its own.
- **Setting:** app config `shillinq` / `default_payment_term_days`, an integer of days, valid range as PaymentTerm already enforces. **Default 30** when unset (the product default; tests and fixtures run on 30).
- **One home:** `PaymentTerm` reads the setting through `IAppConfig` (injected, not static) and keeps the same fallback rules: a customer's own term wins; a missing or out-of-range term falls back to the setting. Every caller keeps going through PaymentTerm.
- **New customers:** a new customer starts with the configured default, not a hard-coded schema number. Either drop the fixed schema default and fill the term on create from the setting, or keep a schema default of 30. Pick the one that matches how shillinq already fills defaults, and say which in the PR.
- **Admin UI:** the setting is editable in shillinq's admin settings, the app config side; there are no user settings pages. Use the existing admin settings section and nc-vue widgets, with a Dutch and English label that goes through the writing skill rules (no em-dashes, sentence case).
- **Tests:** unit tests for PaymentTerm with the setting unset (30), set (14), and a customer's own term overriding both. Update the three quick-draft due-date tests back to the configured default rather than a literal. The frontend unit tests expect 30 when unset.
- **OpenSpec:** a delta on the payment-term change that says the default is configurable (30 out of the box) and that the Conduction environment runs 14.
- **Cloud config:** do NOT change cloud.conduction.nl yourself. In accounts/FOR-RUBEN.md under `## shillinq-payment-term-setting-1223`, write the exact one-line command for after the release reaches cloud: `occ config:app:set shillinq default_payment_term_days --value=14 --type=integer`. Also write the admin settings path that does the same thing.

## Rules
- shillinq main was made green from the laptop at 08:00Z today (#4165). Your PR into main must keep it green: run the diff check, then `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once, plus `npm run lint` and `npm run test:unit`.
- Branch `feature/payment-term-setting-1223`, PR into main, NON-DRAFT when done, then write `READY shillinq#<n>` in COORDINATOR-QUEUE.md.
- Commits are conventional, with no AI trailers of any kind. Never force-push or rebase.
- Name code after what it does; no client or procedure names.

Done when the PR is READY and the FOR-RUBEN line is written. Then create accounts/done/shillinq-payment-term-setting-1223.
