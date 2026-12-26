/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import formatBytes from './formatBytes.js'

describe('formatBytes', () => {
	it.each([
		[0, '0 KB'],
		[null, '0 KB'],
		[undefined, '0 KB'],
		[1, '1 B'],
		[1023, '1023 B'],
		[1024, '1 KB'],
		[1536, '1.5 KB'],
		[1048576, '1 MB'],
		[5 * 1024 * 1024 * 1024, '5 GB'],
		[1234567, '1.18 MB'],
	])('formats %p as %p', (bytes, shown) => {
		expect(formatBytes(bytes)).toBe(shown)
	})
})
