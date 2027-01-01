/*!
 * The Source panel of an imported schema: hidden without a provider, the
 * provenance rows and badge, "Check for updates" and "Relink".
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import SchemaSourceCard, { localisedWhen } from './SchemaSourceCard.vue'
import {
	SchemaImportError,
	useSchemaImportStore,
} from '../../store/modules/schemaImport.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = jest.requireActual('vue')
	return {
		NcButton: {
			name: 'NcButton',
			props: ['disabled', 'variant'],
			emits: ['click'],
			render() {
				return h(
					'button',
					{ disabled: this.disabled, onClick: () => this.$emit('click') },
					this.$slots.default?.(),
				)
			},
		},
		NcLoadingIcon: { name: 'NcLoadingIcon', render: () => h('span') },
	}
})
jest.mock('../../store/store.js', () => ({
	navigationStore: { setModal: jest.fn(), setTransferData: jest.fn() },
}))

const { navigationStore } = jest.requireMock('../../store/store.js')

const schema = {
	id: 4,
	configuration: {
		importSource: {
			provider: 'don',
			upstream: {
				version: '2026-11-01',
				url: 'https://static.developer.overheid.nl/schemas/don/api',
			},
			license: { spdx: 'EUPL-1.2' },
			importedAt: '2026-12-01',
			importedBy: 'admin',
			lastCheck: { at: '2026-12-21' },
		},
	},
}

let store

beforeEach(() => {
	setActivePinia(createPinia())
	store = useSchemaImportStore()
	store.loadProviders = jest.fn(async () => [])
	jest.clearAllMocks()
})

describe('SchemaSourceCard', () => {
	it('shows nothing for a schema without a provider', () => {
		expect(
			mount(SchemaSourceCard, {
				props: { schema: { id: 1, configuration: {} } },
			})
				.find('section')
				.exists(),
		).toBe(false)
	})

	it('shows the provenance and the state', () => {
		const wrapper = mount(SchemaSourceCard, { props: { schema } })
		expect(wrapper.find('[data-testid="schema-source-provider"]').text()).toBe(
			'don',
		)
		expect(wrapper.find('a').attributes('href')).toBe(
			'https://static.developer.overheid.nl/schemas/don/api',
		)
		expect(wrapper.text()).toContain(' by admin')
		expect(wrapper.text()).not.toContain('2026-12-01')
		expect(wrapper.find('[data-testid="schema-source-badge"]').text()).toBe(
			'Up to date',
		)
		expect(wrapper.find('[data-testid="schema-source-relink"]').exists()).toBe(
			false,
		)
	})

	it('names the provider by its title and shows dates in the reader locale', () => {
		store.providers = [
			{ id: 'don', title: 'Developer Overheid (DON) schema register' },
		]
		const wrapper = mount(SchemaSourceCard, {
			props: {
				schema: {
					id: 4,
					configuration: {
						importSource: {
							provider: 'don',
							importedAt: '2026-12-30T11:52:09+00:00',
							lastCheck: { at: '2026-12-30T11:52:09+00:00' },
						},
					},
				},
			},
		})
		expect(wrapper.find('[data-testid="schema-source-provider"]').text()).toBe(
			'Developer Overheid (DON) schema register',
		)
		expect(wrapper.text()).not.toContain('2026-12-30T11:52:09')
		expect(wrapper.text()).toContain('2026')
	})

	it('keeps text that is no date and shows a dash for no value', () => {
		expect(localisedWhen('not a date')).toBe('not a date')
		expect(localisedWhen('')).toBe('-')
		expect(localisedWhen(undefined)).toBe('-')
	})

	it('shows a date without a time on the same day for every reader', () => {
		expect(localisedWhen('2026-12-22')).toContain('22')
	})

	it('loads the provider list once when it is not known yet', () => {
		mount(SchemaSourceCard, { props: { schema } })
		expect(store.loadProviders).toHaveBeenCalledTimes(1)
	})

	it('marks an update after a check', async () => {
		store.checkSourceUpdate = jest.fn(async () => ({
			upstream: { changed: true, fetchedAt: '2026-12-22' },
		}))
		const wrapper = mount(SchemaSourceCard, { props: { schema } })
		await wrapper.find('[data-testid="schema-source-check"]').trigger('click')
		await flushPromises()
		expect(store.checkSourceUpdate).toHaveBeenCalledWith(4)
		expect(wrapper.find('[data-testid="schema-source-badge"]').text()).toBe(
			'Update available',
		)
	})

	it('offers relink when the reference is gone', async () => {
		store.checkSourceUpdate = jest.fn(async () => {
			throw new SchemaImportError(
				{ error: 'reference_not_found', message: 'Gone' },
				404,
			)
		})
		const wrapper = mount(SchemaSourceCard, { props: { schema } })
		await wrapper.find('[data-testid="schema-source-check"]').trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('Gone')
		expect(wrapper.find('[data-testid="schema-source-badge"]').text()).toBe(
			'Not found at the source',
		)
		await wrapper.find('[data-testid="schema-source-relink"]').trigger('click')
		expect(navigationStore.setTransferData).toHaveBeenCalledWith({
			relinkSchema: { id: 4, provider: 'don' },
		})
		expect(navigationStore.setModal).toHaveBeenCalledWith('importSchemaWizard')
	})
})
