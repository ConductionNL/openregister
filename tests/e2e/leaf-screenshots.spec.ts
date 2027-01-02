/**
 * Per-leaf screenshot harness.
 *
 * Logs in to the OR dev container, navigates to the object detail page
 * (/objects/:register/:schema/:id), then
 * walks every advertised provider tab and writes one PNG per leaf
 * under docs/static/screenshots/integrations/{id}.png.
 *
 * The standalone integrations page this used to drive is gone; the detail
 * page's object sidebar renders one tab per registry provider.
 *
 * Run:
 *   NEXTCLOUD_URL=http://localhost:8080 npx playwright test \
 *     tests/e2e/leaf-screenshots.spec.ts --project=chromium
 */
import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
// The route is COMPOSED from the component binding (tests/e2e/_page-routes.ts)
// rather than repeated as a template string here. The spec already drove this
// page; what it could not say in executable code was WHICH page host it drove.
// Importing the builder makes that binding load-bearing: change the manifest
// route and this line changes with it.
import { ObjectDetail } from './_page-routes.ts'

const REGISTER = '21'
const SCHEMA = '166'
const OBJECT_ID = '25706ca9-c989-4d6b-9f7b-98cf1cc70639'

const SCREENSHOT_DIR = path.resolve(
	__dirname,
	'../../docs/static/screenshots/integrations',
)

test.describe('Per-leaf screenshot harness', () => {
	test.setTimeout(300_000)

	test('captures one PNG per advertised provider tab', async ({
		page,
		baseURL,
	}) => {
		fs.mkdirSync(SCREENSHOT_DIR, { recursive: true })

		// 1. The chromium project's extraHTTPHeaders sends Basic auth on
		//    every request, so we can navigate directly to the SPA without
		//    going through the login form. NC accepts Basic auth and
		//    sets the session cookie on the first authenticated page hit.
		await page.goto(
			// Path form: the router runs in history mode (createWebHistory in
			// src/main.js), so the detail route follows the app base directly.
			`${baseURL}/index.php/apps/openregister${ObjectDetail(
				REGISTER,
				SCHEMA,
				OBJECT_ID,
			)}`,
			// `networkidle` never settles on Nextcloud — its long-poll and
			// notification channels keep at least one request in flight for
			// the life of the page, so waiting for idle waits for the
			// timeout (ADR-074 rule 4). The real readiness signal is step 3
			// below, which waits for the registry's own contents.
			{ waitUntil: 'domcontentloaded' },
		)

		// 3. Wait until the in-page registry has flushed all provider
		//    descriptors and the tab strip rendered.
		await page.waitForFunction(
			() => {
				const list = (
					window as {
						OCA?: {
							OpenRegister?: {
								integrations?: { list?: () => Array<{ id: string }> }
							}
						}
					}
				).OCA?.OpenRegister?.integrations?.list?.()
				return Array.isArray(list) && list.length >= 18
			},
			{ timeout: 30_000 },
		)

		// 4. Collect the rendered tab ids/labels from the registry.
		const providers = await page.evaluate(() => {
			const list = (
				window as {
					OCA?: {
						OpenRegister?: {
							integrations?: {
								list?: () => Array<{
									id: string
									label?: string
									group?: string
								}>
							}
						}
					}
				}
			).OCA?.OpenRegister?.integrations?.list?.()
			return Array.isArray(list)
				? list.map((p) => ({ id: p.id, label: p.label, group: p.group }))
				: []
		})

		expect(
			providers.length,
			'registry should advertise ≥18 providers',
		).toBeGreaterThanOrEqual(18)

		// 4b. The leaf tabs live in the detail page's object sidebar
		//     (`cn-object-sidebar`), which starts closed.
		const openSidebar = page.getByRole('button', { name: 'Open sidebar' })
		await expect(openSidebar).toBeVisible({ timeout: 15_000 })
		await openSidebar.click()

		// 5. Take an overview screenshot of the integrations strip first.
		await page.screenshot({
			path: path.join(SCREENSHOT_DIR, '_overview.png'),
			fullPage: false,
		})

		// 6. Walk every provider, click its tab, wait for the inner
		//    CnIntegrationTab to finish loading, then screenshot.
		for (const provider of providers) {
			// The object sidebar gives every provider tab a stable data-testid.
			const tab = page
				.getByTestId('cn-object-sidebar')
				.locator(`[data-testid="cn-object-sidebar-tab-${provider.id}"]`)
				.first()
			if ((await tab.count()) === 0) {
				console.warn(`[leaf-screenshots] tab not found for ${provider.id}`)
				continue
			}
			await tab.click({ trial: false })
			// Give the inner CnIntegrationTab time to fetch + paint.
			await page.waitForTimeout(800)
			await page.screenshot({
				path: path.join(SCREENSHOT_DIR, `${provider.id}.png`),
				fullPage: false,
			})
		}

		// 7. Sanity-check at least one screenshot per leaf landed.
		const written = fs
			.readdirSync(SCREENSHOT_DIR)
			.filter((f) => f.endsWith('.png'))
		expect(
			written.length,
			'expected at least one PNG per leaf',
		).toBeGreaterThanOrEqual(providers.length)
	})
})
