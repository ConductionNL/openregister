
## 2026-12-18T13:31:05Z jc-7
- Main (3fc6dd3) Hydra Gates: only the maintainability floor is red. gate-106 is gone (rename landed via #2927); the migration for it is filinq#2941 (READY).
- Floor measured locally: unit_interfacing 2.81 -> 2.76, component_independence/entanglement 5.50 -> none. With .github#1116's floor_check the component pair returns to 5.50; with .github#1135 nothing changes for the floor. So after #1116 the one code item left is unit_interfacing (+0.05 needed): cut parameter counts in the widest PHP/JS units (3+ params share). Not started; next run: run check_sig_maintainability.build_report (pass jscpd=None, load_lizard()[0]) with worst(n=40) per language, refactor the widest non-constructor PHP units onto value objects, re-run floor_check against-floor.
