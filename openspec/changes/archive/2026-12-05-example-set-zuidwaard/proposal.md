## Why

workspace-demo gets a fifth setup, `business`: a fictitious installation company in the Zuiddrecht region that installs heat pumps and solar panels and runs a maintenance service. Its apps (pipelinq, shillinq, humaniq, planninq, launchpad) need one shared cast, and only OpenRegister's fragment may carry it.

## What changes

- `lib/Settings/example-sets/zuidwaard.json`: the cast of the Zuidwaard example set, no objects. Zuidwaard Installatietechniek B.V. with ten staff that get an account (owner, two in sales, a planner, four technicians, finance, office manager) in seven groups, five households as customers, three business customers (a housing association, an owners' association, a garage) and two suppliers, each with a contact. One OpenRegister organisation, `zuidwaard`, holds the staff.
- Everything is fictional: e-mail addresses end in `.example`, no BSN, no KVK number. No account or group id is one the frankendesk, kvk or zuiddrecht cast uses, so the sets can share an instance.
- `tests/Unit/Service/ExampleSet/ZuidwaardCastTest.php` checks that.

## Impact

Data only, no code. Every other app adds its part in its own `lib/Settings/example-sets/zuidwaard.json`.
