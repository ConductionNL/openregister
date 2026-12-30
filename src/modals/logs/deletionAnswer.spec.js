/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { deletionAnswer } from './deletionAnswer.js'

const response = (body) => ({ json: async () => body })

describe('deletionAnswer', () => {
	it('returns the answer of a deletion that succeeded', async () => {
		const body = { success: true, deleted: 4 }
		await expect(deletionAnswer(response(body))).resolves.toBe(body)
	})

	it('throws the server error of a failed deletion', async () => {
		await expect(
			deletionAnswer(response({ success: false, error: 'Not allowed' })),
		).rejects.toThrow('Not allowed')
	})

	it('throws Deletion failed when the server names no error', async () => {
		await expect(deletionAnswer(response({}))).rejects.toThrow('Deletion failed')
	})
})
