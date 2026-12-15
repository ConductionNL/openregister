# env-commercial-pipelinq handoff (cc-7, 15 Dec 2026)

State: pipelinq#5246 (part 1: stage-chance forecast, wonAt/closedAt stamped by set-fields on win/lose,
cleared on reopen, register.d 99-...-lead-closed-at.json, lead 1.17.0) is MERGED on main (3084bfcb).
Branch feature/commercial-data is gone; start the next part from main on a new feature/ branch.
openspec/changes/commercial-dashboard-data/tasks.md has 3 open tasks:

1. Repair step backfilling wonAt / closedAt of closed leads from stageEnteredAt.
   Pattern to copy: lib/Repair/BackfillLeadRelations.php (ReadsSchemaRows + FirstAdminUser traits,
   SchemaWriteTarget, objectServiceFor(), BATCH_LIMIT, appConfig register/lead_schema) and its test
   tests/Unit/Repair/BackfillLeadRelationsTest.php. Rule: status 'won' and wonAt blank -> wonAt =
   closedAt = stageEnteredAt (fall back to @self.updated); status 'lost' and closedAt blank -> closedAt
   = stageEnteredAt; never overwrite a set value. Register it under <post-migration> in appinfo/info.xml
   after BackfillLeadRelations (which itself fills stageEnteredAt for leads without one).
2. lead.lostReason: enum + free text (lostReasonNote), additive register.d fragment after
   lead-closed-at (lead 1.18.0, no 'format' on existing properties), asked in a dialog on the lose
   transition; strings in all 37 locales (l10n parity gate); reopen clears both.
3. Conduction example set: won/lost leads with wonAt/closedAt/lostReason and stage data
   (lib/Settings/example-sets/), so LpCommercial 'Gewonnen deze maand' and 'Gewonnen en verloren' show data.
