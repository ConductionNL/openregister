/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { actionRow, rowHandlers } from './actionRow.js'

describe('actionRow', () => {
	it('takes the row out of the dispatch scope nextcloud-vue passes', () => {
		const row = { id: 'r1' }
		expect(actionRow({ actionId: 'lock', item: row })).toBe(row)
	})

	it('is undefined for a header action, which has no row', () => {
		expect(actionRow({ actionId: 'create' })).toBeUndefined()
	})

	it('passes a row given directly through', () => {
		const row = { id: 'r1' }
		expect(actionRow(row)).toBe(row)
		expect(actionRow(undefined)).toBeUndefined()
	})
})

describe('rowHandlers', () => {
	it('calls each handler with the row', () => {
		const lock = jest.fn(() => 'done')
		const wrapped = rowHandlers({ lock })
		const row = { id: 'r1' }
		expect(wrapped.lock({ actionId: 'lock', item: row })).toBe('done')
		expect(lock).toHaveBeenCalledWith(row)
	})
})
