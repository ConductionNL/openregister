# Proposal: wilgenboom-example-set

## Why
learniq's pupil page (change learner-list-and-page-follow-the-boards, T6) reads the conversation between a school and a pupil's guardians from portaliq, and the board wilgenboom/LqDetail draws one: Fatima Hulstkamp's question about Vera's topography and Meester Daan's answer. No school set seeds portaliq: learniq's po set writes only learniq's register, and OpenRegister's example-set mechanism knows only zuiddrecht. Decision 29 Nov 2026 (coordinator, delegated by Ruben, option (a)): a new OpenRegister example set `wilgenboom`, with portaliq's part in portaliq's own `lib/Settings/example-sets/wilgenboom.json`, installed after learniq's po set, like zuiddrecht.

## What changes
- `lib/Settings/example-sets/wilgenboom.json`: the set's master file, with an empty cast (the school's accounts come from learniq's po set and are named by their account ids), the Europe/Amsterdam time zone and the apps that take part (openregister, learniq, portaliq).
- A catalogue test that the shipped file gathers and creates no accounts.

## Impact
Data only; no code changes. portaliq ships its fragment in portaliq (ConductionNL/portaliq, branch cloud/b-learniq-help-learner-list-wilgenboom-thread).
