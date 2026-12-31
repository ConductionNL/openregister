/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { wrappedColumn } from './wrappedColumn.js'

describe('wrappedColumn', () => {
	it('is a column whose cells wrap', () => {
		expect(wrappedColumn('description', 'Description')).toEqual({
			key: 'description',
			label: 'Description',
			cellClass: 'cn-cell--wrap',
		})
	})
})
