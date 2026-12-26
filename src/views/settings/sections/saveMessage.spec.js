/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { saveMessageMethods } from './saveMessage.js'

describe('saveMessageMethods', () => {
	afterEach(() => jest.useRealTimers())

	it('shows a success message by default and clears it after three seconds', () => {
		jest.useFakeTimers()
		const section = {
			saveMessage: '',
			saveMessageType: '',
			...saveMessageMethods,
		}
		section.showSaveMessage('Settings saved')
		expect(section).toMatchObject({
			saveMessage: 'Settings saved',
			saveMessageType: 'success',
		})
		jest.advanceTimersByTime(2999)
		expect(section.saveMessage).toBe('Settings saved')
		jest.advanceTimersByTime(1)
		expect(section.saveMessage).toBe('')
	})

	it('shows a message of the given type', () => {
		jest.useFakeTimers()
		const section = { ...saveMessageMethods }
		section.showSaveMessage('Could not save', 'error')
		expect(section.saveMessageType).toBe('error')
	})
})
