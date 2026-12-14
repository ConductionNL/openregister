# Tasks: a-leaf-declares-how-it-loads

## 1. The declaration

- [x] 1.1 `LeafDescriptor::$loadStrategy`, null by default, with the three
      named conventions.
- [x] 1.2 `LeafRegistry` refuses only a claimed `shared-entry` with no bundle.
      Silence and `own-script` register.

## 2. The declaring apps

- [x] 2.1 Measured, 2026-09-18: of the five apps that declare a render surface,
      **humaniq** and **planninq** use `shared-entry` (bundle present, no init
      script), **decidiq** and **hermiq** use `own-script` (init script, no
      bundle), and **buildiq** no longer declares a render surface at all after
      buildiq#861 retired the one it never built.
- [x] 2.2 Migrate the four remaining descriptors to state their strategy, one
      PR per repository. Until they do, they are silent, which registers.
      Done in the apps, read 5 Dec 2026 (or-x2) on each development head: humaniq@1f0747e `RenderLeafListener` (agenda and hours leaves) and planninq@9094352 `RegisterProjectsLeafListener` state `shared-entry`; decidiq@75479b8 `AbstractRenderLeafListener` (decisions and approval-chain leaves) and hermiq@670040f `RegisterAgentLeafListener` state `own-script`. Each guards the argument so it runs beside an OpenRegister without `loadStrategy`. No other render-surface descriptor exists in the four.

## 3. What is deliberately not done

- Not in this change (deliberately not done, for the reason given): making the
  declaration mandatory. All four fleet descriptors declare now, but a
  required field would still refuse any descriptor from an app version built
  before it, or from an app outside the fleet, and silence registers safely.
  DECISION (or-x2, 5 Dec 2026): it stays optional.
- Not in this change (deliberately not done, for the reason given): verifying
  `own-script`. The platform cannot: the app loads that bundle itself, from
  its own boot. Taking the app's word is the honest position, and it is why
  the strategy is named rather than inferred.
