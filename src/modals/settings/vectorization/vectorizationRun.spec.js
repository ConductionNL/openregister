/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { beginRun, idleRun } from './vectorizationRun.js'

describe('vectorizationRun', () => {
	it('is idle with all counters at zero', () => {
		expect(idleRun()).toEqual({
			processing: false,
			processed: 0,
			vectorized: 0,
			failed: 0,
		})
	})

	it('starts a run by zeroing the counters and switching processing on', () => {
		const modal = {
			processing: false,
			processed: 40,
			vectorized: 30,
			failed: 10,
			other: 'kept',
		}
		beginRun(modal)
		expect(modal).toEqual({
			processing: true,
			processed: 0,
			vectorized: 0,
			failed: 0,
			other: 'kept',
		})
	})

	it('hands every caller its own idle object', () => {
		expect(idleRun()).not.toBe(idleRun())
	})
})
