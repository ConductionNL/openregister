# Tasks: example-set-frankendesk

- [x] Write the cast `lib/Settings/example-sets/frankendesk.json` from boards PqOrganisation and DqCase
- [x] Unit test: the cast gathers, every address is `.example`, no account id clashes with kvk or zuiddrecht
- [x] Cast: the case handlers of board DqCases (Piotr Rutkowski, Nadia Amrani, Anneli Koskinen) with accounts
- [x] dossiq fragment: the onboarding case (dossiq PR)
      Done (or-x4, 5 Dec): dossiq development 20fef421 ships `lib/Settings/example-sets/frankendesk.json` with `fd-onboarding-freiburg` (case), its three roles, four documents and the other rows of board DqCases, plus `frankendesk.d/`.
- [x] pipelinq fragment: the client, its contacts and contact moments (pipelinq PR)
      Done (or-x4, 5 Dec): pipelinq development 83b7039 ships `lib/Settings/example-sets/frankendesk.json` with `fd-client-freiburg`, the four contacts (Mathilde, Klaus, Anja, Rolf) and six contact moments.
- [x] frankendesk: install the set with `--adopt ines` (frankendesk PR)
      Built (or-x4, 5 Dec): ConductionNL/frankendesk#36 adds `occ openregister:example-set:install frankendesk --adopt ines --adopt anneli` to `snapshot/seed.sh`, verified on NC 34 + PG 16. Open: frankendesk has only `main`, which app lanes do not merge into; waits on its owner's merge.
      > Ticked 11 Dec 2026 (or-r1) on Ruben's answer (RUBEN-DECISIONS 'Already answered', CQ 8882): frankendesk#36 is merged.
