# design-wcag-boards-r1: every Conduction board passes WCAG, then gets a dark twin

Repo: ConductionNL/design-system (boards under screens-src/conduction/, built into preview/screens/). Branch feature/conduction-wcag-r1 from main; one PR per board family (Pt*, Lp*, CnKq*, CnSetup*, Landing/Hero/Shell/Components/AppMenu). Base main (main refuses design/* heads; use feature/*).

## Why
Ruben (16 Dec 2026): every screen, normal and dark, must pass WCAG before it is built. A coordinator run on 16 Dec 14:20Z found 56 of 117 conduction boards failing axe. The classic NC app boards (Cl*, Ta*, Nt*, Ml*, Tl*, Dk*, Ct*) are being redrawn by a separate design agent on the real DOM: SKIP THEM. Talk (Tk*) and Files (Fl*) are clean.

## The check (copy to the repo's scripts/ as boards-wcag.mjs, needs playwright + @axe-core/playwright; serve preview/ with `python3 -m http.server 8765` from preview/)
```js
import { chromium } from 'playwright'
import AxeBuilder from '@axe-core/playwright'
const prefix = process.argv[2] || 'conduction-'
const base = 'http://localhost:8765/screens/boards/'
const idx = await (await fetch('http://localhost:8765/screens/screens.json')).json()
const ids = Object.keys(idx.boards).filter((k) => k.startsWith(prefix))
const b = await chromium.launch()
for (const id of ids) {
	const w = idx.boards[id].w || 1440, h = idx.boards[id].h || 1000
	const c = await b.newContext({ viewport: { width: w, height: Math.min(h, 2000) } })
	const p = await c.newPage()
	await p.goto(base + id + '.html'); await p.waitForTimeout(2000)
	const r = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
	const small = await p.evaluate(() => [...document.querySelectorAll('button, a, [role=button], input, [role=tab]')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && (r.width < 24 || r.height < 24) }).length)
	console.log(`${id}: ${r.violations.map((x) => `${x.id}(${x.nodes.length})`).join(' ') || 'axe clean'}; targets<24px: ${small}`)
	await c.close()
}
await b.close()
```
Committing the script as `npm run check:wcag` is part of the job, so the gate lives in the repo.

## Task
1. Make every non-classic conduction board read `axe clean`. Fix shared parts first: label-content-name-mismatch on Pt*/Lp*Phone/CnKq* is almost certainly one shared header/nav part (the Talk round fixed the workplace header the same way: an accessible name must CONTAIN the visible text). Then per board: color-contrast (change the token use, keep the look), nested-interactive, aria-allowed-attr / aria-conditional-attr (real roles), definition-list (dt/dd only), aria-required-children.
2. Targets under 24x24: make them 24 px, EXCEPT links inline in a sentence (WCAG 2.5.8 exempts those). Footers (SiteFooter 22, Landing 26) are link lists, not sentences: give them 24 px line boxes.
3. Every interactive kind gets a visible focus state on at least one board per family.
4. Then dark twins: every workplace/portal board without a <Board>Dark gets one, built from the existing dark tokens, and it must pass the same check.
5. PR body: the check output per board before and after, light and dark. Green locally (repo build + check) before the PR; non-draft when done.

## Failing boards at 16 Dec 14:20Z (excluding classic apps)
conduction-Components: color-contrast(1); targets<24px: 4
conduction-AppMenu: aria-required-children(1); targets<24px: 0
conduction-Shell: color-contrast(1); targets<24px: 0
conduction-Hero: nested-interactive(1); targets<24px: 1
conduction-Landing: nested-interactive(1); targets<24px: 26
conduction-PtHeader: label-content-name-mismatch(2); targets<24px: 1
conduction-PtHome: label-content-name-mismatch(2); targets<24px: 13
conduction-PtHomeMkb: label-content-name-mismatch(2); targets<24px: 16
conduction-PtTickets: color-contrast(1) label-content-name-mismatch(2); targets<24px: 7
conduction-PtTicket: label-content-name-mismatch(2); targets<24px: 8
conduction-PtDocuments: label-content-name-mismatch(2); targets<24px: 15
conduction-PtMessages: color-contrast(2) label-content-name-mismatch(2); targets<24px: 6
conduction-PtEnvironment: label-content-name-mismatch(2); targets<24px: 13
conduction-PtTeam: label-content-name-mismatch(2); targets<24px: 13
conduction-PtRequest: label-content-name-mismatch(2); targets<24px: 6
conduction-LpEnvironments: aria-allowed-attr(3); targets<24px: 9
conduction-LpEnvironmentsPhone: aria-allowed-attr(3) label-content-name-mismatch(2); targets<24px: 2
conduction-LpCommercialPhone: label-content-name-mismatch(2); targets<24px: 7
conduction-LpStrategyPhone: label-content-name-mismatch(2); targets<24px: 3
conduction-LpQualityPhone: label-content-name-mismatch(2); targets<24px: 5
conduction-NotificationsPhone: label-content-name-mismatch(2); targets<24px: 1
conduction-CnKqHandovers: color-contrast(4); targets<24px: 7
conduction-PtCredentials: label-content-name-mismatch(2); targets<24px: 7
conduction-PtCredentialReveal: definition-list(1) label-content-name-mismatch(2); targets<24px: 10
conduction-PtCredentialDone: label-content-name-mismatch(2); targets<24px: 8
conduction-PtCredentialRotate: label-content-name-mismatch(2); targets<24px: 9
conduction-CnKqShareMail: color-contrast(1); targets<24px: 2
conduction-CnKqLinkOpen: label-content-name-mismatch(1); targets<24px: 4
conduction-CnKqLinkPassphraseWrong: label-content-name-mismatch(1); targets<24px: 4
conduction-CnKqLinkReveal: definition-list(1) label-content-name-mismatch(1); targets<24px: 4
conduction-CnKqLinkDone: label-content-name-mismatch(1); targets<24px: 4
conduction-CnKqLinkExpired: label-content-name-mismatch(1); targets<24px: 4
conduction-CnKqLinkOpenPhone: label-content-name-mismatch(1); targets<24px: 4
conduction-CnKqLinkRevealPhone: definition-list(1) label-content-name-mismatch(1); targets<24px: 4
conduction-CnSetupExamples: aria-conditional-attr(4); targets<24px: 5
conduction-CnSetupExamplesPhone: aria-conditional-attr(4); targets<24px: 5
conduction-CnSetupResult: definition-list(1); targets<24px: 1

Boards that pass axe but have small targets (check):
conduction-SignIn: axe clean; targets<24px: 5
conduction-Dialog: axe clean; targets<24px: 1
conduction-SiteHeader: axe clean; targets<24px: 1
conduction-SiteFooter: axe clean; targets<24px: 22
conduction-PtFooter: axe clean; targets<24px: 5
conduction-PtSignIn: axe clean; targets<24px: 2
conduction-LpToday: axe clean; targets<24px: 5
conduction-PqCustomer: axe clean; targets<24px: 7
conduction-FirstRun: axe clean; targets<24px: 1
conduction-LpCommercial: axe clean; targets<24px: 12
conduction-LpStrategy: axe clean; targets<24px: 8
conduction-LpQuality: axe clean; targets<24px: 11
conduction-Notifications: axe clean; targets<24px: 1
conduction-NotificationsOpen: axe clean; targets<24px: 1
conduction-CnKqHandover: axe clean; targets<24px: 1
conduction-CnKqRotationRequest: axe clean; targets<24px: 2
conduction-CnKqShareCreate: axe clean; targets<24px: 1
conduction-CnKqShareSent: axe clean; targets<24px: 1
conduction-CnSetupRerun: axe clean; targets<24px: 5
conduction-CnSetupRestart: axe clean; targets<24px: 2
conduction-CtContact: axe clean; targets<24px: 2
conduction-CtImport: axe clean; targets<24px: 2
conduction-CtContactDark: axe clean; targets<24px: 2

Hand back: one line to COORDINATOR-QUEUE.md per PR: `READY design-system#N <sha8> <family>: N boards axe clean light+dark`. Do not merge yourself.
