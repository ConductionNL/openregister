"""Lane -> epic/story map for bin/stories-migrate.py (24 Dec 2026).

Every open lane of accounts/archive/LANES-frozen-2026-12-24.tsv appears here once. A lane either
becomes a story (`story`), is absorbed into another story (`absorb`, its
prompt and notes are carried into that story), or becomes an epic
(`app-*` lanes, handled in the script).

Scenario tuples are (name, given, when, then).
"""

FLEET = [
    "openregister", "opencatalogi", "integriq", "filinq", "thematiq", "launchpad",
    "stackiq", "larpinq", "dossiq", "pipelinq", "shillinq", "learniq", "portaliq",
    "decidiq", "buildiq", "keepiq", "hermiq", "humaniq", "versioniq", "planninq",
]

APP_TITLE = {
    "openregister": "OpenRegister", "opencatalogi": "OpenCatalogi", "integriq": "Integriq",
    "filinq": "Filinq", "thematiq": "Thematiq", "launchpad": "Launchpad", "stackiq": "Stackiq",
    "larpinq": "Larpinq", "dossiq": "Dossiq", "pipelinq": "Pipelinq", "shillinq": "Shillinq",
    "learniq": "Learniq", "portaliq": "Portaliq", "decidiq": "Decidiq", "buildiq": "Buildiq",
    "keepiq": "Keepiq", "hermiq": "Hermiq", "humaniq": "Humaniq", "versioniq": "Versioniq",
    "planninq": "Planninq", "nextcloud-vue": "nextcloud-vue",
}

# Who uses the app, for the drafted user-story sentence of an OpenSpec change.
APP_ROLE = {
    "openregister": "an administrator or app builder on OpenRegister",
    "opencatalogi": "a catalogue publisher",
    "integriq": "an integration administrator",
    "filinq": "an employee who handles documents",
    "thematiq": "an organisation that themes its Nextcloud",
    "launchpad": "a Nextcloud user on their start page",
    "stackiq": "an administrator of software environments",
    "larpinq": "a game organiser",
    "dossiq": "a case handler",
    "pipelinq": "a sales or service employee",
    "shillinq": "a finance employee",
    "learniq": "a teacher or learner",
    "portaliq": "a portal visitor or portal administrator",
    "decidiq": "a board secretary or member",
    "buildiq": "an app builder",
    "keepiq": "a user who keeps passwords and secrets",
    "hermiq": "an operator of agents and flows",
    "humaniq": "an HR employee or manager",
    "versioniq": "an administrator who manages app versions",
    "planninq": "a planner",
    "nextcloud-vue": "a developer of a Conduction app",
}

# Build order (Ruben 30 Oct, still the order for OpenSpec build stories).
BUILD_PRIORITY = {"dossiq": 5, "pipelinq": 5, "portaliq": 5, "shillinq": 6, "learniq": 6, "planninq": 6}
DEFAULT_BUILD_PRIORITY = 7

PRIVATE_LANES = {
    "hub-github-dossiq-twoway-sync-1219", "hub-keepiq-passwork-finish-1219", "iafc-eboekhouden-booking",
    "iafc-run-log-size", "integriq-jira-tempo-sync-1220", "jira-data-completeness-1220",
    "integriq-github-app-connection-1220", "mijn-conduction-data-1222", "contract-flow-1223",
    "vng-demo-env", "build-dep-hydra-console", "demo-officeeu-match-1223", "coordinator",
    "mijn-conduction-build-r2-1222",
}

# ---------------------------------------------------------------- epics
# key -> dict(repo, title, goal, value, scope, out, measures, kind, priority)
THEME_EPICS = {
    "portal-boards": dict(
        repo=".github", kind="feature", priority=1,
        title="Portals and start pages match their drawn boards",
        goal="The portals (mijn-conduction, mijn-commonground) and the shared shell, widgets and theme look exactly like the boards on identity.conduction.nl/screens.",
        value="What product owners approved on the boards is what users get; one widget chrome and one theme base for every app.",
        scope="portaliq portal boards, the conduction board gap, widget chrome in nextcloud-vue, thematiq consolidation and its core-apps findings.",
        out="New boards (drawn in the design-system repo first).",
        measures="The board measure reports 0 high flags per board; the core-apps set passes in thematiq.",
    ),
    "or-gates": dict(
        repo="openregister", kind="gates", priority=2,
        title="OpenRegister: every quality gate green on main",
        goal="Every Hydra gate and every PHPUnit leg passes on OpenRegister main, by fixing the cause.",
        value="Main can be released at any moment, and every app that builds on OpenRegister builds on a green base.",
        scope="The security, spec and contracts gate parts and the PHPUnit leg failures.",
        out="Inherited maintainability findings (OpenRegister app epic).",
        measures="The latest completed CI push run on main is green; no baseline or ignore entry was added.",
    ),
    "perf": dict(
        repo=".github", kind="perf", priority=8,
        title="Fleet performance: every page within the speed budget",
        goal="Every page of every fleet app loads within the agreed speed budget on the reference stack.",
        value="Users wait less, and the shared library stops shipping weight every app pays for.",
        scope="Cross-app performance: translations through Nextcloud's own l10n, the shared global script, duplicated dialogs, the measurement lanes.",
        out="An app's own performance items (each app epic carries those).",
        measures="The budget check is green for every app page; bundle sizes per app go down.",
    ),
    "process": dict(
        repo=".github", kind="process", priority=10,
        title="Delivery process: compatibility, measurement and release lines hold",
        goal="An OpenRegister change cannot break an app in production, older release lines keep working, and the fleet is measured daily.",
        value="Fewer surprises after a release and an honest daily picture of coverage and progress.",
        scope="The OpenRegister compatibility CI job, the opencatalogi 2.1 bridge, the daily coverage and burndown measurements.",
        out="App features.",
        measures="Every app that calls OpenRegister runs the compatibility job; the daily measurements land every day.",
    ),
    "tables": dict(
        repo=".github", kind="tables", priority=21,
        title="Tables prototypes for the App builder parity issues",
        goal="A working prototype and an insight note for every nextcloud/tables issue 3420 to 3481, before the Nextcloud maintainers review them.",
        value="The issue texts are tested by building them, so the upstream discussion starts from evidence.",
        scope="One draft PR on the fork and one insight note per issue.",
        out="Merging into nextcloud/tables; that is the maintainers' call.",
        measures="Every issue has an insight note with STATE: done.",
    ),
    "build-deps": dict(
        repo=".github", kind="feature", priority=10,
        title="Build dependencies: unblock open changes in other apps",
        goal="Build the piece another app's open change waits for, in the app that owns it.",
        value="Changes stop being parked on a missing dependency (Ruben, 10 Oct: build the dependency, do not park).",
        scope="Each build-dep item names the change it unblocks and the repo it is built in.",
        out="The dependent change itself (its own story).",
        measures="Every dependent change named here can continue; accounts/build-blockers.md has no open row for it.",
    ),
    "demo": dict(
        repo="workspace-demo", kind="feature", priority=20,
        title="Demo environments anyone can install and show",
        goal="The public demos install from public images and are filled through the setup wizards, with written user journeys.",
        value="Partners and product owners can run and show a demo without help from Conduction.",
        scope="Office EU and Northwind demos, OpenProject in Northwind, public images, wizard seeding, the demo film and the shared environment sweep.",
        out="Private client demos (hydra).",
        measures="A clean runner installs each demo from public images; each journey is written with screenshots.",
    ),
}

APP_EPIC = dict(
    goal="{App} main stays green, its open OpenSpec changes get built, and its performance, maintainability and test coverage keep improving.",
    value="Users get the specified behaviour sooner, and every release of {App} can ship from a green main.",
    scope="A red main, the open OpenSpec changes in openspec/changes, the app's performance items, maintainability and coverage work.",
    out="Fleet-wide work (the theme epics in ConductionNL/.github) and changes that belong to another app.",
    measures="The latest CI push run on main is green; open OpenSpec changes go down; uncovered scenarios go down.",
)

# ---------------------------------------------------------------- lane stories
# Fields: repo, epic, kind, points, title, as_, want, so, scen, tasks, base (default main)
#         absorb: 'change:<repo>/<change>' or 'perf:<KEY>' or 'skip:<reason>'
S = {}


def story(lane, **kw):
    S[lane] = kw


def absorb(lane, target, why):
    S[lane] = dict(absorb=target, why=why)


# --- app-* lanes become the app epics (handled in the script).
# --- build-<app> and perf-<repo> lanes are absorbed.
absorb("build-keepiq", "app-epic:keepiq", "the build lane works keepiq's open OpenSpec changes, each of which is now its own story")
absorb("build-portaliq", "app-epic:portaliq", "the build lane works portaliq's open OpenSpec changes, each of which is now its own story")
for _r in ["dossiq", "learniq", "nextcloud-vue", "opencatalogi", "openregister", "portaliq"]:
    absorb(f"perf-{_r}", f"perf-repo:{_r}", "each open PERF-HANDOFF.md item of this repo is now its own story")

# --- coverage splits
for _r in ["decidiq", "dossiq", "integriq", "pipelinq", "portaliq", "shillinq"]:
    for _rng, _lab in (("a-m", "A to M"), ("n-z", "N to Z")):
        story(
            f"cov-{_r}-{_rng}", repo=_r, epic=f"app:{_r}", kind="coverage", points=8, base="feature/test-coverage",
            title=f"Every scenario of the {_lab} specs has a passing test",
            as_="a product owner of " + APP_TITLE[_r], want=f"every scenario in the specs whose folder starts with {_lab} to be covered by a test that asserts its Then",
            so="a change that breaks specified behaviour fails CI before it reaches users",
            scen=[
                ("Covered scenarios are proven", f"a spec folder under openspec/specs/ starting with a letter from {_lab}", "the coverage report runs", "every scenario in it is covered by a Playwright, Newman or PHPUnit test linked with @spec, and each test was seen failing when the code was broken"),
                ("No scenario is hidden", "a scenario that cannot be tested in this environment", "it is left out", "it carries a reason-bearing @e2e exclude and is listed in the PR"),
            ],
            tasks=["List the uncovered scenarios in the range (accounts/remaining-work/cov.md)", "Browser scenarios: Playwright tests", "Non-browser scenarios: Newman or PHPUnit tests that assert the Then", "Mutation check per batch", "PR into feature/test-coverage per batch"],
        )

# --- openregister maintainability (app epic openregister)
OR = dict(repo="openregister", epic="app:openregister", base="feature/refactoring", kind="maintainability")
for _lane, _rules, _n in [("or-phpmd-coupling", "CouplingBetweenObjects", 1), ("or-phpmd-coupling-2", "CouplingBetweenObjects", 2),
                          ("or-phpmd-size", "ExcessiveClassComplexity, TooManyMethods, TooManyPublicMethods", 1),
                          ("or-phpmd-size-2", "ExcessiveClassComplexity, TooManyMethods, TooManyPublicMethods", 2)]:
    story(_lane, **OR, points=8,
          title=f"OpenRegister phpmd {_rules.split(',')[0]} findings worked off (slice {_n})",
          as_="an OpenRegister maintainer", want=f"the inherited phpmd findings for {_rules} fixed at the cause",
          so="phpmd passes on main without a baseline entry and the code is easier to change",
          scen=[("Findings go down without hiding", f"phpmd with the rules {_rules}", "it runs on main after this story's PRs", "the finding count for these rules is lower, and no baseline, threshold, ruleset or @SuppressWarnings change was made")],
          tasks=["Pick the classes with the most findings (two workers: slice 1 takes the first half of the list, slice 2 the second)", "Split or reduce each class, keeping behaviour (tests first)", "PR into feature/refactoring per batch"])

_axes = {"size-service": "unit size in services", "size-other": "unit size outside services", "complexity": "unit complexity",
         "interfacing": "unit interfacing (parameter lists)", "frontend": "frontend unit size and complexity"}
for _i in range(1, 16):
    _ax = {1: "size-service", 2: "size-other", 3: "complexity", 4: "interfacing", 5: "frontend", 6: "size-service", 7: "size-service",
           8: "size-other", 9: "size-other", 10: "complexity", 11: "complexity", 12: "interfacing", 13: "interfacing", 14: "interfacing", 15: "frontend"}[_i]
    _lane = f"unit-lane-u{_i:02d}-{_ax}"
    story(_lane, **OR, points=8,
          title=f"OpenRegister {_axes[_ax]} within the threshold (slice U{_i:02d})",
          as_="an OpenRegister maintainer", want=f"the largest offenders on {_axes[_ax]} refactored, one unit at a time",
          so="units stay small enough to read, test and change safely",
          scen=[("A refactored unit is within the threshold", f"a unit flagged for {_axes[_ax]} by gate 122", "it is refactored in this slice", "gate 122 no longer flags it and its tests still pass unchanged")],
          tasks=["Follow wave5 BUILDER.md on the modularity/packages branch for this axis", "Take the next unit of this slice", "PR per batch; the modularity lander merges"])

for _lane, _role in [("modularity-builder-b1", "B1"), ("modularity-builder-b2", "B2"), ("modularity-builder-b3", "B3"), ("modularity-builder-b4", "B4"),
                     ("modularity-builder-b5", "B5"), ("modularity-builder-b6", "B6")]:
    story(_lane, **OR, points=8,
          title=f"OpenRegister modules split into packages (builder {_role})",
          as_="an OpenRegister maintainer", want="OpenRegister's functional areas moved into packages that depend in one direction",
          so="areas can be changed and released without touching the whole app",
          scen=[("A package is built on main", "the wave5 package plan on the modularity/packages branch", f"builder {_role} finishes its next package", "the package builds, its tests pass, and no dependency points back into the core")],
          tasks=["Follow wave5/BUILDER.md and BUILD-ON-MAIN.md on origin/modularity/packages", "Build the next free package", "Hand to the lander"])
for _lane in ["modularity-lander-r1", "modularity-lander-r2"]:
    story(_lane, **OR, points=5,
          title=f"OpenRegister package PRs landed in order ({_lane[-2:].upper()})",
          as_="an OpenRegister maintainer", want="the modularity and unit-quality PRs merged one at a time in a safe order",
          so="parallel refactors do not break each other on the way in",
          scen=[("One lander at a time", "two or more ready package PRs", "the lander runs", "it merges them in plan order, only with green checks, holding the lander lease")],
          tasks=["Follow the lander steps in wave5 on origin/modularity/packages", "Merge ready PRs in order", "Log what landed"])

story("component-independence", **OR, points=8, title="OpenRegister components independent of each other",
      as_="an OpenRegister maintainer", want="the share of code exposed across components reduced until component independence is good",
      so="a change in one component does not ripple through the others",
      scen=[("Independence improves", "the external maintainability scan", "it runs after this story's PRs", "component independence is at the target and entanglement did not get worse")],
      tasks=["Find the most exposed classes", "Hide them behind contracts or move them", "PRs into feature/refactoring"])
story("coupling-hub-classes", **OR, points=8, title="OpenRegister hub classes no longer coupled to everything",
      as_="an OpenRegister maintainer", want="the classes with the highest fan-in split so fewer modules depend on them",
      so="changing a central class stops being risky",
      scen=[("Fan-in goes down", "the module lines above fan-in 10", "a hub class is split", "the count goes down and the calibrated coupling improves")],
      tasks=["Rank classes by fan-in", "Split one class per PR", "Record before and after"])
story("routes-attribute-routing", **OR, points=8, title="OpenRegister routes declared next to their controllers",
      as_="an OpenRegister maintainer", want="routes.php replaced by attribute routing on the controllers",
      so="a route and its auth posture are read in one place",
      scen=[("Routes move without loss", "a controller group in routes.php", "its routes move to attributes", "every route still answers with the same verb, path and auth, and routes.php shrinks")],
      tasks=["Move one controller group per PR", "Check route reachability (gate) per group", "Remove the old entries"])
story("thin-kernel-interfaces", **OR, points=8, title="OpenRegister kernel interfaces kept thin",
      as_="an app developer who builds on OpenRegister", want="wide kernel interfaces split into small, focused ones",
      so="an app depends only on what it uses",
      scen=[("No wide interface left", "interfaces outside the published contracts", "this story is done", "none is above 15 lines")],
      tasks=["List wide interfaces, largest first", "Split one per PR, updating implementers", "Log the count left"])
story("contract-flag-args-1221", **OR, points=8, title="OpenRegister contracts without boolean flag arguments, in every app at once",
      as_="an app developer who calls OpenRegister contracts", want="boolean flag arguments on Kernel\\Contracts replaced by clear methods, changed in every calling app in the same round",
      so="calls say what they do and no old API lingers",
      scen=[("Flags are gone everywhere", "phpmd BooleanArgumentFlag on openregister", "this story is done", "it reports 0 findings and every fleet app calls the new methods")],
      tasks=["Change one contract in openregister", "Change every calling app (search each lib/)", "Merge openregister first, then the apps"])
story("or-n1", repo="openregister", epic="app:openregister", kind="fix", points=5,
      title="OpenRegister app lane n1 follow-ups",
      as_="an OpenRegister maintainer", want="the open items of the n1 app lane worked through on main",
      so="nothing that lane found stays unfinished",
      scen=[("Items are closed with evidence", "the open items in APP-LANE-START.md for or-n1", "each is worked", "it has a merged PR with a test, or a note why it is no longer valid")],
      tasks=["Read APP-LANE-START.md and the or-n1 notes", "Fix the next open item with a test", "PR into main"])
story("ovf-n1", repo="openregister", epic="app:openregister", kind="fix", points=5,
      title="Fixes found by the browser tests, one small PR each",
      as_="a user of the fleet apps", want="the defects the browser tests found fixed, each with a test",
      so="the same defect cannot come back unnoticed",
      scen=[("A found defect is fixed", "a defect listed in the ovf-n1 prompt (for example a sent pipelinq quote still offering Add product)", "its fix merges", "a test reproduces the defect and now passes")],
      tasks=["Take the next listed defect", "Write the failing test first", "Fix in its own repo, one small PR into main"])

# --- openregister schema sources lanes belong to the OpenSpec change
absorb("or-schema-sources-l3", "change:openregister/schema-import-external-sources", "the lane builds task group L3 of this change")
absorb("or-schema-sources-l7", "change:openregister/schema-import-external-sources", "the lane builds task group L7 of this change")
absorb("build-dep-keepiq-adminhandover", "change:keepiq/client-admin-handover", "the build dependency is finishing this open change")

# --- or-gates epic
for _part, _what in [("security", "security gates"), ("spec", "spec gates"), ("contracts", "contract gates")]:
    story(f"or-main-gates-{_part}-1223", repo="openregister", epic="or-gates", kind="gates", points=5,
          title=f"OpenRegister {_what} pass on main",
          as_="an OpenRegister maintainer", want=f"the {_what} that fail on main fixed at the cause",
          so="main is green on a full-tree gate run",
          scen=[(f"The {_part} gates pass", "a branch from current main", "the Hydra gates run as CI does (--require-full-coverage --axe-external)", f"every gate in the {_part} part passes, with no new baseline or ignore entry")],
          tasks=["Reproduce the gate run as CI does", "One PR per gate into main, branch feature/or-gates-" + _part + "-<n>", "Security fixes as drafts with a review note"])
story("or-phpunit-failures", repo="openregister", epic="or-gates", kind="gates", points=5,
      title="OpenRegister PHPUnit legs green on every Nextcloud version",
      as_="an OpenRegister maintainer", want="every PHPUnit leg of the CI matrix (stable32 to 35) passing",
      so="a release works on every supported Nextcloud",
      scen=[("All legs pass", "the latest CI run on main", "the PHPUnit legs finish", "each leg passes; a skipped or cancelled leg counts as not tested")],
      tasks=["Read the latest finished run on main (do not dispatch another)", "Group failures by cause", "One fix PR per group into main"])

# --- performance theme (cross-app)
story("perf-l10n-nextcloud-native-1222", repo="nextcloud-vue", epic="perf", kind="perf", points=5, base="development",
      title="Each reader downloads only their own language",
      as_="a user of any fleet app", want="the library's translations served through Nextcloud's own l10n system",
      so="no app ships every language catalogue to every reader",
      scen=[("Only the user's language loads", "a Dutch user opening any fleet app", "the page loads", "only the Dutch catalogue is downloaded and the bundle no longer contains the other catalogues")],
      tasks=["OpenSpec change in nextcloud-vue for the l10n hook", "Wire t(appId) to Nextcloud's l10n", "Adopt in the apps", "Measure bundle size before and after"])
story("bench", repo=".github", epic="perf", kind="perf", points=3, model_override="opus",
      title="The fleet's object API speed is measured every day",
      as_="a product owner", want="a daily measurement of list, search, read and create speed on the reference stack",
      so="a speed regression shows up the day it lands",
      scen=[("The daily measurement lands", "the reference stack", "the daily run finishes", "the results for every app are stored and a regression against the day before is flagged")],
      tasks=["Run the measurement per the lane prompt", "Store the results", "Flag regressions"])
story("measure", repo=".github", epic="process", kind="process", points=2,
      title="The fleet's test coverage is measured every day",
      as_="a product owner", want="the fleet's coverage measured once a day after 06:00Z",
      so="coverage progress is visible without asking anyone",
      scen=[("Today's measurement exists", "a day after 06:00Z", "the measurement runs", "cov/measure-<date>.json exists for that day")],
      tasks=["Clone .github and measure per the lane prompt", "Write cov/measure-<date>.json"])
story("burndown-measure", repo=".github", epic="process", kind="process", points=2,
      title="The burndown dashboard gets fresh numbers every day",
      as_="a product owner", want="the burndown files measured and refreshed once a day",
      so="the dashboard shows where the fleet stands",
      scen=[("The files keep their shape", "the three files in accounts/burndown/", "the daily measurement runs", "they are overwritten with today's rows in the same {\"rows\": [...]} shape")],
      tasks=["Measure the 20 apps over REST", "Overwrite the three files", "Push"])

# --- process theme
story("opencatalogi-21-or22-bridge-1223", repo="opencatalogi", epic="process", kind="process", points=5,
      title="OpenCatalogi 2.1 works with OpenRegister 2.2",
      as_="an organisation on the OpenCatalogi 2.1 line", want="opencatalogi 2.1 (stable2.1) to work against openregister 2.2",
      so="we can upgrade OpenRegister without moving to OpenCatalogi 2.2 at the same time",
      scen=[("The bridge is complete", "draft PR opencatalogi#3861 on stable2.1", "its full list of incompatibilities is covered", "the PR is ready, its checks pass against openregister 2.2, and an rc release is requested from Ruben")],
      tasks=["Finish opencatalogi#3861", "Test against openregister 2.2", "Mark ready and request the 2.1.66-rc.2 release"], base="stable2.1")
story("or-compat-ci-job-1223", repo=".github", epic="process", kind="process", points=5,
      title="An OpenRegister API change breaks CI, not production",
      as_="a maintainer of an app that calls OpenRegister", want="a CI job that analyses my app against the newest OpenRegister release",
      so="a breaking OpenRegister change is caught before release",
      scen=[("Compatibility is checked", "an app that calls OpenRegister", "its CI runs", "a job analyses it against the newest OpenRegister release and fails on an incompatible call"),
            ("The job is proven", "a deliberately incompatible call on a test branch", "the job runs", "it fails, and the proof run is linked in the PR")],
      tasks=["Add the reusable job in .github", "Prove it red and green", "Mark the PR ready"])

# --- portal boards theme (public)
story("portal-boards-conduction-1220", repo="portaliq", epic="portal-boards", kind="feature", points=8,
      title="The signed-in pages of mijn-conduction match their boards",
      as_="a client signed in to mijn.conduction.nl", want="every signed-in page to look like its drawn board",
      so="the portal is as clear and complete as designed",
      scen=[("Every board matches", "the conduction Pt* boards on identity.conduction.nl/screens", "each page is compared with its board", "every listed board says matches in the progress notes")],
      tasks=["Work board by board in the prompt's order", "One PR per board (or two small ones)", "Bump register and schema versions with every register change"])
story("portal-boards-commonground-1220", repo="portaliq", epic="portal-boards", kind="feature", points=8,
      title="The signed-in pages of mijn-commonground match their boards",
      as_="a municipality employee signed in to mijn-commonground", want="every signed-in page to look like its drawn board",
      so="the portal is as clear and complete as designed",
      scen=[("Every board matches", "the commonground Pt* boards on identity.conduction.nl/screens", "each page is compared with its board", "every listed board says matches in the progress notes")],
      tasks=["PtStart first, then tickets, invoices, contract, users, environment, order, credentials", "One PR per board", "Record matches or the remaining gap per board"])
story("portal-signed-in-load-1222", repo="portaliq", epic="portal-boards", kind="fix", points=3,
      title="No blank page and no blocked call after sign-in",
      as_="a client signing in to a portal", want="the first page to draw right after sign-in without blocked requests",
      so="the portal does not look broken on first use",
      scen=[("The first page draws", "a test account signing in on mijn.conduction.nl", "the sign-in completes", "the start page draws its content without a blank state and no request is blocked")],
      tasks=["Reproduce in headless Chrome", "Fix the cause in portaliq", "One PR, ready when green"])
story("conduction-boards-gap-1217", repo=".github", epic="portal-boards", kind="feature", points=8,
      title="The conduction demo has no high flags on any board",
      as_="a product owner reviewing the conduction set", want="the shell, start page and portal boards to match their drawings",
      so="the demo shows the design we approved",
      scen=[("Boards measure clean", "the conduction demo on design-system main", "`./demo measure conduction` runs", "every board reports 0 high flags")],
      tasks=["Work the measured gaps per board", "One PR per repo (workspace-demo, launchpad, portaliq, thematiq)", "Re-measure"])
story("widget-chrome-1218", repo="nextcloud-vue", epic="portal-boards", kind="feature", points=8, base="development",
      title="Every widget has the same chrome",
      as_="a user of any dashboard", want="every widget to have the ⋯ menu top right, the footer link centred and actionable rows",
      so="widgets behave the same everywhere and I can act on them directly",
      scen=[("One chrome", "any widget on a dashboard", "it is drawn", "it shows the ⋯ menu with the default items plus its own actions, and its footer link is centred"),
            ("Rows are actionable", "a task widget", "I tick a row", "it is marked done, leaves with an animation, and a 6 second undo toast appears")],
      tasks=["Read the canon in the prompt", "Build the chrome in nextcloud-vue", "rowCheck and a check column in CnDataTable", "Adopt in the apps"])
story("conduction-core-apps-findings-1219", repo="thematiq", epic="portal-boards", kind="fix", points=5,
      title="The core apps look right in the conduction-new set",
      as_="a user of Files, Talk, Tables, Calendar and Contacts under the conduction theme", want="the 19 failing core-apps checks fixed",
      so="the theme does not break the core apps",
      scen=[("The set passes", "the conduction-new set on a Nextcloud 35 stack", "`npm run test:core-apps -- --set conduction-new` runs", "all checks pass")],
      tasks=["Reproduce the 19 failures", "Fix in small PRs per app area", "Re-run the set"])
story("thematiq-css-consolidation", repo="thematiq", epic="portal-boards", kind="maintainability", points=8,
      title="Theme sets are tokens first, with as little per-set CSS as possible",
      as_="a maintainer of thematiq", want="each set built on one base with tokens, and per-set CSS reduced",
      so="a fix lands in every set at once",
      scen=[("A fix lands everywhere", "a shared visual fix", "it is made in the base", "every set shows it without a per-set copy")],
      tasks=["Re-measure the audit", "Move per-set CSS into tokens, one PR at a time from fresh main", "Remove what the base covers"])

# --- tables theme
for _lane, _issues in [("tables-proto-w1", "3420,3421,3423,3424"), ("tables-proto-w2", "3422,3429,3430,3470"), ("tables-proto-w3", "3425,3426,3427,3428,3479"),
                       ("tables-proto-w4", "3431,3432,3433,3445,3446,3447"), ("tables-proto-w5", "3434,3435,3436,3437,3438,3474,3478"),
                       ("tables-proto-w7", "3443,3444,3449,3453,3454,3455,3456"), ("tables-proto-w8", "3450,3451,3452,3457,3458,3459"),
                       ("tables-proto-w9", "3465,3466,3467,3464,3461,3462,3463"), ("tables-proto-w10", "3468,3469,3471,3472,3473"),
                       ("tables-proto-w11", "3475,3476,3477,3480,3481,3460")]:
    _l = _issues.split(",")
    story(_lane, repo=".github", epic="tables", kind="tables", points=8, model_override="opus",
          title=f"Prototypes for nextcloud/tables issues {', '.join('#' + x for x in _l)}",
          as_="Ruben, preparing the App builder parity discussion with the Nextcloud maintainers", want=f"a working prototype and an insight note for nextcloud/tables {', '.join('#' + x for x in _l)}",
          so="each issue text is tested by building it before the maintainers review it",
          scen=[("Every issue is prototyped", f"the issues {', '.join(_l)}", "this story is done", "each has a draft PR on the fork and tables-proto/insights/<n>.md whose first line says STATE: done")],
          tasks=[f"nextcloud/tables#{x}: prototype and insight note" for x in _l])

# --- build dependencies
for _lane, _repo, _title, _want in [
    ("build-dep-buildiq-e2e", "buildiq", "Buildiq e2e tests green on a live stack", "the about 68 failing buildiq e2e tests green on a live stack, for openregister fix-object-read-visibility-gate"),
    ("build-dep-design-system-passwork", "design-system", "Boards for the keepiq Passwork sync", "the KqPassworkSync and KqAdminPasswork boards drawn on identity.conduction.nl/screens, for keepiq passwork-sync"),
    ("build-dep-integriq-idp", "integriq", "An eHerkenning IdP adapter for external advisors", "an eHerkenning identity provider adapter so external advisors can sign in at the portal, for the dossiq advice and case-type changes"),
    ("build-dep-opencatalogi-org", "opencatalogi", "OpenCatalogi reads organisations from OpenRegister", "the getCollection(organization) UI sites repointed at the OpenRegister Organisation API, for openregister consolidate-organisation-on-or"),
    ("build-dep-openregister-sparql", "openregister", "A SPARQL query endpoint over objects", "a SPARQL/query endpoint over objects (decision of 28 Nov, option c), for opencatalogi dcat-sparql-endpoint"),
    ("build-dep-pipelinq-portal", "pipelinq", "Client request SLA data for the portal", "the clientRequests SLA clock, priority target, paused clock and follow-ups, for the portaliq client support and keepiq client scope changes"),
    ("build-dep-portaliq-handover", "portaliq", "Portal handover pages for keepiq", "the portal side of the keepiq handover changes (portal-handover, handover-hardening, receipt and status, share recipient, rotation request)"),
    ("build-dep-shillinq-portal", "shillinq", "Sales orders from a portal account", "a sales order create action from a portal account and its order page, for the portaliq client plan, users and support changes"),
    ("build-dep-stackiq-client", "stackiq", "Environment status pages for portal clients", "environment pages with per-block absence wording and a self-hosted client version report, for portaliq client-environment-status and keepiq client changes"),
    ("build-dep-workspace-demo-seed", "workspace-demo", "Demo seed provisions portal clients", "the conduction demo seed to provision clients with the command, for portaliq client-portal-provisioned-accounts and thematiq token-set-menu-defaults"),
]:
    story(_lane, repo=_repo, epic="build-deps", kind="feature", points=5, title=_title,
          as_="a builder of the dependent change", want=_want, so="the dependent change can continue instead of being parked",
          scen=[("The dependency is usable", "the dependent change named in this story", "this story's PR is merged", "the dependent change's blocked task can be built on it, and accounts/build-blockers.md no longer lists it")],
          tasks=["Read the row in accounts/build-blockers.md", "Build it in this repo with an OpenSpec change if behaviour changes", "Tell the dependent story (comment) when merged"])

# --- demo epic (public)
story("demo-journeys-1223", repo="workspace-demo", epic="demo", kind="feature", points=8,
      title="Written user journeys for the Office EU and Northwind demos",
      as_="someone showing a demo", want="each persona's journey written step by step with screenshots",
      so="anyone can show the demos without help",
      scen=[("A journey can be followed", "a persona of Office EU or Northwind", "I follow their journey", "every step has an instruction and a current screenshot and ends at the persona's goal")],
      tasks=["Wait for the sibling demo stories (see the prompt's start condition)", "One journey per persona", "Screenshots from the image workflow"])
story("demo-northwind-openproject-1223", repo="workspace-demo", epic="demo", kind="feature", points=8, model_override="opus",
      title="Northwind has a real OpenProject that matches its boards",
      as_="someone showing the Northwind demo", want="a real OpenProject styled with the openproject-thematiq plugin in the demo",
      so="OpenProject in the demo looks like its boards",
      scen=[("OpenProject runs in the demo", "an image workflow run for northwind", "`./demo check northwind` runs", "every user signs in to OpenProject via Keycloak, the project exists and the measure shows 0 high flags per board")],
      tasks=["Add the OpenProject service and image", "Seed the project", "Measure against the boards"])
story("demo-public-images-1223", repo="workspace-demo", epic="demo", kind="feature", points=8,
      title="The demos install from public images",
      as_="a partner trying a demo", want="to install Office EU and Northwind from public prebuilt images",
      so="I do not have to build apps locally",
      scen=[("A clean runner installs", "a runner with no local builds", "the install job runs for officeeu and northwind", "it pulls only public images and the demo checks pass")],
      tasks=["Publish the images", "Clean-runner install job", "Include OpenProject when the sibling story lands"])
story("demo-seed-via-wizard-1223", repo="openregister", epic="demo", kind="feature", points=5, model_override="opus",
      title="Demo environments are filled through the setup wizards only",
      as_="an administrator of a demo environment", want="demo content installed through the setup wizards' example-set step",
      so="demos fill without command-line access, the same way a customer would",
      scen=[("The wizard fills the demo", "a fresh demo tenant", "the tenant file triggers the wizard example-set install", "the demo content is present and no command-line step was used")],
      tasks=["Trigger the example-set install from the tenant file", "Prove it on a fresh tenant", "Remove the command-line seeding path"])
story("zuiddrecht-seed-upgrade-path-1223", repo="openregister", epic="demo", kind="fix", points=3, model_override="opus",
      title="The Zuiddrecht demo upgrades without losing its seed",
      as_="the administrator of the Zuiddrecht demo municipality", want="the dev builds on the demo to upgrade over the existing seed",
      so="the demo stays filled after every upgrade",
      scen=[("Upgrade keeps the seed", "the demo on the pinned dev builds", "the apps upgrade", "the seeded content is still there and the upgrade finishes without manual steps")],
      tasks=["Reproduce the upgrade path from the prompt", "Fix in openregister", "Prove on a copy, never on the cluster"])
story("env-sweep-shared-r1", repo="nextcloud-vue", epic="demo", kind="fix", points=5, base="development",
      title="Shared accessibility fixes from the conduction demo sweep reach every app",
      as_="a user of any fleet app", want="the shared fixes of the demo sweep (nextcloud-vue and thematiq) adopted by every app",
      so="clipping and accessibility issues are gone everywhere at once",
      scen=[("The sweep is clean", "the conduction demo rebuilt on current main", "the sweep runs", "link-name, aria and colour-contrast findings are 0 in every app, dark mode included")],
      tasks=["Fix shared items in nextcloud-vue and thematiq", "Bump the pinned library in each app", "Re-run the sweep"])
story("movie-lane-mov", repo="workspace-demo", epic="demo", kind="feature", points=5,
      title="The demo film is recorded from the live demo",
      as_="someone presenting Conduction", want="the demo film recorded from the current demo",
      so="the film shows what the product does today",
      scen=[("The film is current", "the demo state branch", "the movie run finishes", "the film is recorded from current main and no load in it is slower than the budget")],
      tasks=["Follow the movie lane state (kvk-demo/state)", "Record", "Publish"])

# --- launchpad one-offs (app epic)
story("launchpad-budget-red-1219", repo="launchpad", epic="app:launchpad", kind="perf", points=3, base="feature/performance",
      title="The Workspace speed budget is green again",
      as_="a Launchpad user opening the Workspace", want="the Workspace within its speed budget again",
      so="the start page is fast",
      scen=[("The budget is green", "launchpad main on the reference stack", "the Workspace speed budget runs", "total and first-content times are within the approved allowance")],
      tasks=["Find what regressed since the green runs", "Fix", "Prove with a CI run"])
story("launchpad-group-admin-routes-1224", repo="launchpad", epic="app:launchpad", kind="fix", points=3, model_override="opus",
      title="Group admins can edit their group's shared dashboard",
      as_="a Nextcloud group admin", want="to edit a dashboard shared with my group",
      so="I can maintain my group's start page without a system admin",
      scen=[("A group admin edits", "a group_shared dashboard of group G", "a subadmin of G edits it", "the edit is saved"),
            ("Others cannot", "the same dashboard", "a member of G who is not a subadmin tries to edit", "the edit is refused")],
      tasks=["Fix the routes so the group-admin case works end to end", "PR on main", "Cherry-pick onto hotfix/group-dashboard-edit-permissions-1.1 (#4633)"])
story("launchpad-phpunit-attributes-1221", repo="launchpad", epic="app:launchpad", kind="maintainability", points=5,
      title="Launchpad tests use PHPUnit attributes and run on PHPUnit 13",
      as_="a Launchpad maintainer", want="the docblock test metadata replaced by attributes, then PHPUnit 13",
      so="the dependency bump does not turn the suite red",
      scen=[("The suite runs on PHPUnit 13", "launchpad tests with attributes", "the suite runs on PHPUnit 13 with failOnRisky", "it passes with no risky tests")],
      tasks=["Convert the about 1,590 annotations to attributes", "Bump PHPUnit (dependabot launchpad#4470)", "Run the suite"])

# --- old per-app benchmark lanes (performance, app epics)
for _lane, _repo in [("perf-dossiq-n1", "dossiq"), ("perf-learniq-d1", "learniq"), ("perf-portaliq-n1", "portaliq"),
                     ("perf-stackiq-n1", "stackiq"), ("perf-thematiq-d1", "thematiq")]:
    story(_lane, repo=_repo, epic=f"app:{_repo}", kind="perf", points=5, base="feature/performance",
          title=f"{APP_TITLE[_repo]} create, read and search through the objects API are fast",
          as_=f"a user of {APP_TITLE[_repo]}", want="creating, reading and searching objects of this app to be fast at 1 and 10 users",
          so="the app feels instant even under load",
          scen=[("Operations are fast", "the app's own register and schema on the reference stack", "list, search, read and create run at 1 and 10 users", "each is within the speed budget, measured warm, median of 5")],
          tasks=["Measure on the reference stack", "Fix app-side causes (not the shared OpenRegister paths)", "PR into feature/performance"])

# --- private lanes (stories in ConductionNL/hydra): their definitions live outside this public branch,
# in the module named by $STORIES_PRIVATE_MAP (default ~/.cache/stories-migrate/stories_map_private.py).
import importlib.util as _ilu
import os as _os

_pm = _os.environ.get("STORIES_PRIVATE_MAP", _os.path.expanduser("~/.cache/stories-migrate/stories_map_private.py"))
EXTRA_DENY = ""
if _os.path.exists(_pm):
    _spec = _ilu.spec_from_file_location("stories_map_private", _pm)
    _mod = _ilu.module_from_spec(_spec)
    _spec.loader.exec_module(_mod)
    _mod.register(story, S, APP_TITLE)
    THEME_EPICS.update(getattr(_mod, "THEME_EPICS", {}))
    EXTRA_DENY = getattr(_mod, "EXTRA_DENY", "")

for _l in ["perf-own-dossiq-case-page-1223", "perf-own-dossiq-dashboard-1223", "perf-own-portaliq-portals-1223",
           "perf-own-or-search-grants-1223", "perf-own-ncvue-registry-1223"]:
    absorb(_l, "perf-item", "the lane owns one PERF-HANDOFF.md item, which is now its own story")
