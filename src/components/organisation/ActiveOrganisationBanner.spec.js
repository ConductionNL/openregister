/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import ActiveOrganisationBanner from './ActiveOrganisationBanner.vue'

const mockStore = { userStats: {}, setActiveOrganisationById: jest.fn() }
const mockReload = jest.fn()
const mockShowError = jest.fn()

jest.mock('../../store/store.js', () => ({
	get organisationStore() {
		return mockStore
	},
}))
jest.mock('../../services/AppInitializationService.js', () => ({ reloadAppData: () => mockReload() }))
jest.mock('@nextcloud/dialogs', () => ({ showSuccess: jest.fn(), showError: (m) => mockShowError(m) }))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) => text.replace(/\{(\w+)\}/g, (_, k) => vars?.[k] ?? ''),
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			render() {
				return h('button', { 'data-testid': this.$attrs['data-testid'], onClick: () => this.$emit('click') }, this.$slots.default?.())
			},
		},
	}
})
jest.mock('../../modals/organisation/SwitchOrganisationModal.vue', () => ({
	name: 'SwitchOrganisationModal',
	props: ['show', 'organisations', 'activeOrganisationUuid'],
	emits: ['close', 'switch'],
	render() {
		return null
	},
}))

const acme = { uuid: 'u1', name: 'Acme', isDefault: true }
const other = { uuid: 'u2', name: 'Other' }

beforeEach(() => {
	jest.clearAllMocks()
	mockStore.userStats = {}
})

describe('ActiveOrganisationBanner', () => {
	it('renders nothing without an active organisation', () => {
		expect(mount(ActiveOrganisationBanner).find('[data-testid="active-organisation-banner"]').exists()).toBe(false)
	})

	it('names the active organisation and marks the default one', () => {
		mockStore.userStats = { active: acme, total: 1, list: [acme] }
		const wrapper = mount(ActiveOrganisationBanner)
		expect(wrapper.text()).toContain('Acme')
		expect(wrapper.text()).toContain('Default')
		// One organisation: nothing to switch to.
		expect(wrapper.find('[data-testid="active-organisation-switch"]').exists()).toBe(false)
	})

	it('offers the switch with more than one organisation and switches to the picked one', async () => {
		mockStore.userStats = { active: acme, total: 2, list: [acme, other] }
		mockStore.setActiveOrganisationById.mockResolvedValue()
		const wrapper = mount(ActiveOrganisationBanner)
		await wrapper.get('[data-testid="active-organisation-switch"]').trigger('click')
		const modal = wrapper.getComponent({ name: 'SwitchOrganisationModal' })
		expect(modal.props('show')).toBe(true)
		expect(modal.props('activeOrganisationUuid')).toBe('u1')
		modal.vm.$emit('switch', other)
		await flushPromises()
		expect(mockStore.setActiveOrganisationById).toHaveBeenCalledWith('u2')
		expect(mockReload).toHaveBeenCalled()
		expect(modal.props('show')).toBe(false)
	})

	it('reports a failed switch and keeps the switcher open', async () => {
		mockStore.userStats = { active: acme, total: 2, list: [acme, other] }
		mockStore.setActiveOrganisationById.mockRejectedValue(new Error('denied'))
		const wrapper = mount(ActiveOrganisationBanner)
		await wrapper.get('[data-testid="active-organisation-switch"]').trigger('click')
		wrapper.getComponent({ name: 'SwitchOrganisationModal' }).vm.$emit('switch', other)
		await flushPromises()
		expect(mockShowError).toHaveBeenCalledWith('Failed to change active organisation: denied')
		expect(mockReload).not.toHaveBeenCalled()
		expect(wrapper.getComponent({ name: 'SwitchOrganisationModal' }).props('show')).toBe(true)
	})
})
