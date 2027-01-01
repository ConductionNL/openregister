/*!
 * The schema import wizard as it renders: provider cards with the own-file
 * card, no next without a pick, the preview table with include toggles and
 * the reference plan, every select with an input label, the parse error
 * under the paste field, and the result table with its drops.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ImportSchemaWizard from './ImportSchemaWizard.vue'
import {
	SchemaImportError,
	useSchemaImportStore,
} from '../../store/modules/schemaImport.js'

jest.mock('@nextcloud/l10n', () => {
	const fill = (s, vars = {}) =>
		s.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m))
	return {
		translate: (app, s, vars) => fill(s, vars),
		translatePlural: (app, one, many, count, vars) =>
			fill(count === 1 ? one : many, vars),
	}
})
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))
jest.mock('@conduction/nextcloud-vue', () => {
	const { h } = jest.requireActual('vue')
	return {
		CnDialog: {
			name: 'CnDialog',
			props: ['name', 'size'],
			emits: ['closing'],
			render() {
				return h('div', { class: 'dialog' }, [
					this.$slots.default?.(),
					h('footer', this.$slots.actions?.()),
				])
			},
		},
		CnStepper: {
			name: 'CnStepper',
			props: ['steps', 'currentIndex', 'allowJumpBack'],
			render() {
				return h('ol', {
					class: 'stepper',
					'data-current': this.steps[this.currentIndex].id,
				})
			},
		},
	}
})
jest.mock('@nextcloud/vue', () => {
	const { h } = jest.requireActual('vue')
	const slotted = (name, tag = 'div') => ({
		name,
		inheritAttrs: false,
		render() {
			return h(tag, { class: name }, this.$slots.default?.())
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
					{
						class: 'nc-button',
						disabled: this.disabled,
						onClick: () => this.$emit('click'),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'ariaLabel'],
			emits: ['update:modelValue'],
			render() {
				return h('label', [
					h('input', {
						type: 'checkbox',
						class: 'nc-checkbox',
						checked: this.modelValue,
						'aria-label': this.ariaLabel,
						onChange: (e) =>
							this.$emit('update:modelValue', e.target.checked),
					}),
					this.$slots.default?.(),
				])
			},
		},
		NcLoadingIcon: slotted('NcLoadingIcon', 'span'),
		NcNoteCard: slotted('NcNoteCard'),
		NcSelect: {
			name: 'NcSelect',
			props: ['modelValue', 'options', 'inputLabel', 'disabled', 'clearable'],
			emits: ['update:modelValue'],
			render() {
				return h('div', {
					class: 'nc-select',
					'data-input-label': this.inputLabel || '',
				})
			},
		},
		NcTextArea: {
			name: 'NcTextArea',
			props: ['modelValue', 'label', 'helperText', 'error'],
			emits: ['update:modelValue'],
			render() {
				return h('div', { class: 'nc-textarea' }, this.helperText || '')
			},
		},
		NcTextField: {
			name: 'NcTextField',
			props: ['modelValue', 'label', 'helperText', 'error'],
			emits: ['update:modelValue'],
			render() {
				return h(
					'div',
					{ class: 'nc-textfield', 'data-label': this.label },
					this.helperText || '',
				)
			},
		},
	}
})
jest.mock('../../store/store.js', () => ({
	navigationStore: {
		modal: 'importSchemaWizard',
		transferData: null,
		setModal: jest.fn(),
		setTransferData: jest.fn(),
	},
	registerStore: { registerList: [{ id: 3, title: 'People' }] },
	schemaStore: {
		schemaList: [{ id: 1, slug: 'taken', title: 'Taken' }],
		refreshSchemaList: jest.fn(),
	},
}))

const { navigationStore } = jest.requireMock('../../store/store.js')

const preview = {
	slug: 'don-api',
	title: 'API',
	properties: {
		name: { type: 'string' },
		owner: { type: 'string', format: 'uuid' },
	},
	required: ['name'],
	warnings: [{ path: 'owner', message: 'nullable dropped' }],
	references: [
		{
			property: 'owner',
			title: 'Organisation',
			resolvedUrl: 'https://x/organisation',
			suggested: 'imported',
		},
	],
	license: { spdx: 'EUPL-1.2', attribution: 'Developer Overheid' },
}

let store

/**
 * Mount the wizard with providers already answered.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountWizard() {
	const wrapper = mount(ImportSchemaWizard)
	await flushPromises()
	return wrapper
}

/**
 * The primary footer button (Next, Import or Close).
 *
 * @param {object} wrapper The wrapper.
 * @return {object} The button.
 */
function primary(wrapper) {
	const buttons = wrapper.find('footer').findAll('button')
	return buttons[buttons.length - 1]
}

beforeEach(() => {
	setActivePinia(createPinia())
	store = useSchemaImportStore()
	store.loadProviders = jest.fn(async () => {
		store.providers = [
			{
				id: 'don',
				title: 'Developer Overheid',
				kind: 'json-schema-tree',
				enabled: true,
				config: { beta: true },
			},
			{ id: 'ggm', title: 'GGM', kind: 'ggm-release', enabled: false },
		]
	})
	store.browse = jest.fn(async () => {
		store.browseResult = {
			items: [{ id: 'api', label: 'API', propertyCount: 2 }],
			hasMore: false,
			page: 1,
		}
	})
	store.loadPreview = jest.fn(async () => {
		store.preview = preview
	})
	store.loadUploadPreview = jest.fn()
	store.importSchema = jest.fn(async () => {
		store.result = {
			requested: 2,
			created: [{ id: 9, slug: 'don-api' }],
			dropped: [{ reference: 'owner', reason: 'invalid format' }],
		}
	})
	navigationStore.modal = 'importSchemaWizard'
	navigationStore.transferData = null
})

describe('ImportSchemaWizard', () => {
	it('renders nothing when another modal is open', () => {
		navigationStore.modal = 'editSchema'
		expect(mount(ImportSchemaWizard).find('.dialog').exists()).toBe(false)
	})

	it('returns focus to the opener after the dialog is gone', async () => {
		jest.useFakeTimers()
		const opener = document.createElement('button')
		document.body.appendChild(opener)
		opener.focus()
		const wrapper = mount(ImportSchemaWizard)
		opener.blur()
		wrapper.unmount()
		expect(document.activeElement).not.toBe(opener)
		jest.runOnlyPendingTimers()
		expect(document.activeElement).toBe(opener)
		jest.useRealTimers()
		opener.remove()
	})

	it('does not offer the own file card while the backend cannot read a file', async () => {
		const wrapper = await mountWizard()
		expect(wrapper.text()).not.toContain('Own file')
		expect(wrapper.findAll('.or-import-wizard__card')).toHaveLength(2)
	})

	it('shows the provider cards, the own file card and a turned-off preset', async () => {
		const wrapper = await mountWizard()
		await wrapper.setData({ uploadAvailable: true })
		const cards = wrapper.findAll('.or-import-wizard__card')
		expect(cards).toHaveLength(3)
		expect(cards[0].text()).toContain('Beta: this source may still change')
		expect(cards[1].attributes('disabled')).toBeDefined()
		expect(cards[1].text()).toContain('Turned off by your administrator')
		expect(cards[2].text()).toContain('Own file')
		expect(primary(wrapper).attributes('disabled')).toBeDefined()
	})

	it('walks provider, find, preview, target and result', async () => {
		const wrapper = await mountWizard()
		await wrapper.findAll('.or-import-wizard__card')[0].trigger('click')
		expect(primary(wrapper).attributes('disabled')).toBeUndefined()
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(store.browse).toHaveBeenCalledWith('don', { q: '', page: 1 })
		expect(wrapper.find('.stepper').attributes('data-current')).toBe('find')
		expect(primary(wrapper).attributes('disabled')).toBeDefined()

		await wrapper.find('.or-import-wizard__row').trigger('click')
		expect(
			wrapper.find('.or-import-wizard__row').attributes('aria-pressed'),
		).toBe('true')
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(store.loadPreview).toHaveBeenCalledWith('don', {
			reference: 'api',
			targetRegister: undefined,
		})

		expect(wrapper.find('.or-import-wizard__counts').text()).toBe(
			'2 properties, 2 included, 1 warning, 1 reference',
		)
		expect(wrapper.find('[data-property="owner"]').text()).toContain(
			'nullable dropped',
		)
		const labels = wrapper
			.findAll('.nc-select')
			.map((select) => select.attributes('data-input-label'))
		expect(labels).toEqual(['How to handle this reference'])

		await wrapper.findAll('.nc-checkbox')[0].setValue(false)
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(wrapper.find('.stepper').attributes('data-current')).toBe('target')
		expect(wrapper.text()).toContain('Licensed EUPL-1.2 by Developer Overheid.')
		expect(wrapper.text()).toContain('Also import the referenced schema')
		for (const select of wrapper.findAll('.nc-select')) {
			expect(select.attributes('data-input-label')).not.toBe('')
		}

		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(store.importSchema).toHaveBeenCalledWith(
			'don',
			expect.objectContaining({
				reference: 'api',
				include: ['owner'],
				referencePlan: { owner: { mode: 'imported' } },
				slug: 'don-api',
			}),
		)
		expect(wrapper.find('.stepper').attributes('data-current')).toBe('result')
		expect(wrapper.text()).toContain(
			'2 requested, 1 created, 0 skipped, 1 dropped',
		)
		expect(wrapper.find('[data-outcome="dropped"]').text()).toContain(
			'invalid format',
		)
		expect(wrapper.find('[data-outcome="created"] a').attributes('href')).toBe(
			'/index.php/apps/openregister/schemas/9',
		)
	})

	it('opens a folder of a tree provider instead of choosing it as the schema', async () => {
		store.browse = jest.fn(async () => {
			store.browseResult = {
				items: [
					{
						id: 'don',
						label: 'don',
						kind: 'folder',
						path: 'don',
						description: 'Schemas of developer.overheid.nl',
					},
				],
				hasMore: false,
				page: 1,
			}
		})
		const wrapper = await mountWizard()
		await wrapper.findAll('.or-import-wizard__card')[0].trigger('click')
		await primary(wrapper).trigger('click')
		await flushPromises()

		const row = wrapper.find('.or-import-wizard__row')
		expect(row.classes()).toContain('or-import-wizard__row--folder')
		expect(row.text()).toContain('Schemas of developer.overheid.nl')
		expect(row.attributes('aria-pressed')).toBeUndefined()

		await row.trigger('click')
		await flushPromises()
		expect(store.browse).toHaveBeenLastCalledWith('don', { path: 'don' })
		expect(primary(wrapper).attributes('disabled')).toBeDefined()
		expect(wrapper.find('.or-import-wizard__row').text()).toContain('Folder')

		await wrapper.find('.or-import-wizard__up').trigger('click')
		await flushPromises()
		expect(store.browse).toHaveBeenLastCalledWith('don', { q: '', page: 1 })
		expect(wrapper.find('.or-import-wizard__up').exists()).toBe(false)
	})

	it('blocks the import while a reference is undecided', async () => {
		const wrapper = await mountWizard()
		wrapper.vm.providerId = 'don'
		wrapper.vm.reference = 'api'
		wrapper.vm.stepIndex = 1
		await wrapper.vm.$nextTick()
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(wrapper.find('.stepper').attributes('data-current')).toBe('preview')
		wrapper.vm.setMode('owner', null)
		await wrapper.vm.$nextTick()
		expect(primary(wrapper).attributes('disabled')).toBeDefined()
		wrapper.vm.setMode('owner', { id: 'bound' })
		await wrapper.vm.$nextTick()
		expect(
			wrapper
				.findAll('.nc-select')
				.map((s) => s.attributes('data-input-label')),
		).toContain('Existing schema')
		expect(primary(wrapper).attributes('disabled')).toBeDefined()
		wrapper.vm.setBound('owner', { id: 'organisation' })
		await wrapper.vm.$nextTick()
		expect(primary(wrapper).attributes('disabled')).toBeUndefined()
	})

	it('clears a preview error when another item is picked', async () => {
		store.loadPreview = jest.fn(async () => {
			throw new Error('This address could not be looked up. Try again in a moment.')
		})
		const wrapper = await mountWizard()
		wrapper.vm.providerId = 'don'
		wrapper.vm.reference = 'api'
		wrapper.vm.stepIndex = 1
		await wrapper.vm.$nextTick()
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('could not be looked up')

		wrapper.vm.reference = 'another'
		await wrapper.vm.$nextTick()
		expect(wrapper.vm.error).toBe('')
		expect(wrapper.text()).not.toContain('could not be looked up')
	})

	it('shows the repository fallback as a note and not as a warning', async () => {
		store.loadPreview = jest.fn(async () => {
			store.preview = {
				...preview,
				warnings: [
					...preview.warnings,
					{
						code: 'served_from_repository',
						path: '',
						message: 'served from the repository, not yet published on the static site',
					},
				],
			}
		})
		const wrapper = await mountWizard()
		wrapper.vm.providerId = 'don'
		wrapper.vm.reference = 'api'
		wrapper.vm.stepIndex = 1
		await wrapper.vm.$nextTick()
		await primary(wrapper).trigger('click')
		await flushPromises()

		expect(wrapper.find('.or-import-wizard__note').text()).toBe(
			'Read from the repository, not yet published on the static site',
		)
		expect(wrapper.find('.or-import-wizard__counts').text()).toContain('1 warning,')
		expect(wrapper.find('.or-import-wizard__warnings').exists()).toBe(false)
	})

	it('shows a parse error under the paste field', async () => {
		store.loadUploadPreview = jest.fn(async () => {
			throw new SchemaImportError(
				{
					error: 'rdf_parse_failed',
					detail: { line: 42, message: 'unexpected token' },
				},
				422,
			)
		})
		const wrapper = await mountWizard()
		await wrapper.setData({ uploadAvailable: true })
		await wrapper.findAll('.or-import-wizard__card')[2].trigger('click')
		await primary(wrapper).trigger('click')
		wrapper.vm.uploadContent = '@prefix ex: <x> .'
		await wrapper.vm.$nextTick()
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(wrapper.find('.nc-textarea').text()).toBe('Line 42: unexpected token')
		expect(wrapper.find('.stepper').attributes('data-current')).toBe('find')
	})

	it('locks the register when opened from a register', async () => {
		navigationStore.transferData = { lockedRegister: 3 }
		const wrapper = await mountWizard()
		expect(wrapper.vm.targetRegister).toBe(3)
		expect(wrapper.vm.registerLocked).toBe(true)
	})

	it('relinks: opens at find for the provider and hands the pick to the update dialog', async () => {
		navigationStore.transferData = { relinkSchema: { id: 4, provider: 'don' } }
		const wrapper = await mountWizard()
		expect(wrapper.find('.stepper').attributes('data-current')).toBe('find')
		expect(store.browse).toHaveBeenCalledWith('don', { q: '', page: 1 })
		expect(primary(wrapper).text()).toBe('Relink')
		expect(primary(wrapper).attributes('disabled')).toBeDefined()
		expect(wrapper.find('footer').findAll('button')).toHaveLength(1)

		await wrapper.find('.or-import-wizard__row').trigger('click')
		await wrapper.vm.$nextTick()
		await primary(wrapper).trigger('click')
		await flushPromises()
		expect(store.loadPreview).not.toHaveBeenCalled()
		expect(navigationStore.setTransferData).toHaveBeenCalledWith({
			relink: 'api',
		})
		expect(navigationStore.setModal).toHaveBeenCalledWith(
			'updateSchemaFromSource',
		)
	})

	it('flags a slug that is taken', async () => {
		const wrapper = await mountWizard()
		wrapper.vm.stepIndex = 3
		wrapper.vm.slug = 'taken'
		await wrapper.vm.$nextTick()
		expect(wrapper.text()).toContain('A schema with this slug already exists.')
		expect(primary(wrapper).attributes('disabled')).toBeDefined()
	})

	it('closes through the store', async () => {
		const wrapper = await mountWizard()
		wrapper.vm.closeModal()
		expect(navigationStore.setModal).toHaveBeenCalledWith(false)
		expect(navigationStore.setTransferData).toHaveBeenCalledWith(null)
	})
})
