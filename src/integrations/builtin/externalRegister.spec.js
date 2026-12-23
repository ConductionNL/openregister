/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The external register integration: what it registers and when it does not.
 *
 * @spec exclude Unit test of the client-side external register integration.
 */

jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => `${app}:${text}` }))
jest.mock('./ExternalRegisterCard.vue', () => ({ name: 'ExternalRegisterCard' }))
const mockApps = []
jest.mock('vue', () => ({
	createApp: jest.fn((component, props) => {
		const app = { component, props, mount: jest.fn(), unmount: jest.fn() }
		mockApps.push(app)
		return app
	}),
}))
jest.mock('@conduction/nextcloud-vue/dist/esm/utils/lazyComponent.js', () => ({
	lazyComponent: (loader, name) => ({ name: `Lazy${name}`, loader }),
}))

let mod

beforeEach(() => {
	mockApps.length = 0
	jest.resetModules()
	mod = require('./externalRegister.js')
})

describe('registerExternalRegisterIntegration', () => {
	it('registers its own card on both surfaces at once, without loading the library', () => {
		const registry = { register: jest.fn(), has: jest.fn(() => false) }
		mod.registerExternalRegisterIntegration(registry)
		expect(registry.has).toHaveBeenCalledWith('external-register')
		const descriptor = registry.register.mock.calls[0][0]
		expect(descriptor).toEqual({
			id: 'external-register',
			label: 'openregister:External register',
			icon: 'DatabaseOutline',
			group: 'data',
			tab: expect.objectContaining({ name: 'LazyExternalRegisterCard' }),
			widget: expect.objectContaining({ name: 'LazyExternalRegisterCard' }),
			defaultSize: { w: 4, h: 3 },
			renderMode: 'mount',
			chrome: 'card',
			mount: mod.mountExternalRegisterCard,
			unmount: mod.unmountExternalRegisterCard,
		})
		expect(descriptor.widget).toBe(descriptor.tab)
	})

	it('loads the card on its first render, not with the every-page script', async () => {
		const descriptor = mod.externalRegisterDescriptor()
		const loaded = await descriptor.tab.loader()
		expect(loaded.default ?? loaded).toEqual(
			expect.objectContaining({ name: 'ExternalRegisterCard' }),
		)
	})

	it('loads its own card only when the card first renders', async () => {
		const descriptor = mod.externalRegisterDescriptor()
		expect(descriptor.tab).toBe(descriptor.widget)
		const loaded = await descriptor.tab.loader()
		expect(loaded.name ?? loaded.default?.name).toBe('ExternalRegisterCard')
	})

	it('prefers the library card when it ships one, as a component leaf', () => {
		const card = { name: 'CnExternalRegisterCard' }
		const descriptor = mod.externalRegisterDescriptor({
			CnExternalRegisterCard: card,
		})
		expect(descriptor.widget).toBe(card)
		expect(descriptor.tab).toBe(card)
		expect(descriptor.renderMode).toBeUndefined()
		expect(descriptor.mount).toBeUndefined()
	})

	it('mounts its own card as its own app on the host element, so another app can host it', async () => {
		const el = {}
		await mod.mountExternalRegisterCard(el, {
			register: 'external-registers',
			schema: 'bag-adres',
			keyValue: '0363200000218908',
			display: ['postcode'],
			objectId: 'order-1',
			surface: 'detail-page',
		})
		expect(mockApps).toHaveLength(1)
		expect(mockApps[0].component).toEqual(
			expect.objectContaining({ name: 'ExternalRegisterCard' }),
		)
		expect(mockApps[0].props).toEqual({
			register: 'external-registers',
			schema: 'bag-adres',
			keyValue: '0363200000218908',
			display: ['postcode'],
			chromeless: true,
		})
		expect(mockApps[0].mount).toHaveBeenCalledWith(el)

		mod.unmountExternalRegisterCard(el)
		expect(mockApps[0].unmount).toHaveBeenCalled()
		mod.unmountExternalRegisterCard(el)
		expect(mockApps[0].unmount).toHaveBeenCalledTimes(1)
	})

	it('drops a mount that is unmounted before the card has loaded', async () => {
		const el = {}
		const pending = mod.mountExternalRegisterCard(el, { schema: 'bag-adres' })
		mod.unmountExternalRegisterCard(el)
		await pending
		expect(mockApps).toHaveLength(0)
	})

	it('leaves the default register to the card when the host names none', () => {
		expect(
			mod.externalRegisterCardProps({ schema: 'woz-waarde', display: 'x' }),
		).toEqual({
			schema: 'woz-waarde',
			keyValue: '',
			display: [],
			chromeless: true,
		})
	})

	it('does nothing when already registered or without a registry', () => {
		const registry = { register: jest.fn(), has: jest.fn(() => true) }
		mod.registerExternalRegisterIntegration(registry)
		mod.registerExternalRegisterIntegration(null)
		mod.registerExternalRegisterIntegration({})
		expect(registry.register).not.toHaveBeenCalled()
	})

	it('drops an empty or non-string register and defaults every prop', () => {
		const defaults = { schema: '', keyValue: '', display: [], chromeless: true }
		expect(mod.externalRegisterCardProps()).toEqual(defaults)
		expect(mod.externalRegisterCardProps({ register: '' })).toEqual(defaults)
		expect(mod.externalRegisterCardProps({ register: 7 })).toEqual(defaults)
		expect(mod.externalRegisterCardProps({ schema: 3, keyValue: 'k' })).toEqual({
			...defaults,
			schema: '3',
			keyValue: 'k',
		})
	})

	it('describes its own card as a mount-mode leaf with the shared fields', () => {
		const descriptor = mod.externalRegisterDescriptor()
		expect(descriptor).toEqual(
			expect.objectContaining({
				id: 'external-register',
				label: 'openregister:External register',
				icon: 'DatabaseOutline',
				group: 'data',
				defaultSize: { w: 4, h: 3 },
				renderMode: 'mount',
				chrome: 'card',
				mount: mod.mountExternalRegisterCard,
				unmount: mod.unmountExternalRegisterCard,
			}),
		)
	})
})
