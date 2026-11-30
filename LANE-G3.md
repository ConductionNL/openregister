# Lane G3: thematiq KvK layout and header (thematiq, base development)
Gap #3 in feasibility.md. Taken over from a local agent stopped for machine standby (30 Nov ~13:05 UTC).
Ruben: "kvk.nl doesn't have a petrol header, investigate." The thematiq kvk set (development, #2081) pinned the Nextcloud
header to #00526e (petrol) and made magenta #aa418c the primary element. Boards kvk/Header and kvk/Dashboard (design-system
main, screens-src/kvk/) and kvk.nl show a WHITE header with a 6px magenta-to-orange band on top
(linear-gradient(90deg,#aa418c,#ff9300)), the KVK wordmark in petrol, petrol #00526e as primary element, magenta as the
action (primary button) colour, orange only for badges/highlights, radii 4px controls 8px cards, straight bars.
Rule: token VALUES stay verbatim from @nl-design-system-community/kvk-design-tokens 1.0.0; only the mapping of upstream tokens
to Nextcloud roles changes, where upstream and kvk.nl support it. Write the reasoning into docs/reference/token-sets/kvk.md.

## Where the local agent got to
Branch `feat/brand-stripe-edge` (pushed), commit 85fa3fe77 "feat(layout): the brand stripe may run along the top edge of
the ..." (a generic shell option: the brand stripe at the top edge). It may have pushed more and may have written
handoff notes into log/G3.md on this branch: read log/G3.md first. Check `gh pr list -R ConductionNL/thematiq --head
feat/brand-stripe-edge --state all`. nextcloud-vue #2574 (merged) lets CnHeaderWidget's header band run as a gradient: do
not duplicate it.

## Do
1. Finish the generic top-edge stripe option + the kvk mapping (white header, light-header icon filter, petrol primary
   element, magenta primary buttons), goldens re-recorded the repo's way, docs page reasoning.
2. Verify per BUILD-BRIEF (no live render possible in the cloud: say so; Ruben checks it on the KvK demo stack).
3. PR `--base development`, admin merge on local green. Then log DONE.

## Ruben's findings on the login page (30 Nov 13:08 UTC, instance with only thematiq kvk)
Measured at /login with set kvk: the username field (autofocused) draws TWO lines: its 1px grey border (#949494) plus a
2px petrol outline (`outline: 2px solid #00526e`). Ruben: on hover/focus the two lines around the inputs get "weird
rounded cloud-like things at the ends". Fix generically in thematiq's form-control focus/hover mapping: one clean ring,
not border + outline doubling (e.g. the border itself turns petrol and thickens, or a single outline with the radius of
the control and outline-offset 0), radius 4px like the boards, no rounded blobs where the ring meets the label or the
input's inner edges (check NcInputField's label/border pieces: inspect the ::before/::after and the label-notch, they
are often what draws the "ends"). Check hover, focus and focus-visible on login, settings and a dialog. Write a vitest or
golden that pins the focus ring per set so it cannot regress.
