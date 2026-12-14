Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this lane (14 Dec 2026). It is a MEASUREMENT, not a feature: we need hard numbers for a technical write-up that is due 19 Dec 2026. Decide everything yourself, never ask; record decisions in your final message.

RULES (all binding):
- Git identity in every clone, before any commit: git config user.name "Ruben van der Linde"; git config user.email "ruben@conduction.nl". NO Co-Authored-By and NO Signed-off-by trailers; add the trailer "Assisted-by: ClaudeCode:claude-opus-5-5". Conventional commits.
- Repos: ConductionNL/openregister (main) and ConductionNL/filinq (main). Fetch with explicit refspecs. Never rebase, never force-push. Never touch other repositories, DNS, clusters or shared instances. Kill processes by PID only, never `pkill -f`.
- SAVE OFTEN: commit and push your measurement branch after every step.
- Do not fake results. If the toolchain or a model is missing in this environment, measure what can be measured, and say exactly what could not.

QUESTION: when a person appears in a document set under several spellings, does the redaction pipeline catch every spelling, and does the post-redaction check notice the ones it missed?

Known code (read it first):
- openregister `lib/Service/Anonymisation/RedactionIrreversibilityVerifier.php`, `needles()`: the check searches the output only for the values that WERE redacted (lower-cased).
- openregister `lib/Files/Service/TextExtraction/EntityRecognitionHandler.php`, `findOrCreateEntity()` / `existingEntityQuery()`: entity identity is an exact match on (type, value, organisation).
- filinq `lib/Service/EntityConsolidationService.php`: merges per batch on lower-cased value.
- The detection method `hybrid` currently runs only the pattern layer (the rest is TODO); an evaluation corpus of 10 documents / 38 annotations exists in the repos (find it).

TASK:
1. Generate a dossier of 10 Dutch letters (plain text, and the same as PDF with a real text layer if the toolchain allows). Use 4 fictional persons and 2 fictional organisations. Each person appears under several variants across the letters: full name ("Johanna van der Berg"), initials ("J. van der Berg"), surname with capitalised tussenvoegsel at sentence start ("Van der Berg"), surname only ("Berg"), possessive ("Van der Bergs"), a name split by a line break, and an e-mail address derived from the name. Organisations: full name, abbreviation, and the name inside an e-mail domain. Keep a ground-truth file listing every occurrence (letter, offset, variant, entity).
2. Run the EXISTING pipeline as it is on main: detection (the method a default installation uses; also `hybrid` and, if a local model endpoint is available, the LLM provider), redaction, then RedactionIrreversibilityVerifier. Drive it through the services directly (a PHP script that boots Nextcloud's server container, or the app's own test bootstrap). Do not change production code.
3. Measure per entity and per variant: detected yes/no, still present in the output text layer yes/no, and the verifier verdict for that letter. Summarise: recall per entity type, number of residual occurrences, and the number of letters judged clean that still contain a residual occurrence.
4. Commit the generator, the dossier, the ground truth and the measurement script on branch `measure/redaction-residual-leak` in the repo where the verifier lives (openregister), under `tests/measurement/redaction-residual-leak/`, NOT wired into the default test suites. Push. Do not open a PR, do not merge.

HAND BACK: write the result as `app-lanes/reports/measure-redaction-residual-leak.md` on ConductionNL/openregister branch `sig-pipeline/state` (fetch, merge FETCH_HEAD, push; retry on rejection). Contents: the method in five lines, the results table, the three summary numbers, exactly what could not be measured and why, the branch head SHA. Keep it factual; no recommendations needed. Then say finished.
