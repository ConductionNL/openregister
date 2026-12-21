import { showError } from '@nextcloud/dialogs'
/**
 * ViewPresentationSwitch opens a picker on the shown presentation and applies
 * the choice (reporting the session presentation, keeping a refusal in the
 * dialog), and for a session-only switch offers to save it as a new view.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the Tables page's presentation control wiring.
 */
import { flushPromises, mount } from '@vue/test-utils'
import ViewPresentationSwitch from './ViewPresentationSwitch.vue'
import { viewsStore } from '../../store/store.js'
import { switchPresentation } from './presentationSwitch.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'alice' }),
}))
jest.mock('@nextcloud/dialogs', () => ({ showError: jest.fn() }))
jest.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name'],
		emits: ['closing'],
		template:
			'<div class="dialog" :data-name="name"><slot /><slot name="actions" /></div>',
	},
	CnViewPresentationPicker: {
		name: 'CnViewPresentationPicker',
		props: ['schema', 'value', 'errors', 'disabled'],
		emits: ['input'],
		template: '<div class="picker" />',
	},
}))
jest.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		inheritAttrs: false,
		emits: ['click'],
		template:
			'<button :disabled="$attrs.disabled" :data-testid="$attrs[\'data-testid\']" @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		inheritAttrs: false,
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template:
			'<input :value="modelValue" :data-testid="$attrs[\'data-testid\']" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
}))
jest.mock('./presentationSwitch.js', () => ({
	...jest.requireActual('./presentationSwitch.js'),
	switchPresentation: jest.fn(),
}))
jest.mock('../../store/store.js', () => ({
	objectStore: { searchSchema: { id: 's1' } },
	viewsStore: {
		updateView: jest.fn(),
		createView: jest.fn(),
		setActiveView: jest.fn(),
	},
}))

const view = { id: 'v1', name: 'My view', configuration: { q: 1 } }
const kanban = { viewType: 'kanban' }

function show(props = {}) {
	return mount(ViewPresentationSwitch, { props: { view, ...props } })
}

function byId(wrapper, id) {
	return wrapper.find(`[data-testid="${id}"]`)
}

describe('ViewPresentationSwitch', () => {
	beforeEach(() => {
		switchPresentation.mockReset()
		showError.mockReset()
		viewsStore.createView.mockReset()
		viewsStore.setActiveView.mockReset()
	})

	it('offers the save-as-new button only for a session-only switch', () => {
		expect(byId(show(), 'view-presentation-save-as-new').exists()).toBe(false)
		expect(
			byId(
				show({ sessionOnly: true }),
				'view-presentation-save-as-new',
			).exists(),
		).toBe(true)
	})

	it('opens the picker on a copy of the shown presentation', async () => {
		const wrapper = show({ presentation: kanban })

		await byId(wrapper, 'view-presentation-switch-open').trigger('click')

		const picker = wrapper.findComponent({ name: 'CnViewPresentationPicker' })
		expect(picker.props('value')).toEqual(kanban)
		expect(picker.props('value')).not.toBe(kanban)
		expect(picker.props('schema')).toEqual({ id: 's1' })
	})

	it('opens on a table when no presentation is given', async () => {
		const wrapper = show({ presentation: null })

		await byId(wrapper, 'view-presentation-switch-open').trigger('click')

		expect(
			wrapper
				.findComponent({ name: 'CnViewPresentationPicker' })
				.props('value'),
		).toEqual({ viewType: 'table' })
	})

	it('applies the choice for this user and reports the session result', async () => {
		switchPresentation.mockResolvedValue({ saved: false, session: kanban })
		const wrapper = show()
		await byId(wrapper, 'view-presentation-switch-open').trigger('click')
		wrapper
			.findComponent({ name: 'CnViewPresentationPicker' })
			.vm.$emit('input', kanban)
		await flushPromises()

		await byId(wrapper, 'view-presentation-apply').trigger('click')
		await flushPromises()

		const request = switchPresentation.mock.calls[0][0]
		expect(request.view).toBe(view)
		expect(request.presentation).toEqual(kanban)
		expect(request.uid).toBe('alice')
		request.updateView('v1', { a: 1 })
		expect(viewsStore.updateView).toHaveBeenCalledWith('v1', { a: 1 })
		expect(wrapper.emitted('session')).toEqual([[kanban]])
		expect(wrapper.find('.dialog').exists()).toBe(false)
	})

	it('keeps the dialog open and names the field a refusal is about', async () => {
		switchPresentation.mockRejectedValue(
			new Error('kanban.groupByField is required'),
		)
		const wrapper = show()
		await byId(wrapper, 'view-presentation-switch-open').trigger('click')

		await byId(wrapper, 'view-presentation-apply').trigger('click')
		await flushPromises()

		expect(wrapper.find('.dialog').exists()).toBe(true)
		expect(wrapper.emitted('session')).toBeUndefined()
		expect(
			wrapper
				.findComponent({ name: 'CnViewPresentationPicker' })
				.props('errors'),
		).toEqual({ 'kanban.groupByField': 'kanban.groupByField is required' })
	})

	it('clears an earlier refusal when the picker changes', async () => {
		switchPresentation.mockRejectedValue(new Error('kanban.groupByField bad'))
		const wrapper = show()
		await byId(wrapper, 'view-presentation-switch-open').trigger('click')
		await byId(wrapper, 'view-presentation-apply').trigger('click')
		await flushPromises()

		wrapper
			.findComponent({ name: 'CnViewPresentationPicker' })
			.vm.$emit('input', kanban)
		await flushPromises()

		expect(
			wrapper
				.findComponent({ name: 'CnViewPresentationPicker' })
				.props('errors'),
		).toEqual({})
	})

	it('closes the picker on cancel without applying', async () => {
		const wrapper = show()
		await byId(wrapper, 'view-presentation-switch-open').trigger('click')

		await wrapper.find('.dialog').findAll('button')[0].trigger('click')

		expect(wrapper.find('.dialog').exists()).toBe(false)
		expect(switchPresentation).not.toHaveBeenCalled()
	})

	it('saves the session presentation as a new private view and opens it', async () => {
		const created = { id: 'v2' }
		viewsStore.createView.mockResolvedValue(created)
		const wrapper = show({ sessionOnly: true, presentation: kanban })
		await byId(wrapper, 'view-presentation-save-as-new').trigger('click')
		expect(byId(wrapper, 'view-presentation-new-name').element.value).toBe(
			'My view',
		)

		await byId(wrapper, 'view-presentation-new-name').setValue('  Board  ')
		await byId(wrapper, 'view-presentation-new-save').trigger('click')
		await flushPromises()

		expect(viewsStore.createView).toHaveBeenCalledWith({
			name: 'Board',
			description: '',
			isPublic: false,
			isDefault: false,
			configuration: { q: 1 },
			presentation: kanban,
		})
		expect(viewsStore.setActiveView).toHaveBeenCalledWith(created)
		expect(wrapper.emitted('session')).toEqual([[null]])
		expect(wrapper.find('.dialog').exists()).toBe(false)
	})

	it('will not save a new view without a name', async () => {
		const wrapper = show({ sessionOnly: true })
		await byId(wrapper, 'view-presentation-save-as-new').trigger('click')

		await byId(wrapper, 'view-presentation-new-name').setValue('   ')

		expect(
			byId(wrapper, 'view-presentation-new-save').attributes('disabled'),
		).toBeDefined()
	})

	it('shows the refusal as an error when the new view cannot be saved', async () => {
		viewsStore.createView.mockRejectedValue(new Error('Name taken'))
		const wrapper = show({ sessionOnly: true })
		await byId(wrapper, 'view-presentation-save-as-new').trigger('click')

		await byId(wrapper, 'view-presentation-new-save').trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Name taken')
		expect(viewsStore.setActiveView).not.toHaveBeenCalled()
		expect(wrapper.emitted('session')).toBeUndefined()
	})
})
