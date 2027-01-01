/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { mount } from '@vue/test-utils'
import OrganisationUsagePanel from './OrganisationUsagePanel.vue'

let mockUser = null
const mockSuccess = jest.fn()
const mockEmit = jest.fn()

jest.mock('@nextcloud/auth', () => ({ getCurrentUser: () => mockUser }))
jest.mock('@nextcloud/dialogs', () => ({ showSuccess: (m) => mockSuccess(m) }))
jest.mock('@nextcloud/event-bus', () => ({ emit: (name, payload) => mockEmit(name, payload) }))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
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
jest.mock('../../dialogs/organisation/OrganisationLifecycleDialog.vue', () => ({
	name: 'OrganisationLifecycleDialog',
	props: ['organisation', 'action'],
	emits: ['done', 'close'],
	render() {
		return null
	},
}))
jest.mock('../../services/organisationLifecycle.js', () => ({
	lifecycleActionsFor: (organisation) => (organisation?.isDefault ? [] : ['suspend']),
}))

const acme = { uuid: 'u1', name: 'Acme', status: 'active', quota: { users: 10 }, usage: { users: 4 } }

beforeEach(() => {
	mockUser = null
	jest.clearAllMocks()
})

describe('OrganisationUsagePanel', () => {
	it('renders nothing without an organisation', () => {
		expect(mount(OrganisationUsagePanel).find('[data-testid="organisation-usage-panel"]').exists()).toBe(false)
	})

	it('shows the quota lines and no lifecycle actions to a non-admin', () => {
		mockUser = { uid: 'anna', isAdmin: false }
		const wrapper = mount(OrganisationUsagePanel, { props: { organisation: acme } })
		expect(wrapper.get('[data-testid="organisation-usage-users"]').text()).toContain('4 of 10')
		expect(wrapper.find('[data-testid="organisation-lifecycle-suspend"]').exists()).toBe(false)
	})

	it('says so when no quota is set', () => {
		const wrapper = mount(OrganisationUsagePanel, { props: { organisation: { uuid: 'u2', name: 'Bare', quota: {}, usage: {} } } })
		expect(wrapper.text()).toContain('No quota set')
	})

	it('lets an admin confirm a lifecycle action and reports it done', async () => {
		mockUser = { uid: 'root', isAdmin: true }
		const wrapper = mount(OrganisationUsagePanel, { props: { organisation: acme } })
		await wrapper.get('[data-testid="organisation-lifecycle-suspend"]').trigger('click')
		const dialog = wrapper.getComponent({ name: 'OrganisationLifecycleDialog' })
		expect(dialog.props('action')).toBe('suspend')
		dialog.vm.$emit('done', { name: 'Acme' })
		await wrapper.vm.$nextTick()
		expect(mockSuccess).toHaveBeenCalledWith('Acme is suspended')
		expect(wrapper.emitted('changed')).toEqual([[{ name: 'Acme' }]])
		expect(wrapper.findComponent({ name: 'OrganisationLifecycleDialog' }).exists()).toBe(false)
	})

	it('shows the record a detail page hands it as object', () => {
		mockUser = { uid: 'root', isAdmin: true }
		const wrapper = mount(OrganisationUsagePanel, { props: { object: acme } })
		expect(wrapper.get('[data-testid="organisation-usage-users"]').text()).toContain('4 of 10')
		expect(wrapper.get('[data-testid="organisation-usage-panel"]').text()).toContain('Acme')
		expect(wrapper.find('[data-testid="organisation-lifecycle-suspend"]').exists()).toBe(true)
	})

	it('prefers the organisation prop over the page record', () => {
		const wrapper = mount(OrganisationUsagePanel, { props: { organisation: acme, object: { uuid: 'u9', name: 'Other', quota: {}, usage: {} } } })
		expect(wrapper.text()).toContain('Acme')
		expect(wrapper.text()).not.toContain('Other')
	})

	it('asks the detail page to re-read the organisation after an action', async () => {
		mockUser = { uid: 'root', isAdmin: true }
		const wrapper = mount(OrganisationUsagePanel, { props: { object: { ...acme, id: 'u1' } } })
		await wrapper.get('[data-testid="organisation-lifecycle-suspend"]').trigger('click')
		wrapper.getComponent({ name: 'OrganisationLifecycleDialog' }).vm.$emit('done', { id: 'u1', name: 'Acme' })
		await wrapper.vm.$nextTick()
		expect(mockEmit).toHaveBeenCalledWith('cn:page:refresh', { source: 'organisation-usage-panel', id: 'u1' })
	})
})
