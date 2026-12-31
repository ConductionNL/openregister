/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Files sidebar entry: the four tabs it registers and their lifecycle.
 *
 * @spec exclude Unit test of the client-side Files sidebar entry point.
 */

import { isReactive } from 'vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: jest.fn(),
}))
jest.mock('./components/files-sidebar/RegisterObjectsTab.vue', () => ({
	name: 'RegisterObjectsTab',
	props: ['fileId'],
	template: '<p class="objects">{{ fileId }}</p>',
}))
jest.mock('./components/files-sidebar/ExtractionTab.vue', () => ({
	name: 'ExtractionTab',
	props: ['fileId'],
	template: '<p class="extraction">{{ fileId }}</p>',
}))
const mockRegisterAttach = jest.fn()
jest.mock('./files/attachAction.js', () => ({
	registerAttachAction: () => mockRegisterAttach(),
}))
jest.mock('./components/files-sidebar/MailMessageTab.vue', () => ({
	name: 'MailMessageTab',
	props: ['fileId'],
	template: '<div class="message">{{ fileId }}</div>',
}))
jest.mock('./components/files-sidebar/MailThreadTab.vue', () => ({
	name: 'MailThreadTab',
	props: ['fileId'],
	template: '<p class="thread">{{ fileId }}</p>',
}))
const mockSidebarTabs = []
jest.mock(
	'@nextcloud/files',
	() => ({
		registerSidebarTab: (tab) => mockSidebarTabs.push(tab),
	}),
	{ virtual: true },
)
const mockEnsure = jest.fn()
jest.mock('./integrations/bootstrap.js', () => ({
	ensureIntegrationRegistry: () => mockEnsure(),
}))
const mockRegister = jest.fn()
jest.mock('./services/libraryTranslations.js', () => ({
	registerLibraryTranslations: () => mockRegister(),
}))

/**
 * Let the lazily loaded tab components resolve and render.
 *
 * @return {Promise<void>}
 */
async function settle() {
	for (let i = 0; i < 10; i++) {
		await Promise.resolve()
	}
	await new Promise((resolve) => setTimeout(resolve, 0))
}

let tabs

/**
 * Load the entry afresh and fire DOMContentLoaded.
 *
 * @return {void}
 */
function load() {
	jest.isolateModules(() => {
		require('./files-sidebar.js')
	})
	document.dispatchEvent(new Event('DOMContentLoaded'))
}

beforeEach(() => {
	jest.clearAllMocks()
	tabs = []
	mockSidebarTabs.length = 0
	global.OCA = {
		Files: {
			Sidebar: {
				Tab: function Tab(options) {
					Object.assign(this, options)
				},
				registerTab: (tab) => tabs.push(tab),
			},
		},
	}
})
afterEach(() => {
	delete global.OCA
})

describe('files-sidebar entry', () => {
	it('registers the four tabs and loads none of their code until one renders', async () => {
		load()
		await settle()
		expect(mockRegister).not.toHaveBeenCalled()
		expect(mockEnsure).not.toHaveBeenCalled()
		expect(mockRegisterAttach).toHaveBeenCalledTimes(1)
		expect(tabs.map((t) => [t.id, t.name])).toEqual([
			['openregister-objects', 'Register objects'],
			['openregister-extraction', 'Extraction'],
			['openregister-conversation', 'Conversation'],
			['openregister-message', 'Message'],
		])
		for (const tab of tabs) {
			expect(tab.icon).toMatch(/^<svg /)
			expect(tab.enabled({ id: 1, name: 'reply.eml' })).toBe(true)
			expect(tab.enabled(null)).toBe(false)
		}
	})

	it('registers translations and the integration registry once, when the first tab renders', async () => {
		load()
		tabs[0].mount(document.createElement('div'), { id: 1 })
		tabs[1].mount(document.createElement('div'), { id: 1 })
		await settle()
		expect(mockRegister).toHaveBeenCalledTimes(1)
		expect(mockEnsure).toHaveBeenCalledTimes(1)
	})

	it('offers the conversation tab for mail files only', () => {
		load()
		const [objects, extraction, conversation] = tabs
		expect(objects.enabled({ id: 1, name: 'report.pdf' })).toBe(true)
		expect(extraction.enabled({ id: 1, name: 'report.pdf' })).toBe(true)
		expect(conversation.enabled({ id: 1, name: 'report.pdf' })).toBe(false)
		expect(conversation.enabled({ id: 1, name: 'Answer.EML' })).toBe(true)
		expect(conversation.enabled({ id: 1 })).toBe(false)
		expect(tabs[3].enabled({ id: 1, name: 'report.pdf' })).toBe(false)
		expect(tabs[3].enabled({ id: 1, name: 'Answer.EML' })).toBe(true)
	})

	it('registers no legacy tab where OCA.Files.Sidebar is missing', () => {
		delete global.OCA.Files
		load()
		expect(tabs).toEqual([])
	})

	it.each([
		[0, 'objects', '_registerObjectsApp', '_registerObjectsProps'],
		[1, 'extraction', '_extractionApp', '_extractionProps'],
		[2, 'thread', '_mailThreadApp', '_mailThreadProps'],
		[3, 'message', '_mailMessageApp', '_mailMessageProps'],
	])(
		'tab %i mounts, follows the file and unmounts',
		async (index, cls, appKey, propsKey) => {
			load()
			const tab = tabs[index]
			const el = document.createElement('div')

			tab.mount(el, { id: 5 })
			await settle()
			expect(el.querySelector(`.${cls}`).textContent).toBe('5')
			expect(isReactive(el[propsKey])).toBe(true)
			const first = el[appKey]
			expect(first.config.globalProperties.t).toBeUndefined()
			// A variable, not a literal: the l10n gate extracts literal t() keys from src/.
			const untranslated = 'x'
			expect(first._instance.proxy.t('openregister', untranslated)).toBe('x')

			await tab.update(el, { id: 6 })
			expect(el[propsKey].fileId).toBe(6)

			const unmount = jest.spyOn(first, 'unmount')
			tab.mount(el, { id: 7 })
			await settle()
			expect(unmount).toHaveBeenCalledTimes(1)
			expect(el.querySelectorAll(`.${cls}`)).toHaveLength(1)

			tab.destroy(el)
			expect(el[appKey]).toBeNull()
			expect(el[propsKey]).toBeNull()
			expect(el.innerHTML).toBe('')

			// Updating or destroying a tab that is not mounted does nothing.
			await tab.update(el, { id: 8 })
			tab.destroy(el)
			expect(el[propsKey]).toBeNull()
		},
	)

	it('destroying a tab before its code arrives leaves nothing mounted', async () => {
		load()
		const el = document.createElement('div')
		tabs[0].mount(el, { id: 5 })
		tabs[0].destroy(el)
		await settle()
		expect(el._registerObjectsApp).toBeNull()
		expect(el.innerHTML).toBe('')
	})

	it("a file selected before the tab's code arrives is the one it renders", async () => {
		load()
		const el = document.createElement('div')
		tabs[1].mount(el, { id: 5 })
		await tabs[1].update(el, { id: 9 })
		await settle()
		expect(el.querySelector('.extraction').textContent).toBe('9')
		tabs[1].destroy(el)
	})

	it("a second mount before the first one's code arrives renders once, for the second file", async () => {
		load()
		const el = document.createElement('div')
		tabs[2].mount(el, { id: 5 })
		tabs[2].mount(el, { id: 6 })
		await settle()
		expect(el.querySelectorAll('.thread')).toHaveLength(1)
		expect(el.querySelector('.thread').textContent).toBe('6')
		tabs[2].destroy(el)
	})

	describe('Nextcloud 34, where the Files sidebar takes custom elements', () => {
		beforeEach(() => {
			delete global.OCA.Files
		})

		it('registers the four tabs as custom elements, in order', () => {
			load()
			expect(tabs).toEqual([])
			// Earlier tests' entries still listen for DOMContentLoaded: read this load's four.
			expect(
				mockSidebarTabs
					.slice(-4)
					.map((t) => [t.id, t.displayName, t.tagName, t.order]),
			).toEqual([
				[
					'openregister-objects',
					'Register objects',
					'openregister-objects-tab',
					70,
				],
				[
					'openregister-extraction',
					'Extraction',
					'openregister-extraction-tab',
					71,
				],
				[
					'openregister-conversation',
					'Conversation',
					'openregister-conversation-tab',
					72,
				],
				['openregister-message', 'Message', 'openregister-message-tab', 73],
			])
			for (const tab of mockSidebarTabs.slice(-4)) {
				expect(tab.iconSvgInline).toMatch(/^<svg /)
				expect(window.customElements.get(tab.tagName)).toBeDefined()
				expect(tab.enabled({})).toBe(false)
			}
		})

		it('offers the conversation tab for mail files only', () => {
			load()
			const [, extraction, conversation] = mockSidebarTabs.slice(-4)
			expect(
				conversation.enabled({
					node: { fileid: 1, basename: 'report.pdf' },
				}),
			).toBe(false)
			expect(
				conversation.enabled({
					node: { fileid: 1, basename: 'Answer.EML' },
				}),
			).toBe(true)
			expect(
				extraction.enabled({ node: { fileid: 1, basename: 'report.pdf' } }),
			).toBe(true)
		})

		it('the element renders the tab for the node it is given, follows a new node and unmounts when removed', async () => {
			load()
			const el = document.createElement('openregister-extraction-tab')
			el.node = { fileid: 5 }
			document.body.appendChild(el)
			await settle()
			expect(el.querySelector('.extraction').textContent).toBe('5')

			el.node = { fileid: 9 }
			await settle()
			expect(el.querySelector('.extraction').textContent).toBe('9')
			expect(el.querySelectorAll('.extraction')).toHaveLength(1)

			const unmount = jest.spyOn(el._extractionApp, 'unmount')
			el.remove()
			expect(unmount).toHaveBeenCalledTimes(1)
			expect(el._extractionApp).toBeNull()
		})

		it('an element without a node, or with a node while detached, mounts nothing', async () => {
			load()
			const el = document.createElement('openregister-message-tab')
			document.body.appendChild(el)
			el.node = { basename: 'no-id.eml' }
			await settle()
			expect(el._mailMessageProps).toBeUndefined()

			el.remove()
			el.node = { fileid: 4 }
			await settle()
			expect(el._mailMessageProps).toBeNull()
			expect(el.innerHTML).toBe('')
		})

		it("an element removed before the tab's code arrives mounts nothing", async () => {
			load()
			const el = document.createElement('openregister-objects-tab')
			document.body.appendChild(el)
			el.node = { fileid: 3 }
			el.remove()
			await settle()
			expect(el._registerObjectsApp).toBeNull()
			expect(el.innerHTML).toBe('')
		})
	})
})
