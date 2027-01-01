import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A MOUNT-MODE LEAF ON THE OBJECT PAGE, THROUGH THE BROWSER.
 *
 * leaf-mount-render (openspec/specs/leaf-mount-render/spec.md): a render-surface
 * leaf that declares `renderMode: 'mount'` is handed a bare host-owned element
 * and renders its own framework into it. OpenRegister's object page shows every
 * leaf on `window.OCA.OpenRegister.integrations` as a tab of its Integrations
 * tab (CnIntegrationWidget, surface `detail-page`), the same CnLeafMountHost
 * hand-off CnObjectSidebar uses; OpenRegister's own object route opens no
 * CnObjectSidebar, so this page is where a reader meets a mount leaf here.
 *
 * The suite registers its own leaves on that registry in the page, the way a
 * leaf app's script does, then drives the integration tabs of a real object:
 *
 *   - a leaf built on Vue 2 (the host runs Vue 3) mounts its own Vue 2 app and
 *     shows the object it was handed;
 *   - switching to another tab calls the leaf's unmount while its element is
 *     still in the page, and the leaf's content is gone;
 *   - a leaf whose mount throws shows an inline error in its own tab, and a
 *     second mount leaf and the built-in tabs keep working;
 *   - a built-in leaf (Notes) still renders as a component, not via a mount host.
 *
 * Vue 2 is fetched once from the npm registry (the same host `npm ci` uses) and
 * evaluated in the page; nothing of it is committed.
 *
 * HERMETIC: it creates its own register, schema and two objects, and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as os from 'os'
import * as path from 'path'
import { gunzipSync } from 'zlib'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const VUE2_TGZ = 'https://registry.npmjs.org/vue/-/vue-2.7.16.tgz'
const VUE2_FILE = 'package/dist/vue.runtime.min.js'

let api: APIRequestContext
let registerId: string
let schemaId: string
const objects: string[] = []
let vue2Source = ''

/** One file out of a gzipped tar (ustar), by its path inside the archive. */
function untar(tgz: Buffer, wanted: string): string {
	const tar = gunzipSync(tgz)
	let offset = 0
	while (offset + 512 <= tar.length) {
		const name = tar
			.subarray(offset, offset + 100)
			.toString('utf8')
			.replace(/\0.*$/s, '')
		if (name === '') {
			break
		}
		const size = parseInt(
			tar
				.subarray(offset + 124, offset + 136)
				.toString('utf8')
				.replace(/\0.*$/s, '')
				.trim() || '0',
			8,
		)
		if (name === wanted) {
			return tar.subarray(offset + 512, offset + 512 + size).toString('utf8')
		}
		offset += 512 + Math.ceil(size / 512) * 512
	}
	throw new Error(`${wanted} is not in the archive`)
}

/** The Vue 2 runtime build, downloaded once per machine. */
async function loadVue2(): Promise<string> {
	const cache = path.join(os.tmpdir(), 'or-e2e-vue-2.7.16.runtime.min.js')
	if (fs.existsSync(cache)) {
		return fs.readFileSync(cache, 'utf8')
	}
	const proxy = process.env.HTTPS_PROXY ?? process.env.https_proxy
	const registry = await pwRequest.newContext(
		proxy ? { proxy: { server: proxy } } : {},
	)
	const res = await registry.get(VUE2_TGZ)
	expect(res.ok(), `downloading ${VUE2_TGZ}`).toBe(true)
	const source = untar(Buffer.from(await res.body()), VUE2_FILE)
	await registry.dispose()
	fs.writeFileSync(cache, source)
	return source
}

/**
 * Register the suite's mount-mode leaves on the page's integration registry.
 *
 * `probe-vue2` mounts a Vue 2 app showing the context it was handed;
 * `probe-throws` throws in mount; `probe-plain` renders with the DOM API.
 * Every mount and unmount is recorded on `window.__leafCalls`, with whether
 * the element was still in the document at that moment.
 */
async function registerLeaves(page: Page): Promise<void> {
	await page.waitForFunction(
		() =>
			typeof (window as any).OCA?.OpenRegister?.integrations?.register
			=== 'function',
		null,
		{ timeout: 30_000 },
	)
	await page.evaluate(vue2Source)
	await page.evaluate((run) => {
		const w = window as any
		const Vue2 = w.Vue
		delete w.Vue
		w.__leafCalls = []
		const apps = new WeakMap()
		const record = (leaf: string, phase: string, el: Element, props?: any) =>
			w.__leafCalls.push({
				leaf,
				phase,
				connected: el.isConnected,
				objectId: props?.integrationContext?.objectId ?? null,
				register: props?.integrationContext?.register ?? null,
				schema: props?.integrationContext?.schema ?? null,
				surface: props?.surface ?? null,
			})
		const registry = w.OCA.OpenRegister.integrations
		registry.register({
			id: `probe-vue2-${run}`,
			label: 'Vue 2 probe',
			icon: 'Puzzle',
			group: 'data',
			renderMode: 'mount',
			mount(el: Element, props: any) {
				record('vue2', 'mount', el, props)
				const root = document.createElement('div')
				el.appendChild(root)
				const app = new Vue2({
					data: { objectId: props.integrationContext.objectId, clicks: 0 },
					render(h: any) {
						return h('div', { attrs: { 'data-testid': 'probe-vue2' } }, [
							h('p', `Rendered by Vue ${Vue2.version}`),
							h('p', `Object ${this.objectId}`),
							h(
								'button',
								{
									on: {
										click: () => {
											this.clicks++
										},
									},
								},
								`Clicked ${this.clicks} times`,
							),
						])
					},
				}).$mount(root)
				apps.set(el, app)
			},
			unmount(el: Element) {
				record('vue2', 'unmount', el)
				const app = apps.get(el)
				apps.delete(el)
				if (app) {
					app.$destroy()
					app.$el.remove()
				}
			},
		})
		registry.register({
			id: `probe-throws-${run}`,
			label: 'Broken probe',
			icon: 'Puzzle',
			group: 'data',
			renderMode: 'mount',
			mount(el: Element, props: any) {
				record('throws', 'mount', el, props)
				throw new Error('probe leaf failed on purpose')
			},
			unmount(el: Element) {
				record('throws', 'unmount', el)
			},
		})
		registry.register({
			id: `probe-plain-${run}`,
			label: 'Plain probe',
			icon: 'Puzzle',
			group: 'data',
			renderMode: 'mount',
			mount(el: Element, props: any) {
				record('plain', 'mount', el, props)
				const p = document.createElement('p')
				p.dataset.testid = 'probe-plain'
				p.textContent = `Plain leaf for ${props.integrationContext.objectId}`
				el.appendChild(p)
			},
			unmount(el: Element) {
				record('plain', 'unmount', el)
				el.replaceChildren()
			},
		})
	}, RUN)
}

/** The calls the probe leaves recorded. */
async function calls(page: Page): Promise<Array<Record<string, any>>> {
	return page.evaluate(() => (window as any).__leafCalls)
}

/**
 * Open the object page of one test object and its Integrations tab, after
 * registering the probe leaves; answers the integration surface.
 */
async function openObject(page: Page, objectId: string): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(page.getByRole('heading', { name: objectId })).toBeVisible({
		timeout: 30_000,
	})
	await registerLeaves(page)
	await page.getByRole('tab', { name: 'Integrations', exact: true }).click()
	const surface = page.locator(
		'.cn-integration-widget[data-surface="detail-page"]',
	)
	await expect(surface).toBeVisible()
	return surface
}

/** Click an integration tab by its label. */
async function openTab(surface: Locator, label: string): Promise<void> {
	const tab = surface.getByRole('tab', { name: label, exact: true })
	await tab.click()
	await expect(tab).toHaveAttribute('aria-selected', 'true')
}

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('mount-mode leaves on the object page', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
		bypassCSP: true,
	})

	test.beforeAll(async () => {
		vue2Source = await loadVue2()
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Mount leaf ${RUN}`,
				slug: `mountleaf${RUN}`,
				properties: { naam: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Mount leaf ${RUN}`,
				slug: `mountleaf${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)
		for (const naam of ['eerste', 'tweede']) {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: { naam },
			})
			expect(res.status(), await res.text()).toBe(201)
			objects.push((await res.json())['@self'].id)
		}
	})

	test.afterAll(async () => {
		if (registerId !== undefined) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== undefined) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	/**
	 * @e2e leaf-mount-render::a-mount-mode-tab-renders-its-own-framework
	 * @e2e leaf-mount-render::a-vue-major-mismatch-no-longer-blanks-the-surface
	 */
	test('a Vue 2 leaf mounts its own app on the Vue 3 object page and shows the object it was handed', async ({
		page,
	}) => {
		const surface = await openObject(page, objects[0])

		await openTab(surface, 'Vue 2 probe')
		const leaf = surface.getByTestId('probe-vue2')
		await expect(leaf).toBeVisible()
		await expect(leaf).toContainText('Rendered by Vue 2.7.16')
		await expect(leaf).toContainText(`Object ${objects[0]}`)

		// The leaf sits in the bare host-owned container, not in a host component.
		await expect(
			surface
				.getByTestId('cn-leaf-mount-host')
				.filter({ has: page.getByTestId('probe-vue2') }),
		).toHaveCount(1)

		// Its own Vue 2 instance is live: it reacts to a click.
		await leaf.getByRole('button', { name: 'Clicked 0 times' }).click()
		await expect(
			leaf.getByRole('button', { name: 'Clicked 1 times' }),
		).toBeVisible()

		const mounts = (await calls(page)).filter(
			(c) => c.leaf === 'vue2' && c.phase === 'mount',
		)
		expect(mounts).toHaveLength(1)
		expect(mounts[0]).toMatchObject({
			objectId: objects[0],
			register: registerId,
			schema: schemaId,
			surface: 'detail-page',
			connected: true,
		})
	})

	/**
	 * @e2e leaf-mount-render::hiding-the-surface-unmounts-the-leaf
	 */
	test('switching to another tab unmounts the leaf while its element is still in the page', async ({
		page,
	}) => {
		const surface = await openObject(page, objects[0])

		await openTab(surface, 'Vue 2 probe')
		await expect(surface.getByTestId('probe-vue2')).toBeVisible()

		await openTab(surface, 'Plain probe')
		await expect(surface.getByTestId('probe-plain')).toHaveText(
			`Plain leaf for ${objects[0]}`,
		)

		const vue2 = (await calls(page)).filter((c) => c.leaf === 'vue2')
		expect(vue2.map((c) => c.phase)).toEqual(['mount', 'unmount'])
		expect(vue2[1].connected).toBe(true)
		await expect(surface.getByTestId('probe-vue2')).toHaveCount(0)
	})

	/**
	 * @e2e leaf-mount-render::a-throwing-mount-does-not-break-the-page
	 */
	test('a leaf whose mount throws shows an inline error in its own tab, and the next leaf renders', async ({
		page,
	}) => {
		const errors: string[] = []
		page.on('pageerror', (err) => errors.push(err.message))
		const surface = await openObject(page, objects[0])

		await openTab(surface, 'Broken probe')
		const broken = surface.getByTestId('cn-leaf-mount-host-error')
		await expect(broken).toBeVisible()
		await expect(broken).toHaveText('This section could not be loaded.')

		// The page is still there and the next mount leaf renders normally.
		await openTab(surface, 'Plain probe')
		await expect(surface.getByTestId('probe-plain')).toHaveText(
			`Plain leaf for ${objects[0]}`,
		)
		await openTab(surface, 'Vue 2 probe')
		await expect(surface.getByTestId('probe-vue2')).toContainText(
			`Object ${objects[0]}`,
		)
		await expect(
			page.getByText('This section could not be loaded.'),
		).toHaveCount(0)

		// The throw was caught by the host, not left to the page.
		expect(
			errors.filter((e) => e.includes('probe leaf failed on purpose')),
		).toEqual([])
	})

	/**
	 * @e2e leaf-mount-render::a-built-in-leaf-still-renders-as-a-component
	 */
	test('a built-in leaf without a render mode still renders as a component next to the mount leaves', async ({
		page,
	}) => {
		const surface = await openObject(page, objects[1])

		const builtin = await page.evaluate(() => {
			const notes = (window as any).OCA.OpenRegister.integrations.get('notes')
			return {
				renderMode: notes?.renderMode,
				hasTab: Boolean(notes?.tab),
				hasMount: typeof notes?.mount === 'function',
			}
		})
		expect(builtin).toEqual({
			renderMode: 'component',
			hasTab: true,
			hasMount: false,
		})

		await openTab(surface, 'Notes')
		const panel = surface.locator('[role="tabpanel"]:visible')
		await expect(panel.getByRole('textbox')).toBeVisible()
		await expect(panel.getByTestId('cn-leaf-mount-host')).toHaveCount(0)

		// The mount leaf next to it still mounts for this object.
		await openTab(surface, 'Plain probe')
		await expect(surface.getByTestId('probe-plain')).toHaveText(
			`Plain leaf for ${objects[1]}`,
		)
	})

	/**
	 * @e2e leaf-mount-render::a-leaf-registers-a-mount-pair
	 * @e2e leaf-mount-render::a-half-mount-pair-is-rejected
	 */
	test('a complete mount pair becomes a tab; a leaf with only a mount is refused and the other tabs stay', async ({
		page,
	}) => {
		const surface = await openObject(page, objects[0])
		await expect(
			surface.getByRole('tab', { name: 'Plain probe', exact: true }),
		).toBeVisible()
		const before = await surface.getByRole('tab').allInnerTexts()

		const result = await page.evaluate((run) => {
			const registry = (window as any).OCA.OpenRegister.integrations
			let thrown = ''
			let returned: unknown
			try {
				returned = registry.register({
					id: `probe-half-${run}`,
					label: 'Half probe',
					icon: 'Puzzle',
					group: 'data',
					renderMode: 'mount',
					mount(el: Element) {
						el.textContent = 'should never show'
					},
				})
			} catch (e) {
				thrown = String((e as Error).message)
			}
			return {
				thrown,
				returned: returned ?? null,
				registered: registry.has(`probe-half-${run}`),
				plain: registry.has(`probe-plain-${run}`),
			}
		}, RUN)

		// Refused (a warning in a production build, a throw in a dev build), never registered.
		expect(result.registered).toBe(false)
		expect(result.returned).toBeNull()
		expect(result.plain).toBe(true)
		await expect(
			surface.getByRole('tab', { name: 'Half probe', exact: true }),
		).toHaveCount(0)
		expect(await surface.getByRole('tab').allInnerTexts()).toEqual(before)

		// The registry still works for the complete leaf next to it.
		await openTab(surface, 'Plain probe')
		await expect(surface.getByTestId('probe-plain')).toHaveText(
			`Plain leaf for ${objects[0]}`,
		)
		await expect(page.getByText('should never show')).toHaveCount(0)
	})

	/**
	 * @e2e leaf-mount-render::switching-objects-re-mounts-the-leaf
	 */
	test('moving to another object with the leaf open unmounts it for the old object and mounts it for the new one', async ({
		page,
	}) => {
		const surface = await openObject(page, objects[0])
		await openTab(surface, 'Vue 2 probe')
		await expect(surface.getByTestId('probe-vue2')).toContainText(
			`Object ${objects[0]}`,
		)

		// Pick the other object in the list next to the page.
		await page.getByText(objects[1].slice(0, 12)).first().click()
		await expect(page.getByRole('heading', { name: objects[1] })).toBeVisible({
			timeout: 30_000,
		})
		const leaf = page.getByTestId('probe-vue2')
		await expect(leaf).toContainText(`Object ${objects[1]}`)
		await expect(leaf).toHaveCount(1)

		const vue2 = (await calls(page)).filter((c) => c.leaf === 'vue2')
		expect(vue2.map((c) => [c.phase, c.objectId])).toEqual([
			['mount', objects[0]],
			['unmount', null],
			['mount', objects[1]],
		])
		expect(vue2[1].connected).toBe(true)
	})
})
