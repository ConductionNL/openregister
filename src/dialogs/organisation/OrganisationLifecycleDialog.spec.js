/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { flushPromises, mount } from '@vue/test-utils'
import OrganisationLifecycleDialog from './OrganisationLifecycleDialog.vue'
import { runLifecycleAction } from '../../services/organisationLifecycle.js'

jest.mock('@conduction/nextcloud-vue', () => {
	const { h: render } = require('vue')
	return {
		CnDialog: {
			name: 'CnDialog',
			props: ['name', 'open', 'size'],
			emits: ['update:open'],
			render() {
				return render('section', { 'data-name': this.name }, [
					this.$slots.default?.(),
					render('footer', this.$slots.actions?.()),
				])
			},
		},
	}
})
jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			props: ['variant', 'disabled'],
			emits: ['click'],
			render() {
				return render(
					'button',
					{
						'data-variant': this.variant,
						disabled: this.disabled,
						onClick: (e) => this.$emit('click', e),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcNoteCard: {
			name: 'NcNoteCard',
			props: ['type'],
			render() {
				return render(
					'div',
					{ class: 'note', 'data-type': this.type },
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		text.replace(/{(\w+)}/g, (m, k) =>
			vars && k in vars ? String(vars[k]) : m,
		),
}))
jest.mock('../../services/organisationLifecycle.js', () => ({
	runLifecycleAction: jest.fn(),
}))

const organisation = { uuid: 'org-1', name: 'Acme' }

function mountFor(action) {
	return mount(OrganisationLifecycleDialog, { props: { organisation, action } })
}

describe('OrganisationLifecycleDialog', () => {
	beforeEach(() => runLifecycleAction.mockReset())

	it.each([
		['suspend', 'Suspend Acme?', 'Suspend', 'primary', 'Its data stays'],
		[
			'activate',
			'Reactivate Acme?',
			'Reactivate',
			'primary',
			'can use this organisation and its API again',
		],
		[
			'deprovision',
			'Remove Acme?',
			'Remove organisation',
			'error',
			'This cannot be undone.',
		],
	])(
		'words the %s action and its confirm button',
		(action, title, label, variant, text) => {
			const wrapper = mountFor(action)
			expect(wrapper.find('section').attributes('data-name')).toBe(title)
			expect(
				wrapper.find('[data-testid="organisation-lifecycle-text"]').text(),
			).toContain(text)
			const confirm = wrapper.findAll('button')[1]
			expect(confirm.text()).toBe(label)
			expect(confirm.attributes('data-variant')).toBe(variant)
		},
	)

	it('runs the action on the organisation and hands the answer on', async () => {
		let answer
		runLifecycleAction.mockReturnValue(
			new Promise((resolve) => {
				answer = resolve
			}),
		)
		const wrapper = mountFor('suspend')
		await wrapper.findAll('button')[1].trigger('click')
		expect(
			wrapper
				.findAll('button')
				.every((b) => b.attributes('disabled') !== undefined),
		).toBe(true)
		answer({ status: 'suspended' })
		await flushPromises()
		expect(runLifecycleAction).toHaveBeenCalledWith('org-1', 'suspend')
		expect(wrapper.emitted('done')).toEqual([[{ status: 'suspended' }]])
		expect(wrapper.findAll('button')[1].attributes('disabled')).toBeUndefined()
	})

	it('shows a failure in the dialog and stays open', async () => {
		runLifecycleAction.mockRejectedValue(
			new Error('Only an admin can remove an organisation'),
		)
		const wrapper = mountFor('deprovision')
		await wrapper.findAll('button')[1].trigger('click')
		await flushPromises()
		expect(wrapper.find('.note').attributes('data-type')).toBe('error')
		expect(wrapper.find('.note').text()).toBe(
			'Only an admin can remove an organisation',
		)
		expect(wrapper.emitted('done')).toBeUndefined()
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('closes on Cancel and on the dialog close control, without running anything', async () => {
		const wrapper = mountFor('activate')
		await wrapper.findAll('button')[0].trigger('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('update:open', true)
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('update:open', false)
		expect(wrapper.emitted('close')).toHaveLength(2)
		expect(runLifecycleAction).not.toHaveBeenCalled()
	})

	it('accepts only the three lifecycle actions', () => {
		const { validator } = OrganisationLifecycleDialog.props.action
		expect(['suspend', 'activate', 'deprovision'].every(validator)).toBe(true)
		expect(validator('delete')).toBe(false)
	})
})
