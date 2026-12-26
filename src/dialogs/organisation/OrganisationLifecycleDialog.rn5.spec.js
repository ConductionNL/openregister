/*!
 * OrganisationLifecycleDialog names the action in its heading, text and
 * confirm button, runs it on confirm and hands the answer on, shows a refusal
 * under the text, and closes without running when cancelled or dismissed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a confirm dialog's wiring.
 */

import { flushPromises, mount } from '@vue/test-utils'
import OrganisationLifecycleDialog from './OrganisationLifecycleDialog.vue'
import { runLifecycleAction } from '../../services/organisationLifecycle.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		Object.entries(vars).reduce(
			(out, [key, value]) => out.replace(`{${key}}`, value),
			text,
		),
}))
jest.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'size', 'open'],
		emits: ['update:open'],
		template:
			'<div class="dialog" :data-name="name"><slot /><slot name="actions" /></div>',
	},
}))
jest.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		inheritAttrs: false,
		emits: ['click'],
		template:
			'<button :disabled="$attrs.disabled" :data-variant="$attrs.variant" :data-testid="$attrs[\'data-testid\']" @click="$emit(\'click\')"><slot /></button>',
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template: '<div class="note" :data-type="type"><slot /></div>',
	},
}))
jest.mock('../../services/organisationLifecycle.js', () => ({
	runLifecycleAction: jest.fn(),
}))

const organisation = { uuid: 'org-1', name: 'Acme' }

function open(action) {
	return mount(OrganisationLifecycleDialog, {
		props: { organisation, action },
	})
}

describe('OrganisationLifecycleDialog', () => {
	beforeEach(() => runLifecycleAction.mockReset())

	it.each([
		['suspend', 'Suspend Acme?', 'Suspend', /reactivated later/],
		['activate', 'Reactivate Acme?', 'Reactivate', /API again/],
		['deprovision', 'Remove Acme?', 'Remove organisation', /cannot be undone/],
	])(
		'words %s in heading, text and confirm button',
		(action, heading, label, text) => {
			const wrapper = open(action)

			expect(wrapper.find('.dialog').attributes('data-name')).toBe(heading)
			expect(
				wrapper.find('[data-testid="organisation-lifecycle-text"]').text(),
			).toMatch(text)
			expect(
				wrapper
					.find('[data-testid="organisation-lifecycle-confirm"]')
					.text(),
			).toBe(label)
		},
	)

	it('marks only the removal as a destructive button', () => {
		const variant = (action) =>
			open(action)
				.find('[data-testid="organisation-lifecycle-confirm"]')
				.attributes('data-variant')

		expect(variant('deprovision')).toBe('error')
		expect(variant('suspend')).toBe('primary')
		expect(variant('activate')).toBe('primary')
	})

	it('runs the action on the organisation and emits the answer', async () => {
		runLifecycleAction.mockResolvedValue({ status: 'suspended' })
		const wrapper = open('suspend')

		await wrapper
			.find('[data-testid="organisation-lifecycle-confirm"]')
			.trigger('click')
		await flushPromises()

		expect(runLifecycleAction).toHaveBeenCalledWith('org-1', 'suspend')
		expect(wrapper.emitted('done')).toEqual([[{ status: 'suspended' }]])
		expect(wrapper.find('.note').exists()).toBe(false)
	})

	it('shows the refusal and does not emit done when the action fails', async () => {
		runLifecycleAction.mockRejectedValue(new Error('Not allowed'))
		const wrapper = open('deprovision')

		await wrapper
			.find('[data-testid="organisation-lifecycle-confirm"]')
			.trigger('click')
		await flushPromises()

		expect(wrapper.find('.note').attributes('data-type')).toBe('error')
		expect(wrapper.find('.note').text()).toBe('Not allowed')
		expect(wrapper.emitted('done')).toBeUndefined()
		expect(
			wrapper
				.find('[data-testid="organisation-lifecycle-confirm"]')
				.attributes('disabled'),
		).toBeUndefined()
	})

	it('closes without running when cancelled', async () => {
		const wrapper = open('suspend')

		await wrapper.findAll('button')[0].trigger('click')

		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(runLifecycleAction).not.toHaveBeenCalled()
	})

	it('closes when the dialog is dismissed, and ignores staying open', () => {
		const wrapper = open('suspend')
		const dialog = wrapper.findComponent({ name: 'CnDialog' })

		dialog.vm.$emit('update:open', true)
		expect(wrapper.emitted('close')).toBeUndefined()

		dialog.vm.$emit('update:open', false)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})
