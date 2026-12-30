/*!
 * The integration registry section on the Integrations tab: every registered
 * provider with its storage, required app and status, the Configure and Test
 * connection links of an external one, and a failed read said as such.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import IntegrationRegistry from './IntegrationRegistry.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (url) => `/gen${url}` }))
jest.mock('@nextcloud/vue', () => ({
	__esModule: true,
	NcButton: {
		name: 'NcButton',
		props: ['href', 'variant'],
		render() {
			const { h } = require('vue')
			return h(
				'a',
				{
					class: 'stub-button',
					href: this.href,
					'data-variant': this.variant,
				},
				this.$slots.default?.(),
			)
		},
	},
}))
jest.mock('../../../components/shared/SettingsSection.vue', () => ({
	__esModule: true,
	default: {
		name: 'SettingsSection',
		props: ['name', 'description', 'loading'],
		render() {
			const { h } = require('vue')
			return h('section', { class: 'stub-section' }, this.$slots.default?.())
		},
	},
}))

const EXTERNAL = {
	id: 'xwiki',
	label: 'XWiki',
	storage: 'external',
	requiredApp: 'integriq',
	requiredAppOk: false,
	status: 'degraded',
	authStatus: 'expired',
	openConnectorSource: 'xwiki-source',
	configureUrl: 'http://nc/apps/integriq/sources/xwiki-source',
	testConnectionUrl:
		'http://nc/ocs/v2.php/apps/openregister/api/integrations/xwiki',
}
const NATIVE = {
	id: 'files',
	label: 'Files',
	storage: 'magic-column',
	requiredApp: null,
	requiredAppOk: true,
	status: 'ok',
	authStatus: null,
	openConnectorSource: null,
	configureUrl: null,
	testConnectionUrl: null,
}

/**
 * Mount the section over one answer of the registry read.
 *
 * @param {Promise} answer What the GET resolves or rejects with.
 * @return {Promise<object>} The wrapper.
 */
async function mountOver(answer) {
	axios.get.mockReturnValue(answer)
	const wrapper = mount(IntegrationRegistry, {
		global: { mocks: { t: (app, text) => text } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	jest.clearAllMocks()
})

describe('IntegrationRegistry', () => {
	it('reads the admin registry route and draws one row per provider', async () => {
		const wrapper = await mountOver(
			Promise.resolve({ data: { rows: [EXTERNAL, NATIVE] } }),
		)
		expect(axios.get).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/settings/integrations',
		)
		expect(
			wrapper
				.findAll('tbody tr')
				.map((row) => row.attributes('data-integration')),
		).toEqual(['xwiki', 'files'])
		expect(
			wrapper.findComponent({ name: 'SettingsSection' }).props('name'),
		).toBe('Registered integrations')
	})

	it('links an external provider to Configure and Test connection and badges its states', async () => {
		const wrapper = await mountOver(
			Promise.resolve({ data: { rows: [EXTERNAL] } }),
		)
		const row = wrapper.find('tr[data-integration="xwiki"]')
		const links = row.findAll('.stub-button')
		expect(links.map((link) => [link.text(), link.attributes('href')])).toEqual([
			['Configure', EXTERNAL.configureUrl],
			['Test connection', EXTERNAL.testConnectionUrl],
		])
		expect(row.text()).toContain('xwiki-source')
		expect(row.text()).toContain('Not installed')
		expect(row.find('.integration-registry__badge--degraded').text()).toBe(
			'degraded',
		)
		expect(row.findAll('.integration-registry__badge--degraded')).toHaveLength(2)
	})

	it('offers no links for a native provider and says it needs no app', async () => {
		const wrapper = await mountOver(
			Promise.resolve({ data: { rows: [NATIVE] } }),
		)
		const row = wrapper.find('tr[data-integration="files"]')
		expect(row.findAll('.stub-button')).toHaveLength(0)
		expect(row.text()).toContain('None')
		expect(row.text()).not.toContain('Not installed')
		expect(row.find('.integration-registry__badge--ok').text()).toBe('ok')
	})

	it('says the registry is empty only when the read answered no rows', async () => {
		const wrapper = await mountOver(Promise.resolve({ data: { rows: [] } }))
		expect(wrapper.text()).toContain('No integrations registered yet.')
		expect(wrapper.find('table').exists()).toBe(false)
	})

	it('says so when the read fails, rather than showing an empty registry', async () => {
		const wrapper = await mountOver(Promise.reject(new Error('403')))
		expect(wrapper.text()).toContain('Could not load the integrations')
		expect(wrapper.text()).not.toContain('No integrations registered yet.')
	})

	it('leaves an unknown status without a colour', () => {
		const vm = { ...IntegrationRegistry.methods }
		expect(vm.statusClass('weird')).toBe('')
		expect(vm.authClass('constructor')).toBe('')
		expect(vm.authClass('missing')).toBe(
			'integration-registry__badge--unavailable',
		)
	})
})
