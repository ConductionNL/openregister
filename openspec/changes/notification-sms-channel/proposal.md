# Notifications can go out as SMS

## Why
An app builder who declares notifications on a schema has no way to reach people on their phone. `POST /api/integrations/sms/send` already relays to a configured OpenConnector SMS source, so the gateway and its credential exist; the notification side lacks the channel.

## What changes
- `sms` joins the channels a rule may declare. A rule with it names a `source` (`cmcom-sms`, `messagebird-sms` or `twilio-sms`) and a `phoneField`, the object property that holds the number. A schema save without either is refused, naming the missing key.
- Decision (Ruben, 28 Dec 2026): a notification SMS goes only to recipients who opted in; `sms` joins the per-recipient channels. Residents without a Nextcloud account do not get one.
- An object whose phone property is empty is skipped and logged; the rule's other channels still deliver.

## Slices
1. The declaration: the validator accepts `sms` and checks `source` and `phoneField` (this change's first PR).
2. The delivery: the dispatcher sends through the SMS relay for recipients who opted in, and `sms` joins `PER_RECIPIENT_CHANNELS`.
