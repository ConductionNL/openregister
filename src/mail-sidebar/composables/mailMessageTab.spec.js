/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import { mailMessageTab } from './mailMessageTab.js'

function tab(load) {
	return {
		mixins: [mailMessageTab('loadLinks')],
		methods: { loadLinks: load },
		template: '<div />',
	}
}

describe('mailMessageTab', () => {
	it('takes an account id and a message id, both null by default', () => {
		const { props } = mailMessageTab('load')
		expect(props.accountId).toEqual({ type: Number, default: null })
		expect(props.messageId).toEqual({ type: Number, default: null })
	})

	it('loads once when created and again when the message changes', async () => {
		const load = jest.fn()
		const wrapper = mount(tab(load), { props: { accountId: 1, messageId: 10 } })
		expect(load).toHaveBeenCalledTimes(1)
		await wrapper.setProps({ accountId: 2 })
		expect(load).toHaveBeenCalledTimes(1)
		await wrapper.setProps({ messageId: 11 })
		expect(load).toHaveBeenCalledTimes(2)
	})
})
