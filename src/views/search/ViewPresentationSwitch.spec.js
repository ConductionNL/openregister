import { showError } from '@nextcloud/dialogs'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { flushPromises, mount } from '@vue/test-utils'
import ViewPresentationSwitch from './ViewPresentationSwitch.vue'
import { viewsStore } from '../../store/store.js'
import { newViewFrom, switchPresentation } from './presentationSwitch.js'

jest.mock('@conduction/nextcloud-vue', () => {
	const { h: render } = require('vue')
	return {
		CnDialog: {
			name: 'CnDialog',
			props: ['name', 'size'],
			emits: ['closing'],
			render() {
				return render('section', { 'data-name': this.name }, [
					this.$slots.default?.(),
					render('footer', this.$slots.actions?.()),
				])
			},
		},
		CnViewPresentationPicker: {
			name: 'CnViewPresentationPicker',
			props: ['schema', 'value', 'errors', 'disabled'],
			emits: ['input'],
			render: () => render('div', { class: 'picker' }),
		},
	}
})
jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			inheritAttrs: false,
			props: ['variant', 'disabled'],
			emits: ['click'],
			render() {
				return render(
					'button',
					{
						'data-testid': this.$attrs['data-testid'],
						disabled: this.disabled,
						onClick: (e) => this.$emit('click', e),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcTextField: {
			name: 'NcTextField',
			props: ['modelValue', 'label'],
			emits: ['update:modelValue'],
			render() {
				return render('input', { class: 'name', value: this.modelValue })
			},
		},
	}
})
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'ann' }) }))
jest.mock('@nextcloud/dialogs', () => ({ showError: jest.fn() }))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('./presentationSwitch.js', () => ({
	switchPresentation: jest.fn(),
	newViewFrom: jest.fn((view, fields) => ({ ...fields, from: view.id })),
}))
jest.mock('../../store/store.js', () => ({
	objectStore: { searchSchema: { id: 5 } },
	viewsStore: {
		updateView: jest.fn(),
		createView: jest.fn(),
		setActiveView: jest.fn(),
	},
}))

const view = { id: 'v-1', name: 'Open cases' }

function mountWith(props = {}) {
	return mount(ViewPresentationSwitch, {
		props: {
			view,
			presentation: { viewType: 'kanban', kanban: { groupByField: 'status' } },
			...props,
		},
	})
}

function button(wrapper, id) {
	return wrapper.find(`[data-testid="${id}"]`)
}

describe('ViewPresentationSwitch', () => {
	beforeEach(() => jest.clearAllMocks())

	it('offers Save as new view only for a session-only switch', () => {
		expect(button(mountWith(), 'view-presentation-save-as-new').exists()).toBe(
			false,
		)
		expect(
			button(
				mountWith({ sessionOnly: true }),
				'view-presentation-save-as-new',
			).exists(),
		).toBe(true)
	})

	it('opens the picker on a copy of the shown presentation, for the search schema', async () => {
		const wrapper = mountWith()
		await button(wrapper, 'view-presentation-switch-open').trigger('click')
		const picker = wrapper.findComponent({ name: 'CnViewPresentationPicker' })
		expect(picker.props('value')).toEqual({
			viewType: 'kanban',
			kanban: { groupByField: 'status' },
		})
		wrapper.vm.draft.viewType = 'cards'
		expect(wrapper.props('presentation').viewType).toBe('kanban')
		expect(picker.props('schema')).toEqual({ id: 5 })
	})

	it('applies the drafted presentation as the current user and passes the session on', async () => {
		switchPresentation.mockResolvedValue({ session: { viewType: 'table' } })
		const wrapper = mountWith()
		await button(wrapper, 'view-presentation-switch-open').trigger('click')
		wrapper
			.findComponent({ name: 'CnViewPresentationPicker' })
			.vm.$emit('input', { viewType: 'table' })
		await button(wrapper, 'view-presentation-apply').trigger('click')
		await flushPromises()
		const request = switchPresentation.mock.calls[0][0]
		expect(request).toMatchObject({
			view,
			presentation: { viewType: 'table' },
			uid: 'ann',
		})
		request.updateView('v-1', { a: 1 })
		expect(viewsStore.updateView).toHaveBeenCalledWith('v-1', { a: 1 })
		expect(wrapper.emitted('session')).toEqual([[{ viewType: 'table' }]])
		expect(
			wrapper.findComponent({ name: 'CnViewPresentationPicker' }).exists(),
		).toBe(false)
	})

	it('keeps the dialog open with the refusal under the field it names', async () => {
		switchPresentation.mockRejectedValue({
			message: 'calendar.dateField must name a date property',
		})
		const wrapper = mountWith()
		await button(wrapper, 'view-presentation-switch-open').trigger('click')
		await button(wrapper, 'view-presentation-apply').trigger('click')
		await flushPromises()
		const picker = wrapper.findComponent({ name: 'CnViewPresentationPicker' })
		expect(picker.props('errors')).toEqual({
			'calendar.dateField': 'calendar.dateField must name a date property',
		})
		expect(picker.props('disabled')).toBe(false)
		picker.vm.$emit('input', { viewType: 'calendar' })
		await wrapper.vm.$nextTick()
		expect(picker.props('errors')).toEqual({})
	})

	it('saves a session switch as a new view named after the open one, and makes it active', async () => {
		viewsStore.createView.mockResolvedValue({ id: 'v-2' })
		const wrapper = mountWith({ sessionOnly: true })
		await button(wrapper, 'view-presentation-save-as-new').trigger('click')
		expect(wrapper.find('.name').element.value).toBe('Open cases')
		wrapper
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', 'Cases by status')
		await wrapper.vm.$nextTick()
		await button(wrapper, 'view-presentation-new-save').trigger('click')
		await flushPromises()
		expect(newViewFrom).toHaveBeenCalledWith(view, {
			presentation: { viewType: 'kanban', kanban: { groupByField: 'status' } },
			name: 'Cases by status',
		})
		expect(viewsStore.setActiveView).toHaveBeenCalledWith({ id: 'v-2' })
		expect(wrapper.emitted('session')).toEqual([[null]])
	})

	it('cannot save a new view without a name, and shows a failed save', async () => {
		viewsStore.createView.mockRejectedValue({
			response: { data: { error: 'Name taken' } },
		})
		const wrapper = mountWith({
			sessionOnly: true,
			view: { id: 'v-1', name: '' },
		})
		await button(wrapper, 'view-presentation-save-as-new').trigger('click')
		expect(
			button(wrapper, 'view-presentation-new-save').attributes('disabled'),
		).toBeDefined()
		wrapper
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', 'Mine')
		await wrapper.vm.$nextTick()
		await button(wrapper, 'view-presentation-new-save').trigger('click')
		await flushPromises()
		expect(showError).toHaveBeenCalledWith('Name taken')
		expect(viewsStore.setActiveView).not.toHaveBeenCalled()
	})
})
