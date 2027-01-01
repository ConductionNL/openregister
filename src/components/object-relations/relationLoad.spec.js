/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { relationLoad } from './relationLoad.js'

function host() {
	return {
		loading: false,
		clearFailure: jest.fn(),
		showFailure: jest.fn(),
		runLoad: relationLoad.methods.runLoad,
	}
}

describe('relationLoad.runLoad', () => {
	it('clears an earlier failure, loads, and ends not loading', async () => {
		const tab = host()
		let during
		await tab.runLoad(async () => {
			during = tab.loading
		})
		expect(during).toBe(true)
		expect(tab.clearFailure).toHaveBeenCalledTimes(1)
		expect(tab.showFailure).not.toHaveBeenCalled()
		expect(tab.loading).toBe(false)
	})

	it('shows the failure of the load and still ends not loading', async () => {
		const tab = host()
		const failure = new Error('x')
		await tab.runLoad(() => Promise.reject(failure))
		expect(tab.showFailure).toHaveBeenCalledWith(failure)
		expect(tab.loading).toBe(false)
	})
})
