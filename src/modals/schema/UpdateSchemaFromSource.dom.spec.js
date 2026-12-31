/*!
 * The "Update from source" dialog as it renders: versions, the classified
 * diff with breaking rows, apply disabled until every conflict is decided
 * and a breaking update acknowledged, and the request it sends.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import UpdateSchemaFromSource from './UpdateSchemaFromSource.vue'
import { useSchemaImportStore } from '../../store/modules/schemaImport.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))
jest.mock('@conduction/nextcloud-vue', () => {
	const { h } = jest.requireActual('vue')
	return {
		CnDialog: {
			name: 'CnDialog',
			props: ['name', 'size'],
			render() {
				return h('div', { class: 'dialog' }, [
					this.$slots.default?.(),
					h('footer', this.$slots.actions?.()),
				])
			},
		},
	}
})
jest.mock('@nextcloud/vue', () => {
	const { h } = jest.requireActual('vue')
	const slotted = (name) => ({
		name,
		render() {
			return h('div', { class: name }, this.$slots.default?.())
		},
	})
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
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'type', 'value', 'name'],
			emits: ['update:modelValue'],
			render() {
				return h(
					'label',
					{
						class: 'switch',
						'data-value': this.value || 'checkbox',
						onClick: () =>
							this.$emit(
								'update:modelValue',
								this.value ?? !this.modelValue,
							),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcLoadingIcon: slotted('NcLoadingIcon'),
		NcNoteCard: slotted('NcNoteCard'),
		NcTextArea: {
			name: 'NcTextArea',
			props: ['modelValue', 'label'],
			render() {
				return h('textarea', { class: 'notice' })
			},
		},
	}
})
jest.mock('../../store/store.js', () => ({
	navigationStore: {
		modal: 'updateSchemaFromSource',
		transferData: null,
		setModal: jest.fn(),
		setTransferData: jest.fn(),
	},
	schemaStore: {
		schemaItem: {
			id: 4,
			properties: { phone: { type: 'string', format: 'telephone' } },
			configuration: {
				importSource: {
					provider: 'don',
					upstream: { version: '2026-11-01' },
				},
			},
		},
		refreshSchemaList: jest.fn(),
	},
}))

const { navigationStore } = jest.requireMock('../../store/store.js')

/**
 * The primary footer button.
 *
 * @param {object} wrapper The wrapper.
 * @return {object} The button.
 */
function applyButton(wrapper) {
	const buttons = wrapper.find('footer').findAll('button')
	return buttons[buttons.length - 1]
}

let store

beforeEach(() => {
	setActivePinia(createPinia())
	store = useSchemaImportStore()
	store.reimport = jest.fn(async (id, body) =>
		body.apply
			? { schema: { id } }
			: {
					upstream: { version: '2026-12-20' },
					classification: 'breaking',
					diff: {
						added: ['email'],
						removed: ['fax'],
						conflicts: ['phone'],
					},
					breaking: [{ kind: 'removed', property: 'fax' }],
				},
	)
	navigationStore.modal = 'updateSchemaFromSource'
	navigationStore.transferData = null
})

describe('UpdateSchemaFromSource', () => {
	it('renders nothing when another modal is open', () => {
		navigationStore.modal = 'editSchema'
		expect(mount(UpdateSchemaFromSource).find('.dialog').exists()).toBe(false)
	})

	it('shows both versions and the classified diff', async () => {
		const wrapper = mount(UpdateSchemaFromSource)
		await flushPromises()
		expect(store.reimport).toHaveBeenCalledWith(4, {})
		expect(wrapper.find('[data-testid="source-update-versions"]').text()).toBe(
			'Imported version: 2026-11-01. Source version: 2026-12-20.',
		)
		expect(wrapper.find('[data-property="fax"]').classes()).toContain(
			'or-source-update__row--breaking',
		)
		expect(wrapper.find('[data-property="phone"]').text()).toContain(
			'string (telephone)',
		)
		expect(applyButton(wrapper).text()).toBe('Apply breaking update')
		expect(applyButton(wrapper).attributes('disabled')).toBeDefined()
	})

	it('applies once the conflict is taken and the breaking update acknowledged', async () => {
		const wrapper = mount(UpdateSchemaFromSource)
		await flushPromises()
		await wrapper
			.find('[data-property="phone"] [data-value="local"]')
			.trigger('click')
		expect(wrapper.text()).toContain(
			'Keeping your local version of a conflicting property is not possible yet.',
		)
		await wrapper
			.find('[data-property="phone"] [data-value="upstream"]')
			.trigger('click')
		expect(applyButton(wrapper).attributes('disabled')).toBeDefined()
		await wrapper.find('[data-value="checkbox"]').trigger('click')
		expect(applyButton(wrapper).attributes('disabled')).toBeUndefined()
		await applyButton(wrapper).trigger('click')
		await flushPromises()
		expect(store.reimport).toHaveBeenLastCalledWith(4, {
			apply: true,
			acknowledgeBreaking: true,
			changeNotice: undefined,
			resolvedConflicts: ['phone'],
		})
		expect(wrapper.text()).toContain('The schema is updated from its source.')
	})

	it('sends the reference picked for a relink with the preview and the apply', async () => {
		navigationStore.transferData = { relink: 'v3.0.0/Kern#Persoon' }
		store.reimport = jest.fn(async (id, body) =>
			body.apply
				? { schema: { id } }
				: {
						upstream: { version: 'v3.0.0' },
						classification: 'safe',
						diff: {},
					},
		)
		const wrapper = mount(UpdateSchemaFromSource)
		await flushPromises()
		expect(store.reimport).toHaveBeenCalledWith(4, {
			relink: 'v3.0.0/Kern#Persoon',
		})
		await applyButton(wrapper).trigger('click')
		await flushPromises()
		expect(store.reimport).toHaveBeenLastCalledWith(4, {
			relink: 'v3.0.0/Kern#Persoon',
			apply: true,
			acknowledgeBreaking: undefined,
			changeNotice: undefined,
			resolvedConflicts: [],
		})
		wrapper.vm.closeModal()
		expect(navigationStore.setTransferData).toHaveBeenCalledWith(null)
	})

	it('shows the refusal of the server', async () => {
		store.reimport = jest.fn(async () => {
			throw new Error('The source could not be reached.')
		})
		const wrapper = mount(UpdateSchemaFromSource)
		await flushPromises()
		expect(wrapper.text()).toContain('The source could not be reached.')
	})

	it('closes through the store', async () => {
		const wrapper = mount(UpdateSchemaFromSource)
		await flushPromises()
		await wrapper.find('footer').findAll('button')[0].trigger('click')
		expect(navigationStore.setModal).toHaveBeenCalledWith(false)
	})
})
