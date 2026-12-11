# Design: example-set-frankendesk

- **Configuration only.** The set is data in OpenRegister's example-sets folder; nothing in PHP or JS names
  La Frankendesk.
- **Fictional and foreign.** Stadt Freiburg is a German municipality, so the cast has no KVK number, no
  vestigingsnummer, no BSN and no `requires` registers. E-mail addresses end in `.example`.
- **Shares an instance with the other sets.** Account ids (`ines`, `jonas`, `sofia`) clash with neither the kvk nor
  the zuiddrecht cast.
- **Adopts the seed's account.** Launchpad's seed makes `ines` before the set installs, so the demo installs with
  `--adopt ines`; remove then leaves her account (REQ-EXS-003). Existing groups are used and never deleted.
- **Days are offsets.** The relation started six days before the install day (`{{date:-6}}`), as the boards show it
  on the fourth working day of a ten-day onboarding.
